import { PencilIcon, Plus } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import SearchableSelect from '@/Components/ui/SearchableSelect';
import { AppActionMenu, Table, TableCard, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Field, Notice, SectionNav, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, useHrAudit,
    type Bilingual, type Powers,
} from '@/modules/hr-audit/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useState, type FormEvent, type JSX } from 'react';

type Unit = Bilingual & { id: string; parent: (Bilingual & { id: string }) | null };
type NumberRule = 'response_days' | 'reminder_days' | 'escalation_days' | 'retirement_age' | 'minimum_age' | 'max_upload_mb';

interface ChecklistItem {
    id: string;
    area: string;
    code: string;
    text_en: string;
    text_am: string;
    legal_reference: string | null;
    sort_order: number;
    is_active: boolean;
}

interface Props {
    hrAuditCan: Powers;
    hrAuditSettings: Record<NumberRule, number> & {
        audit_organization_id: string | null;
        audit_organization: (Bilingual & { id: string }) | null;
        audit_unit_id: string | null;
        audit_unit: (Bilingual & { id: string }) | null;
        disabled_rules: string[];
    };
    hrAuditStaffCount: number;
    hrAuditLimits: { response_days: number; reminder_days: number; escalation_days: number; max_upload_mb: number };
    hrAuditRuleCodes: string[];
    hrAuditOrganizations: Array<Bilingual & { id: string }>;
    hrAuditChecklist: ChecklistItem[];
}

