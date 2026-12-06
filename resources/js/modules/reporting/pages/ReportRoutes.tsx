import ConfirmationDialog from '@/Components/ConfirmationDialog';
import { PencilIcon, Plus, XCircle } from '@/Components/Icons';
import Modal from '@/Components/Modal';
import { Building2, ChevronRight, SignpostIcon } from '@/Components/NavIcons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, AppMetricCard, FilterField, FilterPanel, ListPagination, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors } from '@/modules/reporting/components/Notices';
import { OrganizationPicker } from '@/modules/reporting/components/Pickers';
import { badge, inputCls, labelCls, panelCls, primaryBtn, secondaryBtn, useReporting } from '@/modules/reporting/lib/helpers';
import type { OrganizationRef, Paginated, UnitRef } from '@/modules/reporting/types';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type JSX } from 'react';

type Kind = 'organization' | 'unit';

interface Ref { id: string; code: string | null; name_en: string | null; name_am: string | null }

interface RouteRow {
    id: string;
    /** Only for unit routes: the institution the units belong to. */
    organization?: OrganizationRef;
    from: Ref;
    /** Null for an institution with no reporting line in the structure. */
    to: Ref | null;
    from_active?: boolean;
    to_active?: boolean;
    has_follow_up_unit?: boolean;
    path: (Ref & { follow_up?: boolean })[];
    set_at?: string | null;
    /** Institution tab: every line registered for the institution on the reporting-lines page. */
    lines?: RegisteredLine[];
}

interface RegisteredLine {
    id: string;
    via: Ref & { type: string };
    target: Ref & { type: string; organization_id: string | null };
    /** The institution the target belongs to; null when the target is gone. */
    institution: Ref | null;
    type_label: string;
    primary: boolean;
    status: string;
    from: string | null;
    to: string | null;
    /** The target lies in the same institution. */
    inside: boolean;
    /** This is the line the institution's reports follow. */
    carries: boolean;
}

interface Props {
    routes: Paginated<RouteRow>;
    summary: { institutions: number; unit_routes: number };
    filters: { kind: Kind; search: string };
    can: { manage: boolean };
}

interface Editing { organization: OrganizationRef | null; fromUnitId: string; toId: string }

/**
 * Report routes, one plain table per kind: between institutions (the reporting
 * lines of the organization structure, read only here), and inside an
 * institution (which unit a unit's reports pass through on the way to the
 * follow-up unit, set here).
 */
