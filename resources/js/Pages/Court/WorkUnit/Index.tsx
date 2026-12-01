import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import MemberAvatar from '@/Components/grievances/MemberAvatar';
import SearchableSelect from '@/Components/ui/SearchableSelect';
import { AlertTriangle, CheckCircle, ChevronRight, PencilIcon, Plus, UserPlusIcon, XCircle } from '@/Components/Icons';
import { Building2 } from '@/Components/NavIcons';
import { Alert, AppActionMenu, AppMetricCard, badgeClassName, buttonClassName, cx, inputClassName, selectClassName } from '@/Components/ui';
import { useConfirm } from '@/hooks/useConfirm';
import { useLocale } from '@/hooks/useLocale';
import type {
    BilingualName, CourtPositionGroup, CourtResponsibility, WorkUnitChoice, WorkUnitEmployee, WorkUnitIndexProps, WorkUnitMemberRow, WorkUnitSummary,
} from '@/court/types/workUnit';

/**
 * The court's work unit (ADR 0049). The court is a work unit of its institution:
 * that unit is chosen here, and the employees placed in it are given their court
 * responsibility. One page, top to bottom: the unit, then its staff.
 */

const nameOf = (value: BilingualName | null | undefined, locale: string): string =>
    (locale === 'am' ? value?.name_am || value?.name_en : value?.name_en || value?.name_am) ?? '—';

const employeeName = (employee: { name: string | null; name_en: string | null } | null | undefined, locale: string): string =>
    (locale === 'am' ? employee?.name || employee?.name_en : employee?.name_en || employee?.name) ?? '—';

const today = (): string => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};

/** The bench in one colour, each team in its own; the presiding judge stands out. */
const TONE: Record<CourtResponsibility, 'info' | 'success' | 'neutral' | 'warning'> = {
    presiding_judge: 'success', bench_chair: 'info', judge: 'info',
    bench_service_lead: 'neutral', registrar: 'neutral', court_clerk: 'neutral', bench_assistant: 'neutral', reception: 'neutral',
    information_lead: 'warning', information_verifier: 'warning', records_officer: 'warning', data_encoder: 'warning',
};

type PositionGroups = WorkUnitIndexProps['options']['position_groups'];

/** The three parts of the court's approved structure, in its order. */
const GROUPS: CourtPositionGroup[] = ['bench', 'bench_services', 'information'];

/** The positions as select options, grouped by the part of the structure they belong to. */
function PositionOptions({ groups }: { groups: PositionGroups }) {
    const { t } = useLocale();
    return <>
        {GROUPS.map((group) => (groups[group]?.length
            ? <optgroup key={group} label={t(`cm.work_unit.groups.${group}`)}>
                {groups[group]!.map((position) => <option key={position} value={position}>{t(`cm.work_unit.responsibilities.${position}`)}</option>)}
            </optgroup>
            : null))}
    </>;
}

const panelCls = 'rounded-card border border-(--app-border) bg-(--app-surface) shadow-xs';
const labelCls = 'mb-1 block text-sm font-medium text-(--app-foreground)';
const errorCls = 'mt-1 text-xs text-red-600 dark:text-red-400';