export default function Settings({ hrAuditCan: can, hrAuditSettings: settings, hrAuditStaffCount: staffCount, hrAuditLimits: limits, hrAuditRuleCodes: ruleCodes, hrAuditOrganizations: organizations, hrAuditChecklist: checklist }: Props): JSX.Element {
    const { ha, name, text } = useHrAudit();
    const unit = useForm({ audit_organization_id: settings.audit_organization_id ?? '', audit_unit_id: settings.audit_unit_id ?? '' });
    // The audit unit is one work unit of the chosen institution: its units load when the institution changes.
    const [units, setUnits] = useState<Unit[]>([]);
    const [unitsLoading, setUnitsLoading] = useState(false);
    useEffect(() => {
        const organization = unit.data.audit_organization_id;
        if (!organization) {
            setUnits([]);
            return;
        }
        let live = true;
        setUnitsLoading(true);
        axios.get<{ units: Unit[] }>(route('hr-audit.settings.units'), { params: { organization } })
            .then((response) => { if (live) setUnits(response.data.units); })
            .catch(() => { if (live) setUnits([]); })
            .finally(() => { if (live) setUnitsLoading(false); });

        return () => { live = false; };
    }, [unit.data.audit_organization_id]);
    const unitLabel = (row: Unit): string => (row.parent ? `${name(row)} — ${name(row.parent)}` : name(row));

    const rules = useForm({
        response_days: String(settings.response_days),
        reminder_days: String(settings.reminder_days),
        escalation_days: String(settings.escalation_days),
        retirement_age: String(settings.retirement_age),
        minimum_age: String(settings.minimum_age),
        max_upload_mb: String(settings.max_upload_mb),
        disabled_rules: settings.disabled_rules,
    });
    const errors = rules.errors as Record<string, string | undefined>;
    const toggleRule = (code: string, on: boolean) => rules.setData('disabled_rules', on ? rules.data.disabled_rules.filter((c) => c !== code) : [...rules.data.disabled_rules, code]);
    const numberField = (key: NumberRule, min: number, max: number): JSX.Element => (
        <Field label={ha(`settings.${key}`)} htmlFor={`ha-set-${key}`} error={errors[key]} help={ha(`settings.${key}Help`, { min, max })}>
            <input id={`ha-set-${key}`} type="number" min={min} max={max} className={inputCls} required value={rules.data[key]} onChange={(e) => rules.setData(key, e.target.value)} />
        </Field>
    );

    const saveUnit = (event: FormEvent) => {
        event.preventDefault();
        unit.put(route('hr-audit.settings.update'), { preserveScroll: true });
    };
    const saveRules = (event: FormEvent) => {
        event.preventDefault();
        rules.put(route('hr-audit.settings.rules.update'), { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={ha('settings.title')} description={ha('settings.description')} />}>
            <Head title={ha('settings.title')} />
            <div className="space-y-5 pb-6">
                <SectionNav can={can} current="settings" />
                <ActionErrors except={['audit_organization_id', 'audit_unit_id', ...Object.keys(rules.data)]} />

                <form className={cx(cardCls, 'grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]')} onSubmit={saveUnit} noValidate>
                    <div>
                        <h2 className={sectionTitleCls}>{ha('settings.unitTitle')}</h2>
                        <p className={cx(mutedCls, 'mt-1')}>{ha('settings.unitHelp')}</p>
                        <dl className="mt-4 space-y-2 text-sm">
                            <div><dt className={cx(mutedCls, 'text-xs')}>{ha('settings.currentInstitution')}</dt><dd className="font-medium">{name(settings.audit_organization)}</dd></div>
                            <div><dt className={cx(mutedCls, 'text-xs')}>{ha('settings.currentUnit')}</dt><dd className="font-medium">{name(settings.audit_unit)}</dd></div>
                            <div><dt className={cx(mutedCls, 'text-xs')}>{ha('settings.staffCount')}</dt><dd className="font-medium">{staffCount}</dd></div>
                        </dl>
                    </div>
                    <div className="space-y-4">
                        {!settings.audit_unit_id && <Notice tone="warning">{ha('settings.noUnit')}</Notice>}
                        {settings.audit_unit_id && staffCount === 0 && <Notice tone="warning">{ha('settings.noStaff')}</Notice>}
                        <Field label={ha('settings.institution')} htmlFor="ha-set-org" error={unit.errors.audit_organization_id}>
                            <SearchableSelect id="ha-set-org" value={unit.data.audit_organization_id} placeholder={ha('common.choose')}
                                options={organizations.map((org) => ({ value: org.id, label: name(org) }))}
                                onChange={(value: string) => unit.setData((data) => ({ audit_organization_id: value, audit_unit_id: value === data.audit_organization_id ? data.audit_unit_id : '' }))} />
                        </Field>
                        <Field label={ha('settings.unit')} htmlFor="ha-set-unit" error={unit.errors.audit_unit_id}
                            help={!unit.data.audit_organization_id ? ha('settings.unitFirst') : unitsLoading ? ha('settings.unitsLoading') : units.length === 0 ? ha('settings.noUnits') : ha('settings.unitPickHelp')}>
                            <SearchableSelect id="ha-set-unit" value={unit.data.audit_unit_id} placeholder={ha('common.choose')}
                                disabled={!unit.data.audit_organization_id || unitsLoading || units.length === 0}
                                options={units.map((row) => ({ value: row.id, label: unitLabel(row) }))}
                                onChange={(value: string) => unit.setData('audit_unit_id', value)} />
                        </Field>
                        <div className="flex justify-end">
                            <button type="submit" className={primaryBtn} disabled={unit.processing || !unit.isDirty || !unit.data.audit_unit_id}>{ha('common.save')}</button>
                        </div>
                    </div>
                </form>

                <form className={cx(cardCls, 'space-y-5')} onSubmit={saveRules} noValidate>
                    <div>
                        <h2 className={sectionTitleCls}>{ha('settings.rulesTitle')}</h2>
                        <p className={cx(mutedCls, 'mt-1')}>{ha('settings.rulesHelp')}</p>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {numberField('response_days', 1, limits.response_days)}
                        {numberField('reminder_days', 1, limits.reminder_days)}
                        {numberField('escalation_days', 1, limits.escalation_days)}
                        {numberField('retirement_age', 40, 80)}
                        {numberField('minimum_age', 14, 30)}
                        {numberField('max_upload_mb', 1, limits.max_upload_mb)}
                    </div>
                    <fieldset>
                        <legend className="text-sm font-semibold text-(--app-foreground)">{ha('settings.checksTitle')}</legend>
                        <p className={cx(mutedCls, 'text-xs')}>{ha('settings.checksHelp')}</p>
                        <div className="mt-2 divide-y divide-(--app-border)">
                            {ruleCodes.map((code) => (
                                <div key={code} className="flex items-start gap-3 py-3">
                                    <input id={`ha-rule-${code}`} type="checkbox" className="mt-0.5 h-4 w-4 shrink-0" checked={!rules.data.disabled_rules.includes(code)}
                                        onChange={(e) => toggleRule(code, e.target.checked)} aria-describedby={`ha-rule-${code}-help`} />
                                    <div className="min-w-0">
                                        <label htmlFor={`ha-rule-${code}`} className="text-sm font-medium text-(--app-foreground)">{ha(`rules.${code}.title`)}</label>
                                        <p id={`ha-rule-${code}-help`} className={cx(mutedCls, 'text-xs')}>{ha(`rules.${code}.help`)}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </fieldset>
                    <div className="flex justify-end">
                        <button type="submit" className={primaryBtn} disabled={rules.processing || !rules.isDirty}>{ha('common.save')}</button>
                    </div>
                </form>

                <TableCard>
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-(--app-border) px-4 py-3">
                        <div>
                            <h2 className="text-sm font-semibold text-(--app-foreground)">{ha('settings.checklistTitle')}</h2>
                            <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{ha('settings.checklistHelp')}</p>
                        </div>
                        <Link href={route('hr-audit.settings.checklist.create')} className={cx(secondaryBtn, 'gap-2')}><Plus className="h-4 w-4" aria-hidden />{ha('settings.addItem')}</Link>
                    </div>
                    <Table>
                        <THead><Tr><Th>{ha('show.code')}</Th><Th>{ha('findings.area')}</Th><Th>{ha('show.requirement')}</Th><Th>{ha('check.legalReference')}</Th><Th>{ha('common.state')}</Th><Th className="text-end">{ha('common.actions')}</Th></Tr></THead>
                        <TBody>
                            {checklist.map((item) => (
                                <Tr key={item.id}>
                                    <Td className="whitespace-nowrap font-mono text-xs">{item.code}</Td>
                                    <Td>{ha(`areas.${item.area}`)}</Td>
                                    <Td>{text(item)}</Td>
                                    <Td>{item.legal_reference ?? '—'}</Td>
                                    <Td><span className={badgeClassName(item.is_active ? 'success' : 'neutral')}>{ha(item.is_active ? 'settings.inUse' : 'settings.notInUse')}</span></Td>
                                    <Td className="whitespace-nowrap text-end">
                                        <div className="flex justify-end">
                                            <AppActionMenu items={[{ label: ha('common.edit'), href: route('hr-audit.settings.checklist.edit', item.id), icon: <PencilIcon className="h-4 w-4" /> }]} />
                                        </div>
                                    </Td>
                                </Tr>
                            ))}
                        </TBody>
                    </Table>
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
