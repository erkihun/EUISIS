import ConfirmationDialog from '@/Components/ConfirmationDialog';
import PageHeader from '@/Components/PageHeader';
import SearchableSelect from '@/Components/ui/SearchableSelect';
import { AppActionMenu, Table, TableCard, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Field, FieldError, Notice, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, usePersonnelFiles,
    type Bilingual, type DocumentType,
} from '@/modules/personnel-files/lib';
import { Head, Link, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useState, type FormEvent, type JSX, type ReactNode } from 'react';

type Format = 'pdf' | 'jpeg' | 'png';

type Unit = Bilingual & { id: string; parent: (Bilingual & { id: string }) | null };

interface Rules {
    max_upload_mb: number;
    max_files_per_upload: number;
    allowed_formats: Format[];
    reject_duplicate_scans: boolean;
    require_page_count: boolean;
    require_dispatch_reference: boolean;
    transit_overdue_days: number;
    require_documents_to_close: boolean;
    require_required_types_to_close: boolean;
}

interface Props {
    personnelSettings: Rules & {
        central_organization_id: string | null;
        central: (Bilingual & { id: string }) | null;
        central_unit_id: string | null;
        central_unit: (Bilingual & { id: string }) | null;
        updated_at: string | null;
    };
    personnelLimits: { server_max_mb: number; max_upload_mb: number; max_files: number; overdue_days: number; formats: Format[] };
    personnelCentralBusy: number;
    personnelOrganizations: Array<Bilingual & { id: string }>;
    personnelDocumentTypes: Array<DocumentType & { documents_count: number }>;
}

const FORMAT_LABELS: Record<Format, string> = { pdf: 'PDF', jpeg: 'JPG', png: 'PNG' };

/** One yes/no rule: the box, what it does, and its error. */
function RuleCheck({ id, label, help, checked, onChange, error, disabled = false }: {
    id: string; label: string; help: string; checked: boolean; onChange: (value: boolean) => void; error?: string; disabled?: boolean;
}): JSX.Element {
    return (
        <div className="flex items-start gap-3 py-3">
            <input id={id} type="checkbox" className="mt-0.5 h-4 w-4 shrink-0" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)}
                aria-describedby={`${id}-help`} />
            <div className="min-w-0">
                <label htmlFor={id} className="text-sm font-medium text-(--app-foreground)">{label}</label>
                <p id={`${id}-help`} className={cx(mutedCls, 'text-xs')}>{help}</p>
                <FieldError message={error} />
            </div>
        </div>
    );
}

/** A titled group of rules inside the rules card. */
function RuleGroup({ title, help, children }: { title: string; help: string; children: ReactNode }): JSX.Element {
    return (
        <fieldset className="space-y-1">
            <legend className="text-sm font-semibold text-(--app-foreground)">{title}</legend>
            <p className={cx(mutedCls, 'text-xs')}>{help}</p>
            <div className="divide-y divide-(--app-border)">{children}</div>
        </fieldset>
    );
}

function Yes({ value }: { value: boolean | undefined }): JSX.Element {
    const { pt } = usePersonnelFiles();

    return value
        ? <span className="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">{pt('settings.yes')}</span>
        : <span className="text-xs text-(--app-muted-foreground)"><span aria-hidden>—</span><span className="sr-only">{pt('settings.no')}</span></span>;
}