export default function WorkUnitIndex({ work_unit, members, ended, options, can }: WorkUnitIndexProps) {
    const { t } = useLocale();
    const w = (key: string) => t(`cm.work_unit.${key}`);
    const [choosing, setChoosing] = useState(false);
    const [assigning, setAssigning] = useState(false);
    const active = work_unit?.status === 'active';
    const withoutAccount = members.filter((member) => !member.has_account).length;

    return (
        <AuthenticatedLayout header={<PageHeader title={w('title')} description={w('description')} />}>
            <Head title={w('title')} />
            <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                {work_unit === null
                    ? <section className={cx(panelCls, 'p-6')} aria-labelledby="court-unit-none">
                        <div className="flex items-start gap-4">
                            <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary" aria-hidden><Building2 className="h-6 w-6" /></span>
                            <div className="min-w-0">
                                <h2 id="court-unit-none" className="text-base font-semibold text-(--app-foreground)">{w('unit.none_title')}</h2>
                                <p className="mt-1 max-w-2xl text-sm text-(--app-muted-foreground)">{can.designate ? w('unit.none_help') : w('unit.none_no_access')}</p>
                            </div>
                        </div>
                        {can.designate && <div className="mt-5 border-t border-(--app-border) pt-5"><ChooseUnitForm organizations={options.organizations} /></div>}
                    </section>
                    : <>
                        <UnitPanel unit={work_unit} canDesignate={can.designate} choosing={choosing} onChoose={setChoosing} organizations={options.organizations} />

                        <section aria-label={w('unit.heading')} className="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-4">
                            <AppMetricCard label={w('unit.staff_in_unit')} value={work_unit.staff_in_unit} detail={w('unit.staff_in_unit_help')} variant="primary" icon={<Building2 className="h-5 w-5" />} />
                            <AppMetricCard label={w('unit.assigned')} value={members.length} detail={w('unit.assigned_help')} variant="success" icon={<UserPlusIcon className="h-5 w-5" />} />
                            <AppMetricCard label={w('unit.without_account')} value={withoutAccount} detail={w('unit.without_account_help')} variant={withoutAccount > 0 ? 'warning' : 'neutral'} icon={<AlertTriangle className="h-5 w-5" />} />
                        </section>

                        <section className={panelCls} aria-labelledby="court-staff-heading">
                            <header className="flex flex-col gap-3 p-5 sm:flex-row sm:items-start sm:justify-between">
                                <div className="min-w-0">
                                    <h2 id="court-staff-heading" className="text-base font-semibold text-(--app-foreground)">{w('staff.heading')} · {members.length}</h2>
                                    <p className="mt-1 max-w-3xl text-sm text-(--app-muted-foreground)">{w('staff.help')}</p>
                                </div>
                                {active && !assigning && <button type="button" className={cx(buttonClassName({ variant: 'primary' }), 'shrink-0 gap-2')} onClick={() => setAssigning(true)}>
                                    <Plus className="h-4 w-4" aria-hidden />{w('staff.assign')}
                                </button>}
                            </header>

                            {active && assigning && <div className="border-t border-(--app-border) bg-(--app-surface-muted)/40 p-5">
                                <AssignForm unitId={work_unit.id} groups={options.position_groups} onDone={() => setAssigning(false)} />
                            </div>}

                            <div className="border-t border-(--app-border) p-5">
                                {members.length === 0
                                    ? <div className="py-6 text-center">
                                        <p className="text-sm font-medium text-(--app-foreground)">{w('staff.none')}</p>
                                        <p className="mt-1 text-sm text-(--app-muted-foreground)">{w('staff.none_help')}</p>
                                    </div>
                                    : <ul className="grid min-w-0 grid-cols-1 gap-3 md:grid-cols-2">
                                        {members.map((member) => <MemberCard key={member.id} member={member} groups={options.position_groups} />)}
                                    </ul>}
                            </div>
                        </section>

                        <DutiesGuide groups={options.position_groups} />

                        {ended.length > 0 && <details className={cx(panelCls, 'group text-sm')}>
                            <summary className="flex cursor-pointer list-none items-center gap-2 px-5 py-3 font-medium text-(--app-foreground) [&::-webkit-details-marker]:hidden">
                                <ChevronRight className="h-4 w-4 text-(--app-muted-foreground) transition-transform group-open:rotate-90" aria-hidden />{w('staff.ended_heading')} · {ended.length}
                            </summary>
                            <ul className="divide-y divide-(--app-border) border-t border-(--app-border)">
                                {ended.map((row) => <EndedRow key={row.id} row={row} />)}
                            </ul>
                        </details>}
                    </>}
            </div>
        </AuthenticatedLayout>
    );
}

function EndedRow({ row }: { row: WorkUnitIndexProps['ended'][number] }) {
    const { t, locale } = useLocale();
    const w = (key: string) => t(`cm.work_unit.${key}`);
    return <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-3">
        <span className="min-w-0">
            <span className="font-medium text-(--app-foreground)">{employeeName(row.employee, locale)}</span>
            <span className="ml-2 text-(--app-muted-foreground)">{w(`responsibilities.${row.responsibility}`)}</span>
        </span>
        <span className="flex flex-wrap items-center gap-x-3 text-xs text-(--app-muted-foreground)">
            {row.end_reason && <span>{w(`end_reasons.${row.end_reason}`)}</span>}
            <span>{w('staff.ended_on')}: <LocalizedDateDisplay value={row.effective_to} /></span>
        </span>
    </li>;
}