export default function ReportRoutes({ routes, summary, filters, can }: Props): JSX.Element {
    const { rt, name, date } = useReporting();
    const [search, setSearch] = useState(filters.search);
    const [editing, setEditing] = useState<Editing | null>(null);
    const [removing, setRemoving] = useState<RouteRow | null>(null);
    const kind = filters.kind;
    const filtered = filters.search !== '';
    const go = (params: Record<string, string>) => router.get(route('reporting.routes.index'), params, { preserveState: true });
    const add = kind === 'organization' ? (
        <Link href={route('reporting-lines.index')} className={cx(secondaryBtn, 'gap-2')}>
            <SignpostIcon className="h-4 w-4" aria-hidden />{rt('routes.openReportingLines')}
        </Link>
    ) : can.manage && (
        <button type="button" className={cx(primaryBtn, 'gap-2')} onClick={() => setEditing({ organization: null, fromUnitId: '', toId: '' })}>
            <Plus className="h-4 w-4" aria-hidden />{rt('routes.add')}
        </button>
    );
    const label = (ref: Ref, active = true) => (
        <>
            <span className="font-medium text-(--app-foreground)">{name(ref)}</span>
            {ref.code && <span className="ms-1.5 text-xs text-(--app-muted-foreground)">{ref.code}</span>}
            {!active && <span className={cx(badge('warning'), 'ms-1.5')}>{rt('routes.inactive')}</span>}
        </>
    );

    return (
        <AuthenticatedLayout header={<PageHeader title={rt('routes.title')} description={rt('routes.description')} actions={add} />}>
            <Head title={rt('routes.title')} />
            <ActionErrors />
            <div className="space-y-5 pb-4">
                <section aria-label={rt('routes.title')} className="grid grid-cols-2 gap-3 sm:gap-4">
                    <AppMetricCard label={rt('routes.institutions')} value={summary.institutions} detail={rt('routes.institutionsHelp')} variant="primary" icon={<Building2 className="h-5 w-5" />} />
                    <AppMetricCard label={rt('routes.unitRoutes')} value={summary.unit_routes} detail={rt('routes.unitRoutesHelp')} variant="primary" icon={<SignpostIcon className="h-5 w-5" />} />
                </section>

                <details className="group rounded-card border border-(--app-border) bg-(--app-surface) text-sm">
                    <summary className="flex cursor-pointer list-none items-center gap-2 px-5 py-3 font-medium text-(--app-foreground) [&::-webkit-details-marker]:hidden">
                        <ChevronRight className="h-4 w-4 text-(--app-muted-foreground) transition-transform group-open:rotate-90" aria-hidden />{rt('routes.guideTitle')}
                    </summary>
                    <dl className="grid gap-4 border-t border-(--app-border) px-5 py-4 md:grid-cols-3">
                        {(['institutions', 'units', 'sees'] as const).map((key) => (
                            <div key={key}>
                                <dt className="font-semibold text-(--app-foreground)">{rt(`routes.guide.${key}Title`)}</dt>
                                <dd className="mt-1 text-(--app-muted-foreground)">{rt(`routes.guide.${key}`)}</dd>
                            </div>
                        ))}
                    </dl>
                </details>

                <div role="tablist" aria-label={rt('routes.title')} className="flex gap-1 border-b border-(--app-border)">
                    {(['organization', 'unit'] as const).map((tab) => (
                        <button key={tab} type="button" role="tab" aria-selected={kind === tab} onClick={() => go({ kind: tab })}
                            className={cx('-mb-px border-b-2 px-4 py-2 text-sm font-medium', kind === tab ? 'border-primary text-primary' : 'border-transparent text-(--app-muted-foreground) hover:text-(--app-foreground)')}>
                            {rt(tab === 'organization' ? 'routes.tabInstitutions' : 'routes.tabUnits')}
                        </button>
                    ))}
                </div>

                <FilterPanel onSubmit={() => go(search.trim() === '' ? { kind } : { kind, search: search.trim() })} onReset={() => go({ kind })} hasActiveFilters={filtered}>
                    <FilterField label={rt('routes.search')} wide><input type="search" className={inputCls} value={search} onChange={(event) => setSearch(event.target.value)} /></FilterField>
                </FilterPanel>

                {routes.data.length === 0 ? (
                    <div className="flex flex-col items-center rounded-card border border-dashed border-(--app-border-strong) bg-(--app-surface) px-6 py-14 text-center">
                        <span className="flex h-12 w-12 items-center justify-center rounded-full bg-primary/10 text-primary"><SignpostIcon className="h-6 w-6" /></span>
                        <h2 className="mt-4 text-base font-semibold text-(--app-foreground)">{rt(filtered ? 'routes.noMatches' : kind === 'organization' ? 'routes.emptyInstitutions' : 'routes.emptyUnits')}</h2>
                        {!filtered && <p className="mt-1 max-w-md text-sm text-(--app-muted-foreground)">{rt(kind === 'organization' ? 'routes.emptyInstitutionsHelp' : 'routes.emptyUnitsHelp')}</p>}
                        {!filtered && can.manage && <div className="mt-5">{add}</div>}
                    </div>
                ) : (
                    <div className="space-y-4">
                        <div className={cx(panelCls, 'overflow-x-auto')}>
                            <table className="w-full min-w-[48rem] text-sm">
                                <caption className="sr-only">{rt(kind === 'organization' ? 'routes.institutionRoutes' : 'routes.unitRoutes')}</caption>
                                <thead>
                                    {kind === 'organization' ? (
                                    <tr className="border-b border-(--app-border) text-xs text-(--app-muted-foreground)">
                                        <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.institution')}</th>
                                        <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.lineFrom')}</th>
                                        <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.line')}</th>
                                        <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.lineTo')}</th>
                                        <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.inEffect')}</th>
                                        <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.carries')}</th>
                                        <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.path')}</th>
                                    </tr>
                                    ) : (
                                    <tr className="border-b border-(--app-border) text-xs text-(--app-muted-foreground)">
                                        {kind === 'unit' && <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.institution')}</th>}
                                        <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.from')}</th>
                                        <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.to')}</th>
                                        <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.path')}</th>
                                        {kind === 'unit' && <th scope="col" className="px-3 py-2.5 text-start font-medium">{rt('routes.col.setOn')}</th>}
                                        {can.manage && kind === 'unit' && <th scope="col" className="px-3 py-2.5 text-end font-medium"><span className="sr-only">{rt('routes.col.actions')}</span></th>}
                                    </tr>
                                    )}
                                </thead>
                                {kind === 'organization' ? routes.data.map((row) => <InstitutionLines key={row.id} row={row} label={label} />) : (
                                <tbody className="divide-y divide-(--app-border)">
                                    {routes.data.map((row) => (
                                        <tr key={row.id} className="align-top hover:bg-(--app-muted)">
                                            {kind === 'unit' && <td className="px-3 py-3">{row.organization ? label(row.organization as Ref) : null}</td>}
                                            <th scope="row" className="px-3 py-3 text-start font-normal">{label(row.from, row.from_active ?? true)}</th>
                                            <td className="px-3 py-3">{row.to ? label(row.to, row.to_active ?? true) : <span className="text-(--app-muted-foreground)">{rt('routes.noLine')}</span>}</td>
                                            <td className="px-3 py-3 text-(--app-muted-foreground)">
                                                {kind === 'unit' && row.has_follow_up_unit === false ? <span className={badge('warning')}>{rt('routes.noFollowUpUnit')}</span> : (
                                                    <ol className="flex flex-wrap items-center gap-x-1 gap-y-0.5">
                                                        <li>{name(row.from)}</li>
                                                        {row.path.map((stop) => (
                                                            <li key={stop.id} className="flex items-center gap-1">
                                                                <span aria-hidden>→</span>
                                                                <span className={stop.follow_up ? 'font-medium text-(--app-foreground)' : undefined}>{name(stop) || stop.code || '?'}</span>
                                                                {stop.follow_up && <span className={badge('info')}>{rt('routes.followUpUnit')}</span>}
                                                            </li>
                                                        ))}
                                                    </ol>
                                                )}
                                            </td>
                                            {kind === 'unit' && <td className="whitespace-nowrap px-3 py-3 text-(--app-muted-foreground)">{row.set_at ? date(row.set_at) : '—'}</td>}
                                            {can.manage && kind === 'unit' && (
                                                <td className="px-3 py-3 text-end">
                                                    <AppActionMenu label={`${rt('routes.col.actions')}: ${name(row.from)}`} items={[
                                                        { label: rt('routes.change'), icon: <PencilIcon className="h-4 w-4" />, onClick: () => setEditing({ organization: row.organization ?? null, fromUnitId: row.from.id, toId: row.to?.id ?? '' }) },
                                                        { label: rt('common.remove'), icon: <XCircle className="h-4 w-4" />, onClick: () => setRemoving(row), variant: 'danger', separatorBefore: true },
                                                    ]} />
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                                )}
                            </table>
                        </div>
                        <ListPagination meta={routes} />
                    </div>
                )}
            </div>

            <Modal show={editing !== null} onClose={() => setEditing(null)} maxWidth="2xl">
                {editing && <RouteForm key={`${editing.organization?.id ?? 'new'}-${editing.fromUnitId}`} initial={editing} onDone={() => setEditing(null)} />}
            </Modal>

            <ConfirmationDialog
                open={removing !== null} onClose={() => setRemoving(null)}
                title={rt('routes.removeTitle')}
                description={rt('routes.removeDescription', { from: removing ? name(removing.from) : '', to: removing?.to ? name(removing.to) : '' })}
                confirmLabel={rt('common.remove')}
                onConfirm={() => removing && router.delete(route('reporting.routes.destroy', removing.id), { preserveScroll: true, onFinish: () => setRemoving(null) })}
            />
        </AuthenticatedLayout>
    );
}

/** One institution on the "between institutions" tab: a table row per line registered for it. */
function InstitutionLines({ row, label }: { row: RouteRow; label: (ref: Ref, active?: boolean) => JSX.Element }): JSX.Element {
    const { rt, name, date } = useReporting();
    const lines = row.lines ?? [];
    const span = Math.max(1, lines.length);
    const cell = 'px-3 py-3';
    const path = (
        <td rowSpan={span} className={cx(cell, 'text-(--app-muted-foreground)')}>
            {row.path.length === 0 ? '—' : (
                <ol className="flex flex-wrap items-center gap-x-1 gap-y-0.5">
                    <li>{name(row.from)}</li>
                    {row.path.map((stop) => <li key={stop.id} className="flex items-center gap-1"><span aria-hidden>→</span><span>{name(stop) || stop.code || '?'}</span></li>)}
                </ol>
            )}
        </td>
    );
    const institution = <th scope="rowgroup" rowSpan={span} className={cx(cell, 'text-start font-normal')}>{label(row.from)}</th>;

    return (
        <tbody className="border-b border-(--app-border) last:border-b-0">
            {lines.length === 0 ? (
                <tr className="align-top">
                    {institution}
                    <td colSpan={5} className={cx(cell, 'text-(--app-muted-foreground)')}>{rt('routes.noLine')}</td>
                    {path}
                </tr>
            ) : lines.map((line, index) => (
                <tr key={line.id} className="align-top">
                    {index === 0 && institution}
                    <td className={cell}>{name(line.via) || line.via.code || '?'}{line.via.code && <span className="ms-1.5 text-xs text-(--app-muted-foreground)">{line.via.code}</span>}</td>
                    <td className={cell}>
                        <span className={badge('info')}>{line.type_label}</span>
                        {line.primary && <span className={cx(badge('neutral'), 'ms-1.5')}>{rt('routes.primary')}</span>}
                    </td>
                    <td className={cell}>
                        {line.target.organization_id === null ? <span className={badge('warning')}>{rt('routes.targetGone')}</span> : (
                            <>
                                <span>{name(line.target) || line.target.code || '?'}</span>
                                {line.target.type !== 'organization' && line.institution && <span className="block text-xs text-(--app-muted-foreground)">{name(line.institution)}</span>}
                                {line.inside && <span className="block text-xs text-(--app-muted-foreground)">{rt('routes.insideInstitution')}</span>}
                            </>
                        )}
                    </td>
                    <td className={cx(cell, 'whitespace-nowrap')}>
                        {line.status !== 'active' && <span className={cx(badge('warning'), 'me-1.5')}>{line.status === 'inactive' ? rt('routes.inactiveLine') : line.status}</span>}
                        <span className="text-(--app-muted-foreground)">{line.from || line.to ? `${line.from ? date(line.from) : '…'} – ${line.to ? date(line.to) : '…'}` : rt('routes.noDates')}</span>
                    </td>
                    <td className={cell}>{line.carries ? <span className={badge('success')}>{rt('routes.carries')}</span> : <span className="text-(--app-muted-foreground)">—</span>}</td>
                    {index === 0 && path}
                </tr>
            ))}
        </tbody>
    );
}

function RouteForm({ initial, onDone }: { initial: Editing; onDone: () => void }): JSX.Element {
    const { rt, name } = useReporting();
    const [organization, setOrganization] = useState<OrganizationRef | null>(initial.organization);
    const [units, setUnits] = useState<UnitRef[]>([]);
    // Changing an existing route starts with its one unit chosen; adding starts empty.
    const [fromUnitIds, setFromUnitIds] = useState<string[]>(initial.fromUnitId === '' ? [] : [initial.fromUnitId]);
    const [toUnitId, setToUnitId] = useState(initial.toId);
    const [filter, setFilter] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        setUnits([]);
        if (!organization) return;
        let current = true;
        window.axios.get(route('reporting.lookups.units'), { params: { organization_id: organization.id } })
            .then((response: { data: { items: UnitRef[] } }) => {
                if (!current) return;
                setUnits(response.data.items);
                // Keep the units being changed; a different institution starts empty.
                const known = (id: string) => response.data.items.some((unit) => unit.id === id);
                setFromUnitIds((chosen) => chosen.filter(known));
                setToUnitId((chosen) => (known(chosen) ? chosen : ''));
            })
            .catch(() => undefined);

        return () => { current = false; };
    }, [organization?.id]);

    // The unit the reports pass through cannot also be one of the senders.
    const senders = fromUnitIds.filter((id) => id !== toUnitId);
    const choosable = units.filter((unit) => unit.id !== toUnitId);
    const needle = filter.trim().toLowerCase();
    const shown = needle === '' ? choosable : choosable.filter((unit) => `${unit.code ?? ''} ${unit.name_en ?? ''} ${unit.name_am ?? ''}`.toLowerCase().includes(needle));
    const allShownChosen = shown.length > 0 && shown.every((unit) => senders.includes(unit.id));
    const toggle = (id: string) => setFromUnitIds((chosen) => (chosen.includes(id) ? chosen.filter((x) => x !== id) : [...chosen, id]));
    const toggleAll = () => setFromUnitIds((chosen) => (allShownChosen
        ? chosen.filter((id) => !shown.some((unit) => unit.id === id))
        : [...new Set([...chosen, ...shown.map((unit) => unit.id)])]));
    const ready = organization !== null && senders.length > 0 && toUnitId !== '';
    const save = (event: FormEvent) => {
        event.preventDefault();
        if (!ready || !organization) return;
        setBusy(true);
        router.post(route('reporting.routes.store'), { organization_id: organization.id, from_unit_ids: senders, to_unit_id: toUnitId }, { preserveScroll: true, onSuccess: onDone, onFinish: () => setBusy(false) });
    };
    const unitSelect = (id: string, value: string, onChange: (value: string) => void, labelKey: string) => (
        <div>
            <label htmlFor={id} className={labelCls}>{rt(labelKey)}</label>
            <select id={id} className={inputCls} required value={value} disabled={organization === null} onChange={(event) => onChange(event.target.value)}>
                <option value="">{rt('settings.unitsChoose')}</option>
                {units.map((unit) => <option key={unit.id} value={unit.id}>{unit.code ? `${unit.code} · ` : ''}{name(unit)}</option>)}
            </select>
        </div>
    );

    return (
        <form onSubmit={save} className="p-6">
            <h2 className="text-lg font-semibold text-(--app-foreground)">{rt(initial.organization ? 'routes.change' : 'routes.add')}</h2>
            <p className="mt-1 text-sm text-(--app-muted-foreground)">{rt('routes.formHelpUnit')}</p>
            <div className="mt-5 space-y-4">
                <OrganizationPicker label={rt('routes.col.institution')} value={organization} onChange={setOrganization} />
                {unitSelect('rr-to', toUnitId, setToUnitId, 'routes.toUnit')}
                <fieldset disabled={organization === null}>
                    <div className="flex items-center justify-between gap-3">
                        <legend className={labelCls}>{rt('routes.fromUnits')}</legend>
                        <span className="text-xs text-(--app-muted-foreground)">{rt('routes.chosenCount', { count: senders.length })}</span>
                    </div>
                    <div className="rounded-lg border border-(--app-border)">
                        <div className="flex flex-wrap items-center gap-3 border-b border-(--app-border) p-2">
                            <input type="search" className={cx(inputCls, 'min-w-40 flex-1')} placeholder={rt('routes.filterUnits')} aria-label={rt('routes.filterUnits')} value={filter} onChange={(event) => setFilter(event.target.value)} />
                            <label className="flex items-center gap-2 text-sm font-medium text-(--app-foreground)">
                                <input type="checkbox" className="h-4 w-4 rounded" checked={allShownChosen} disabled={shown.length === 0} onChange={toggleAll} />
                                {rt(needle === '' ? 'routes.chooseAll' : 'routes.chooseAllShown')}
                            </label>
                        </div>
                        <ul className="max-h-60 divide-y divide-(--app-border) overflow-y-auto">
                            {shown.length === 0 && <li className="px-3 py-3 text-sm text-(--app-muted-foreground)">{rt(organization === null ? 'routes.chooseInstitutionFirst' : 'settings.unitsNone')}</li>}
                            {shown.map((unit) => (
                                <li key={unit.id}>
                                    <label className="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm hover:bg-(--app-muted)">
                                        <input type="checkbox" className="h-4 w-4 rounded" checked={senders.includes(unit.id)} onChange={() => toggle(unit.id)} />
                                        <span className="min-w-0 flex-1 truncate">{name(unit)}</span>
                                        {unit.code && <span className="text-xs text-(--app-muted-foreground)">{unit.code}</span>}
                                    </label>
                                </li>
                            ))}
                        </ul>
                    </div>
                </fieldset>
            </div>
            <div className="mt-6 flex justify-end gap-2">
                <button type="button" className={secondaryBtn} onClick={onDone}>{rt('common.cancel')}</button>
                <button type="submit" className={primaryBtn} disabled={busy || !ready}>{rt('common.save')}</button>
            </div>
        </form>
    );
}