export default function Settings({ personnelSettings, personnelLimits, personnelCentralBusy, personnelOrganizations, personnelDocumentTypes }: Props): JSX.Element {
    const { pt, name, dateTime } = usePersonnelFiles();
    const central = useForm({ central_organization_id: personnelSettings.central_organization_id ?? '', central_unit_id: personnelSettings.central_unit_id ?? '' });
    // The records and archive unit is one work unit of the chosen institution: its units load when the institution changes.
    const [units, setUnits] = useState<Unit[]>([]);
    const [unitsLoading, setUnitsLoading] = useState(false);
    useEffect(() => {
        const organization = central.data.central_organization_id;
        if (!organization) {
            setUnits([]);
            return;
        }
        let live = true;
        setUnitsLoading(true);
        axios.get<{ units: Unit[] }>(route('personnel-files.settings.units'), { params: { organization } })
            .then((response) => { if (live) setUnits(response.data.units); })
            .catch(() => { if (live) setUnits([]); })
            .finally(() => { if (live) setUnitsLoading(false); });

        return () => { live = false; };
    }, [central.data.central_organization_id]);
    const unitLabel = (unit: Unit): string => (unit.parent ? `${name(unit)} — ${name(unit.parent)}` : name(unit));
    const rules = useForm<Rules>({
        max_upload_mb: personnelSettings.max_upload_mb,
        max_files_per_upload: personnelSettings.max_files_per_upload,
        allowed_formats: personnelSettings.allowed_formats,
        reject_duplicate_scans: personnelSettings.reject_duplicate_scans,
        require_page_count: personnelSettings.require_page_count,
        require_dispatch_reference: personnelSettings.require_dispatch_reference,
        transit_overdue_days: personnelSettings.transit_overdue_days,
        require_documents_to_close: personnelSettings.require_documents_to_close,
        require_required_types_to_close: personnelSettings.require_required_types_to_close,
    });
    const errors = rules.errors as Record<string, string | undefined>;
    const [deleting, setDeleting] = useState<DocumentType | null>(null);
    const [busy, setBusy] = useState(false);

    const uploadCeiling = Math.min(50, personnelLimits.server_max_mb);
    const requiredTypes = personnelDocumentTypes.filter((type) => type.is_required && type.is_active);
    const formatError = errors.allowed_formats ?? Object.entries(errors).find(([key]) => key.startsWith('allowed_formats.'))?.[1];
    const toggleFormat = (format: Format, on: boolean) => {
        const chosen = on ? [...rules.data.allowed_formats, format] : rules.data.allowed_formats.filter((f) => f !== format);
        rules.setData('allowed_formats', (Object.keys(FORMAT_LABELS) as Format[]).filter((f) => chosen.includes(f)));
    };
    const saveRules = (event: FormEvent) => {
        event.preventDefault();
        rules.put(route('personnel-files.settings.rules.update'), { preserveScroll: true });
    };
    const saveCentral = (event: FormEvent) => {
        event.preventDefault();
        central.put(route('personnel-files.settings.update'), { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={pt('settings.title')} description={pt('settings.description')} />}>
            <Head title={pt('settings.title')} />
            <div className="mx-auto max-w-6xl space-y-5 pb-6">
                <ActionErrors except={['central_organization_id', 'central_unit_id', ...Object.keys(rules.data), 'type']} />

                {/* 1. The central unit */}
                <form className={cx(cardCls, 'grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]')} onSubmit={saveCentral}>
                    <div>
                        <h2 className={sectionTitleCls}>{pt('settings.centralTitle')}</h2>
                        <p className={cx(mutedCls, 'mt-1')}>{pt('settings.centralHelp')}</p>
                        <dl className="mt-4 space-y-2 text-sm">
                            <div><dt className={cx(mutedCls, 'text-xs')}>{pt('settings.currentCentral')}</dt><dd className="font-medium">{name(personnelSettings.central)}</dd></div>
                            <div><dt className={cx(mutedCls, 'text-xs')}>{pt('settings.currentUnit')}</dt><dd className="font-medium">{name(personnelSettings.central_unit)}</dd></div>
                            {personnelSettings.updated_at && (
                                <div><dt className={cx(mutedCls, 'text-xs')}>{pt('settings.lastChanged')}</dt><dd>{dateTime(personnelSettings.updated_at)}</dd></div>
                            )}
                        </dl>
                    </div>
                    <div className="space-y-4">
                        {!personnelSettings.central_organization_id && <Notice tone="warning" role="alert">{pt('settings.noCentral')}</Notice>}
                        {personnelSettings.central_organization_id && !personnelSettings.central_unit_id && <Notice tone="warning" role="alert">{pt('settings.noCentralUnit')}</Notice>}
                        {personnelCentralBusy > 0 && <Notice tone="warning">{pt('settings.centralBusy', { count: personnelCentralBusy })}</Notice>}
                        <Field label={pt('settings.central')} htmlFor="pf-central" help={pt('settings.centralChoiceHelp')} error={central.errors.central_organization_id}>
                            <SearchableSelect id="pf-central" value={central.data.central_organization_id} placeholder={pt('upload.choose')}
                                options={personnelOrganizations.map((org) => ({ value: org.id, label: name(org) }))}
                                onChange={(value: string) => central.setData((data) => ({ ...data, central_organization_id: value, central_unit_id: value === data.central_organization_id ? data.central_unit_id : '' }))} />
                        </Field>
                        <Field label={pt('settings.centralUnit')} htmlFor="pf-central-unit" error={central.errors.central_unit_id}
                            help={!central.data.central_organization_id ? pt('settings.centralUnitFirst')
                                : unitsLoading ? pt('settings.unitsLoading')
                                    : units.length === 0 ? pt('settings.noUnits') : pt('settings.centralUnitHelp')}>
                            <SearchableSelect id="pf-central-unit" value={central.data.central_unit_id} placeholder={pt('upload.choose')}
                                disabled={!central.data.central_organization_id || unitsLoading || units.length === 0}
                                options={units.map((unit) => ({ value: unit.id, label: unitLabel(unit) }))}
                                onChange={(value: string) => central.setData('central_unit_id', value)} />
                        </Field>
                        <div className="flex justify-end">
                            <button type="submit" className={primaryBtn} disabled={central.processing || !central.isDirty || !central.data.central_unit_id
                                || (personnelCentralBusy > 0 && central.data.central_organization_id !== personnelSettings.central_organization_id)}>{pt('settings.saveCentral')}</button>
                        </div>
                    </div>
                </form>

                {/* 2. The rules */}
                <form className={cx(cardCls, 'space-y-5')} onSubmit={saveRules} noValidate>
                    <div>
                        <h2 className={sectionTitleCls}>{pt('settings.rulesTitle')}</h2>
                        <p className={cx(mutedCls, 'mt-1')}>{pt('settings.rulesHelp')}</p>
                    </div>
                    <div className="grid gap-6 lg:grid-cols-2">
                        <RuleGroup title={pt('settings.scanTitle')} help={pt('settings.scanHelp')}>
                            {personnelSettings.max_upload_mb > uploadCeiling && (
                                <div className="pt-3"><Notice tone="warning">{pt('settings.aboveServer', { saved: personnelSettings.max_upload_mb, mb: uploadCeiling })}</Notice></div>
                            )}
                            <div className="grid gap-4 py-3 sm:grid-cols-2">
                                <Field label={pt('settings.maxUpload')} htmlFor="pf-max-mb" help={pt('settings.maxUploadHelp', { mb: uploadCeiling })} error={errors.max_upload_mb}>
                                    <div className="flex items-center gap-2">
                                        <input id="pf-max-mb" type="number" inputMode="numeric" min={1} max={uploadCeiling} className={inputCls} value={rules.data.max_upload_mb}
                                            onChange={(e) => rules.setData('max_upload_mb', Number(e.target.value))} />
                                        <span className={mutedCls}>MB</span>
                                    </div>
                                </Field>
                                <Field label={pt('settings.maxFiles')} htmlFor="pf-max-files" help={pt('settings.maxFilesHelp', { max: 50 })} error={errors.max_files_per_upload}>
                                    <input id="pf-max-files" type="number" inputMode="numeric" min={1} max={50} className={inputCls} value={rules.data.max_files_per_upload}
                                        onChange={(e) => rules.setData('max_files_per_upload', Number(e.target.value))} />
                                </Field>
                            </div>
                            <div className="py-3" role="group" aria-labelledby="pf-formats-label">
                                <p id="pf-formats-label" className="text-sm font-medium text-(--app-foreground)">{pt('settings.formats')}</p>
                                <p className={cx(mutedCls, 'text-xs')}>{pt('settings.formatsHelp')}</p>
                                <div className="mt-2 flex flex-wrap gap-4">
                                    {(Object.keys(FORMAT_LABELS) as Format[]).map((format) => (
                                        <label key={format} className="inline-flex items-center gap-2 text-sm">
                                            <input type="checkbox" className="h-4 w-4" checked={rules.data.allowed_formats.includes(format)} onChange={(e) => toggleFormat(format, e.target.checked)} />
                                            {FORMAT_LABELS[format]}
                                        </label>
                                    ))}
                                </div>
                                <FieldError message={formatError} />
                            </div>
                            <RuleCheck id="pf-duplicates" label={pt('settings.rejectDuplicates')} help={pt('settings.rejectDuplicatesHelp')} error={errors.reject_duplicate_scans}
                                checked={rules.data.reject_duplicate_scans} onChange={(v) => rules.setData('reject_duplicate_scans', v)} />
                            <RuleCheck id="pf-pages" label={pt('settings.requirePages')} help={pt('settings.requirePagesHelp')} error={errors.require_page_count}
                                checked={rules.data.require_page_count} onChange={(v) => rules.setData('require_page_count', v)} />
                        </RuleGroup>

                        <RuleGroup title={pt('settings.moveTitle')} help={pt('settings.moveHelp')}>
                            <RuleCheck id="pf-dispatch" label={pt('settings.requireDispatch')} help={pt('settings.requireDispatchHelp')} error={errors.require_dispatch_reference}
                                checked={rules.data.require_dispatch_reference} onChange={(v) => rules.setData('require_dispatch_reference', v)} />
                            <div className="py-3">
                                <Field label={pt('settings.overdueDays')} htmlFor="pf-overdue" help={pt('settings.overdueDaysHelp', { max: 90 })} error={errors.transit_overdue_days} className="max-w-xs">
                                    <div className="flex items-center gap-2">
                                        <input id="pf-overdue" type="number" inputMode="numeric" min={1} max={90} className={inputCls} value={rules.data.transit_overdue_days}
                                            onChange={(e) => rules.setData('transit_overdue_days', Number(e.target.value))} />
                                        <span className={cx(mutedCls, 'whitespace-nowrap')}>{pt('settings.days')}</span>
                                    </div>
                                </Field>
                            </div>
                            <RuleCheck id="pf-close-docs" label={pt('settings.requireDocuments')} help={pt('settings.requireDocumentsHelp')} error={errors.require_documents_to_close}
                                checked={rules.data.require_documents_to_close} onChange={(v) => rules.setData('require_documents_to_close', v)} />
                            <RuleCheck id="pf-close-required" label={pt('settings.requireRequired')} error={errors.require_required_types_to_close}
                                help={requiredTypes.length > 0
                                    ? pt('settings.requireRequiredHelp', { types: requiredTypes.map((type) => name(type)).join('፣ ') })
                                    : pt('settings.requireRequiredNone')}
                                disabled={requiredTypes.length === 0 && !rules.data.require_required_types_to_close}
                                checked={rules.data.require_required_types_to_close} onChange={(v) => rules.setData('require_required_types_to_close', v)} />
                        </RuleGroup>
                    </div>
                    <div className="flex items-center justify-end gap-2 border-t border-(--app-border) pt-4">
                        <button type="button" className={secondaryBtn} disabled={rules.processing || !rules.isDirty} onClick={() => { rules.reset(); rules.clearErrors(); }}>{pt('settings.undo')}</button>
                        <button type="submit" className={primaryBtn} disabled={rules.processing || !rules.isDirty}>{pt('settings.saveRules')}</button>
                    </div>
                </form>

                {/* 3. The document types */}
                <TableCard>
                    <div className="flex flex-wrap items-start justify-between gap-3 border-b border-(--app-border) px-4 py-3">
                        <div>
                            <h2 className="text-sm font-semibold text-(--app-foreground)">{pt('settings.typesTitle')}</h2>
                            <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{pt('settings.typesHelp')}</p>
                        </div>
                        <Link href={route('personnel-files.settings.types.create')} className={primaryBtn}>{pt('settings.addType')}</Link>
                    </div>
                    <Table>
                        <THead>
                            <Tr>
                                <Th className="w-16">{pt('settings.order')}</Th>
                                <Th>{pt('settings.nameAm')}</Th>
                                <Th>{pt('settings.nameEn')}</Th>
                                <Th>{pt('settings.required')}</Th>
                                <Th>{pt('settings.confidential')}</Th>
                                <Th>{pt('settings.needsReference')}</Th>
                                <Th>{pt('settings.needsDate')}</Th>
                                <Th>{pt('settings.active')}</Th>
                                <Th className="text-end">{pt('settings.documents')}</Th>
                                <Th className="text-end">{pt('common.actions')}</Th>
                            </Tr>
                        </THead>
                        <TBody>
                            {personnelDocumentTypes.map((type) => (
                                <Tr key={type.id} className={type.is_active ? undefined : 'opacity-60'}>
                                    <Td className="tabular-nums">{type.sort_order}</Td>
                                    <Td>{type.name_am}</Td>
                                    <Td>{type.name_en}</Td>
                                    <Td><Yes value={type.is_required} /></Td>
                                    <Td><Yes value={type.is_confidential} /></Td>
                                    <Td><Yes value={type.requires_reference} /></Td>
                                    <Td><Yes value={type.requires_date} /></Td>
                                    <Td><Yes value={type.is_active} /></Td>
                                    <Td className="text-end tabular-nums">{type.documents_count}</Td>
                                    <Td className="text-end">
                                        <AppActionMenu items={[
                                            { label: pt('settings.edit'), href: route('personnel-files.settings.types.edit', type.id) },
                                            { label: pt('settings.delete'), onClick: () => setDeleting(type), show: type.documents_count === 0, variant: 'danger' },
                                        ]} />
                                    </Td>
                                </Tr>
                            ))}
                        </TBody>
                    </Table>
                </TableCard>
            </div>

            <ConfirmationDialog open={deleting !== null} onClose={() => setDeleting(null)} variant="danger" loading={busy}
                title={pt('settings.deleteTitle')} description={pt('settings.deleteDescription', { name: deleting ? name(deleting) : '' })}
                confirmLabel={pt('settings.delete')} cancelLabel={pt('common.keep')}
                onConfirm={() => deleting && router.delete(route('personnel-files.settings.types.destroy', deleting.id), {
                    preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setDeleting(null); },
                })} />
        </AuthenticatedLayout>
    );
}