/** The chosen unit, its state, what is still missing, and the way to change it. */
function UnitPanel({ unit, canDesignate, choosing, onChoose, organizations }: {
    unit: WorkUnitSummary; canDesignate: boolean; choosing: boolean; onChoose: (open: boolean) => void; organizations: WorkUnitIndexProps['options']['organizations'];
}) {
    const { t, locale } = useLocale();
    const { confirm } = useConfirm();
    const w = (key: string) => t(`cm.work_unit.${key}`);
    const active = unit.status === 'active';
    const ready = active && unit.problems.length === 0;
    const [busy, setBusy] = useState(false);

    const setStatus = async (status: 'active' | 'inactive') => {
        if (status === 'inactive') {
            const { confirmed } = await confirm({ title: w('unit.set_aside'), description: w('unit.set_aside_confirm'), confirmLabel: w('unit.set_aside'), cancelLabel: t('common.cancel'), variant: 'danger' });
            if (!confirmed) return;
        }
        router.patch(route('court.work-unit.update', unit.id), { status }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };

    return <section className={cx(panelCls, 'overflow-hidden')} aria-labelledby="court-unit-heading">
        <header className="flex flex-col gap-4 p-5 lg:flex-row lg:items-start lg:justify-between">
            <div className="flex min-w-0 gap-4">
                <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary" aria-hidden><Building2 className="h-6 w-6" /></span>
                <div className="min-w-0">
                    <p className="text-xs font-semibold uppercase tracking-wide text-(--app-muted-foreground)">{w('unit.heading')}</p>
                    <div className="mt-1 flex flex-wrap items-center gap-2">
                        <h2 id="court-unit-heading" className="text-lg font-semibold text-(--app-foreground)">{nameOf(unit.unit, locale)}</h2>
                        <span className={badgeClassName(active ? 'success' : 'neutral')}>{active ? w('unit.status_active') : w('unit.status_inactive')}</span>
                        <span className={cx('inline-flex items-center gap-1 text-xs font-medium', ready ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400')}>
                            {ready ? <CheckCircle className="h-3.5 w-3.5" aria-hidden /> : <AlertTriangle className="h-3.5 w-3.5" aria-hidden />}{ready ? w('unit.ready') : w('unit.needs_attention')}
                        </span>
                    </div>
                    <p className="mt-1 text-sm text-(--app-muted-foreground)">{nameOf(unit.organization, locale)}</p>
                </div>
            </div>
            {canDesignate && !choosing && <div className="flex shrink-0 flex-wrap gap-2">
                <button type="button" className={cx(buttonClassName({ variant: 'outline', size: 'sm' }), 'gap-2')} onClick={() => onChoose(true)}><PencilIcon className="h-4 w-4" aria-hidden />{w('unit.change')}</button>
                <button type="button" disabled={busy} className={cx(buttonClassName({ variant: active ? 'destructiveOutline' : 'outline', size: 'sm' }), 'gap-2')} onClick={() => setStatus(active ? 'inactive' : 'active')}>
                    {active ? <XCircle className="h-4 w-4" aria-hidden /> : <CheckCircle className="h-4 w-4" aria-hidden />}{active ? w('unit.set_aside') : w('unit.reactivate')}
                </button>
            </div>}
        </header>

        {unit.problems.length > 0 && <ul className="space-y-1 border-t border-amber-200 bg-amber-50/60 px-5 py-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/20 dark:text-amber-200">
            {unit.problems.map((problem) => <li key={problem} className="flex items-start gap-2"><AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden /><span>{problem}</span></li>)}
        </ul>}

        {choosing && <div className="border-t border-(--app-border) bg-(--app-surface-muted)/40 p-5">
            <Alert tone="warning" className="mb-4">{w('unit.change_help')}</Alert>
            <ChooseUnitForm organizations={organizations} initialOrganizationId={unit.organization?.id} onCancel={() => onChoose(false)} onDone={() => onChoose(false)} />
        </div>}
    </section>;
}

/** Institution first, then one of its work units. The units are fetched for the institution chosen. */
function ChooseUnitForm({ organizations, initialOrganizationId, onCancel, onDone }: {
    organizations: WorkUnitIndexProps['options']['organizations']; initialOrganizationId?: string; onCancel?: () => void; onDone?: () => void;
}) {
    const { t, locale } = useLocale();
    const w = (key: string) => t(`cm.work_unit.${key}`);
    const onlyOne = organizations.length === 1 ? organizations[0].id : '';
    const form = useForm({ organization_id: organizations.some((o) => o.id === initialOrganizationId) ? initialOrganizationId! : onlyOne, organization_unit_id: '' });
    const [units, setUnits] = useState<WorkUnitChoice[]>([]);
    const [state, setState] = useState<'idle' | 'loading' | 'ready' | 'error'>('idle');
    const organizationId = form.data.organization_id;

    useEffect(() => {
        if (!organizationId) { setUnits([]); setState('idle'); return; }
        const controller = new AbortController();
        setState('loading');
        fetch(`${route('court.work-unit.units')}?organization_id=${encodeURIComponent(organizationId)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: controller.signal })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error(String(response.status)))))
            .then((rows: WorkUnitChoice[]) => { setUnits(rows); setState('ready'); })
            .catch((error: unknown) => { if ((error as { name?: string })?.name !== 'AbortError') { setUnits([]); setState('error'); } });
        return () => controller.abort();
    }, [organizationId]);

    const organizationOptions = useMemo(() => organizations.map((o) => ({ value: o.id, label: nameOf(o, locale), keywords: `${o.name_en ?? ''} ${o.name_am ?? ''}` })), [organizations, locale]);
    const unitOptions = useMemo(() => units.map((u) => {
        const parent = locale === 'am' ? u.parent_am || u.parent_en : u.parent_en || u.parent_am;
        return { value: u.id, label: parent ? `${nameOf(u, locale)} (${w('unit.under').replace(':parent', parent)})` : nameOf(u, locale), keywords: `${u.name_en ?? ''} ${u.name_am ?? ''}` };
    }), [units, locale, t]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('court.work-unit.store'), { preserveScroll: true, onSuccess: () => onDone?.() });
    };

    return <form onSubmit={submit} className="grid gap-4 md:grid-cols-2">
        <div>
            <label htmlFor="court-unit-organization" className={labelCls}>{w('unit.institution')}</label>
            <SearchableSelect id="court-unit-organization" value={form.data.organization_id} options={organizationOptions} placeholder={w('unit.institution_placeholder')}
                onChange={(value) => form.setData({ organization_id: value, organization_unit_id: '' })} />
            {form.errors.organization_id && <p role="alert" className={errorCls}>{form.errors.organization_id}</p>}
        </div>
        <div>
            <label htmlFor="court-unit-unit" className={labelCls}>{w('unit.work_unit')}</label>
            <SearchableSelect id="court-unit-unit" value={form.data.organization_unit_id} options={unitOptions} disabled={state !== 'ready' || units.length === 0}
                placeholder={!organizationId ? w('unit.work_unit_first') : state === 'loading' ? w('unit.loading_units') : w('unit.work_unit_placeholder')}
                onChange={(value) => form.setData('organization_unit_id', value)} />
            {state === 'error' && <p role="alert" className={errorCls}>{w('unit.units_failed')}</p>}
            {state === 'ready' && units.length === 0 && <p className="mt-1 text-xs text-(--app-muted-foreground)">{w('unit.no_units')}</p>}
            {form.errors.organization_unit_id && <p role="alert" className={errorCls}>{form.errors.organization_unit_id}</p>}
        </div>
        <div className="flex flex-wrap justify-end gap-2 md:col-span-2">
            {onCancel && <button type="button" className={buttonClassName({ variant: 'outline' })} onClick={onCancel}>{w('unit.cancel')}</button>}
            <button type="submit" className={buttonClassName({ variant: 'primary' })} disabled={form.processing || !form.data.organization_unit_id}>{w('unit.save')}</button>
        </div>
    </form>;
}

/** One employee of the work unit, a responsibility and the day it starts. */
function AssignForm({ unitId, groups, onDone }: { unitId: string; groups: PositionGroups; onDone: () => void }) {
    const { t, locale } = useLocale();
    const w = (key: string) => t(`cm.work_unit.${key}`);
    const form = useForm({ employee_id: '', responsibility: 'judge' as CourtResponsibility, effective_from: today() });
    const [candidates, setCandidates] = useState<WorkUnitEmployee[]>([]);
    const [state, setState] = useState<'loading' | 'ready' | 'error'>('loading');

    useEffect(() => {
        const controller = new AbortController();
        fetch(route('court.work-unit.candidates'), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: controller.signal })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error(String(response.status)))))
            .then((rows: WorkUnitEmployee[]) => { setCandidates(rows); setState('ready'); })
            .catch((error: unknown) => { if ((error as { name?: string })?.name !== 'AbortError') setState('error'); });
        return () => controller.abort();
    }, []);

    const employeeOptions = useMemo(() => candidates.map((e) => {
        const position = nameOf(e.position, locale);
        return {
            value: e.id,
            label: [employeeName(e, locale), e.employee_number, position !== '—' ? position : null].filter(Boolean).join(' · '),
            keywords: `${e.name ?? ''} ${e.name_en ?? ''} ${e.employee_number ?? ''}`,
        };
    }), [candidates, locale]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('court.work-unit.members.store', unitId), { preserveScroll: true, onSuccess: onDone });
    };

    return <form onSubmit={submit} className="grid gap-4 md:grid-cols-4">
        <div className="md:col-span-2">
            <label htmlFor="court-assign-employee" className={labelCls}>{w('staff.employee')}</label>
            <SearchableSelect id="court-assign-employee" value={form.data.employee_id} options={employeeOptions} disabled={state !== 'ready' || candidates.length === 0}
                placeholder={state === 'loading' ? w('staff.loading_employees') : w('staff.employee_placeholder')} searchPlaceholder={w('staff.employee_search')}
                onChange={(value) => form.setData('employee_id', value)} />
            {state === 'error' && <p role="alert" className={errorCls}>{w('staff.employees_failed')}</p>}
            {state === 'ready' && candidates.length === 0 && <p className="mt-1 text-xs text-(--app-muted-foreground)">{w('staff.no_candidates')}</p>}
            {form.errors.employee_id && <p role="alert" className={errorCls}>{form.errors.employee_id}</p>}
        </div>
        <div>
            <label htmlFor="court-assign-responsibility" className={labelCls}>{w('staff.responsibility')}</label>
            <select id="court-assign-responsibility" className={cx(selectClassName, 'w-full')} value={form.data.responsibility} onChange={(event) => form.setData('responsibility', event.target.value as CourtResponsibility)}>
                <PositionOptions groups={groups} />
            </select>
            {form.errors.responsibility && <p role="alert" className={errorCls}>{form.errors.responsibility}</p>}
        </div>
        <div>
            <label htmlFor="court-assign-from" className={labelCls}>{w('staff.effective_from')}</label>
            <LocalizedDatePicker id="court-assign-from" required className={cx(inputClassName, 'w-full')} value={form.data.effective_from} onChange={(date) => form.setData('effective_from', date)} />
            {form.errors.effective_from && <p role="alert" className={errorCls}>{form.errors.effective_from}</p>}
        </div>
        <p className="text-xs text-(--app-muted-foreground) md:col-span-2">{w(`duties.${form.data.responsibility}`)}</p>
        <div className="flex flex-wrap justify-end gap-2 md:col-span-2">
            <button type="button" className={buttonClassName({ variant: 'outline' })} onClick={onDone}>{w('unit.cancel')}</button>
            <button type="submit" className={buttonClassName({ variant: 'primary' })} disabled={form.processing || !form.data.employee_id}>{w('staff.save')}</button>
        </div>
    </form>;
}

function MemberCard({ member, groups }: { member: WorkUnitMemberRow; groups: PositionGroups }) {
    const { t, locale } = useLocale();
    const { confirm } = useConfirm();
    const w = (key: string) => t(`cm.work_unit.${key}`);
    const name = employeeName(member.employee, locale);
    const [editing, setEditing] = useState(false);
    const form = useForm({ responsibility: member.responsibility });
    const [busy, setBusy] = useState(false);

    const end = async () => {
        const { confirmed } = await confirm({
            title: w('staff.end_confirm_title'), description: w('staff.end_confirm').replace(':name', name),
            confirmLabel: w('staff.end'), cancelLabel: t('common.cancel'), variant: 'danger',
        });
        if (confirmed) router.post(route('court.work-unit.members.end', member.id), {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };
    const save = (event: FormEvent) => {
        event.preventDefault();
        form.patch(route('court.work-unit.members.update', member.id), { preserveScroll: true, onSuccess: () => setEditing(false) });
    };
    const line = (children: ReactNode, className: string) => <p className={cx('truncate', className)}>{children}</p>;

    return <li className={cx('flex min-w-0 items-start gap-3 rounded-lg border border-(--app-border) bg-(--app-surface) p-3', busy && 'opacity-60')}>
        <MemberAvatar name={name} tier={member.responsibility === 'presiding_judge' ? 'lead' : member.responsibility === 'bench_chair' ? 'second' : 'member'} />
        <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2">
                <span className="truncate font-medium text-(--app-foreground)">{name}</span>
                <span className={badgeClassName(TONE[member.responsibility])}>{w(`responsibilities.${member.responsibility}`)}</span>
                {member.is_self && <span className="text-xs text-(--app-muted-foreground)">({w('staff.you')})</span>}
            </div>
            {member.employee?.position && line(nameOf(member.employee.position, locale), 'mt-0.5 text-sm text-(--app-foreground)')}
            {member.employee?.unit && line(nameOf(member.employee.unit, locale), 'mt-0.5 text-xs text-(--app-muted-foreground)')}
            <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-(--app-muted-foreground)">
                {member.employee?.employee_number && <span>{member.employee.employee_number}</span>}
                <span>{w('staff.since')} <LocalizedDateDisplay value={member.effective_from} /></span>
                {!member.has_account && <span className="inline-flex items-center gap-1 font-medium text-amber-700 dark:text-amber-400" title={w('staff.no_account_help')}>
                    <AlertTriangle className="h-3.5 w-3.5" aria-hidden />{w('staff.no_account')}
                </span>}
            </div>
            {editing && <form onSubmit={save} className="mt-3 flex flex-wrap items-end gap-2">
                <div className="min-w-40 flex-1">
                    <label htmlFor={`court-member-${member.id}`} className="sr-only">{w('staff.responsibility')}</label>
                    <select id={`court-member-${member.id}`} className={cx(selectClassName, 'w-full')} value={form.data.responsibility} onChange={(event) => form.setData('responsibility', event.target.value as CourtResponsibility)}>
                        <PositionOptions groups={groups} />
                    </select>
                </div>
                <button type="submit" className={buttonClassName({ variant: 'primary', size: 'sm' })} disabled={form.processing}>{w('staff.save_responsibility')}</button>
                <button type="button" className={buttonClassName({ variant: 'outline', size: 'sm' })} onClick={() => { form.reset(); form.clearErrors(); setEditing(false); }}>{w('unit.cancel')}</button>
                {form.errors.responsibility && <p role="alert" className={cx(errorCls, 'w-full')}>{form.errors.responsibility}</p>}
            </form>}
        </div>
        {!member.is_self && <div className="shrink-0">
            <AppActionMenu label={`${t('common.actions')}: ${name}`} items={[
                { label: w('staff.change_responsibility'), icon: <PencilIcon className="h-4 w-4" />, onClick: () => setEditing(true) },
                { label: w('staff.end'), icon: <XCircle className="h-4 w-4" />, variant: 'danger', onClick: end, separatorBefore: true },
            ]} />
        </div>}
    </li>;
}

/** What each position does in the system, by part of the court's structure; folded by default. */
function DutiesGuide({ groups }: { groups: PositionGroups }) {
    const { t } = useLocale();
    const w = (key: string) => t(`cm.work_unit.${key}`);
    return <details className={cx(panelCls, 'group text-sm')}>
        <summary className="flex cursor-pointer list-none items-center gap-2 px-5 py-3 font-medium text-(--app-foreground) [&::-webkit-details-marker]:hidden">
            <ChevronRight className="h-4 w-4 text-(--app-muted-foreground) transition-transform group-open:rotate-90" aria-hidden />{w('duties.heading')}
        </summary>
        <div className="space-y-5 border-t border-(--app-border) px-5 py-4">
            {GROUPS.map((group) => (groups[group]?.length ? <section key={group} aria-label={w(`groups.${group}`)}>
                <h3 className="text-xs font-semibold uppercase tracking-wide text-(--app-muted-foreground)">{w(`groups.${group}`)}</h3>
                <dl className="mt-2 grid gap-4 md:grid-cols-2">
                    {groups[group]!.map((position) => <div key={position}>
                        <dt className="flex items-center gap-2 font-semibold text-(--app-foreground)"><span className={badgeClassName(TONE[position])}>{w(`responsibilities.${position}`)}</span></dt>
                        <dd className="mt-1 text-(--app-muted-foreground)">{w(`duties.${position}`)}</dd>
                    </div>)}
                </dl>
            </section> : null))}
        </div>
    </details>;
}
