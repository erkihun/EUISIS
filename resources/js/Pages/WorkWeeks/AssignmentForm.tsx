import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import SearchableSelect from '@/Components/ui/SearchableSelect';
import DayStrip, { DayLegend, type WorkWeekScheduleSummary } from '@/Components/WorkWeeks/DayStrip';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent, ReactNode, useEffect, useState } from 'react';
import { useLocale } from '@/hooks/useLocale';
import { localizedName } from '@/utils/localizedName';
import { FormLabel, buttonClassName, cx, inputClassName, textareaClassName } from '@/Components/ui';

type SubjectType = 'organization' | 'organization_unit' | 'employee';
type Organization = { id: string; name_en: string; name_am: string | null; schedule: string };
type Unit = { id: string; name_en: string; name_am: string | null; schedule: string };
type Employee = { id: string; name_en: string; name_am: string | null; employee_number: string | null };
type Props = {
    workWeekOrganizations: Organization[];
    workWeekSchedules: WorkWeekScheduleSummary[];
    workWeekPreset: { organization_id: string | null; subject_type: SubjectType };
    workWeekToday: string;
};

/** Give an institution, a unit or one employee a work week from a date (ADR 0046). */
export default function WorkWeekAssignmentForm({ workWeekOrganizations, workWeekSchedules, workWeekPreset, workWeekToday }: Props) {
    const { t, locale } = useLocale();
    const [subjectType, setSubjectType] = useState<SubjectType>(workWeekPreset.subject_type);
    const [organizationId, setOrganizationId] = useState(workWeekPreset.organization_id ?? '');
    const [unitId, setUnitId] = useState('');
    const [employeeId, setEmployeeId] = useState('');
    const [units, setUnits] = useState<Unit[]>([]);
    const [employees, setEmployees] = useState<Employee[]>([]);
    const [search, setSearch] = useState('');
    const defaultSchedule = workWeekSchedules.find((s) => s.is_default) ?? workWeekSchedules[0];
    const form = useForm({
        subject_type: subjectType as string,
        subject_id: '',
        work_week_schedule_id: String(defaultSchedule?.id ?? ''),
        effective_from: workWeekToday,
        note: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const name = (n: { name_en: string; name_am: string | null }) => localizedName(n.name_en, n.name_am, locale);
    const organization = workWeekOrganizations.find((o) => o.id === organizationId);
    const unit = units.find((u) => u.id === unitId);
    const chosen = workWeekSchedules.find((s) => String(s.id) === form.data.work_week_schedule_id);

    useEffect(() => {
        setUnits([]);
        setUnitId('');
        setEmployees([]);
        setEmployeeId('');
        if (!organizationId) return;
        lookup(organizationId, '').then((data) => setUnits(data.units));
    }, [organizationId]);

    useEffect(() => {
        if (subjectType !== 'employee' || !organizationId || search.trim().length < 2) {
            setEmployees([]);
            return;
        }
        const timer = window.setTimeout(() => lookup(organizationId, search.trim()).then((data) => setEmployees(data.employees)), 300);
        return () => window.clearTimeout(timer);
    }, [search, subjectType, organizationId]);

    const subjectId = subjectType === 'organization' ? organizationId : subjectType === 'organization_unit' ? unitId : employeeId;
    const follows = subjectType === 'organization' ? organization?.schedule : subjectType === 'organization_unit' ? unit?.schedule : undefined;

    function submit(e: FormEvent) {
        e.preventDefault();
        form.transform((data) => ({ ...data, subject_type: subjectType, subject_id: subjectId }));
        form.post(route('work-weeks.assignments.store'));
    }

    return (
        <AuthenticatedLayout contentWidth="form" header={<PageHeader title={t('workWeeks.assign')} backHref={route('work-weeks.index')} />}>
            <Head title={t('workWeeks.assign')} />
            <form onSubmit={submit} className="overflow-hidden rounded-card border border-(--app-border) bg-(--app-surface)">
                <section className="space-y-5 p-6">
                    <h2 className="text-base font-semibold text-(--app-foreground)">{t('workWeeks.assignWhoTitle')}</h2>
                    <div className="flex flex-wrap gap-2" role="radiogroup" aria-label={t('workWeeks.who')}>
                        {(['organization', 'organization_unit', 'employee'] as const).map((type) => (
                            <button
                                key={type}
                                type="button"
                                role="radio"
                                aria-checked={subjectType === type}
                                onClick={() => setSubjectType(type)}
                                className={cx('h-10 rounded-md px-4 text-sm font-medium', subjectType === type ? 'bg-primary text-white' : 'border border-(--app-border-strong) text-(--app-foreground) hover:bg-(--app-surface-muted)')}
                            >
                                {t(`workWeeks.subjectTypes.${type}`)}
                            </button>
                        ))}
                    </div>
                    {subjectType === 'employee' && <p className="text-xs text-(--app-muted-foreground)">{t('workWeeks.shiftHint')}</p>}

                    <Field label={t('workWeeks.institution')} error={subjectType === 'organization' ? errors.subject_id : undefined}>
                        <SearchableSelect
                            value={organizationId}
                            options={workWeekOrganizations.map((o) => ({ value: o.id, label: name(o), keywords: `${o.name_en} ${o.name_am ?? ''}` }))}
                            onChange={setOrganizationId}
                            placeholder={t('workWeeks.selectInstitution')}
                        />
                    </Field>

                    {subjectType === 'organization_unit' && organizationId && (
                        <Field label={t('workWeeks.unit')} error={errors.subject_id}>
                            <SearchableSelect
                                value={unitId}
                                options={units.map((u) => ({ value: u.id, label: name(u), keywords: `${u.name_en} ${u.name_am ?? ''}` }))}
                                onChange={setUnitId}
                                placeholder={t('workWeeks.selectUnit')}
                            />
                        </Field>
                    )}

                    {subjectType === 'employee' && organizationId && (
                        <Field label={t('workWeeks.employee')} error={errors.subject_id}>
                            <input className={cx(inputClassName, 'w-full')} value={search} onChange={(e) => { setSearch(e.target.value); setEmployeeId(''); }} placeholder={t('workWeeks.searchEmployee')} />
                            {search.trim().length >= 2 && (
                                employees.length === 0
                                    ? <p className="text-xs text-(--app-muted-foreground)">{t('workWeeks.noEmployees')}</p>
                                    : (
                                        <ul className="mt-2 max-h-64 divide-y divide-(--app-border) overflow-y-auto rounded-lg border border-(--app-border)">
                                            {employees.map((emp) => (
                                                <li key={emp.id}>
                                                    <label className={cx('flex cursor-pointer items-center gap-3 px-3 py-2 text-sm', employeeId === emp.id && 'bg-(--app-surface-muted)')}>
                                                        <input type="radio" name="employee" checked={employeeId === emp.id} onChange={() => setEmployeeId(emp.id)} />
                                                        <span className="font-medium text-(--app-foreground)">{name(emp)}</span>
                                                        {emp.employee_number && <span className="text-xs text-(--app-muted-foreground)">{emp.employee_number}</span>}
                                                    </label>
                                                </li>
                                            ))}
                                        </ul>
                                    )
                            )}
                        </Field>
                    )}

                    {follows && <p className="text-sm text-(--app-muted-foreground)">{t('workWeeks.nowFollows').replace('{name}', follows)}</p>}
                </section>

                <section className="space-y-5 border-t border-(--app-border) p-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-base font-semibold text-(--app-foreground)">{t('workWeeks.assignWhatTitle')}</h2>
                        <DayLegend />
                    </div>
                    <fieldset className="space-y-2">
                        <legend className="sr-only">{t('workWeeks.schedule')}</legend>
                        {workWeekSchedules.map((s) => (
                            <label key={s.id ?? s.code} className={cx('flex cursor-pointer flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3', String(s.id) === form.data.work_week_schedule_id ? 'border-primary ring-1 ring-primary' : 'border-(--app-border)')}>
                                <span className="flex items-center gap-3">
                                    <input type="radio" name="work_week_schedule_id" checked={String(s.id) === form.data.work_week_schedule_id} onChange={() => form.setData('work_week_schedule_id', String(s.id))} />
                                    <span className="text-sm font-medium text-(--app-foreground)">{name(s)}</span>
                                </span>
                                <DayStrip days={s.days} />
                            </label>
                        ))}
                        {errors.work_week_schedule_id && <p className="text-xs text-red-600">{errors.work_week_schedule_id}</p>}
                    </fieldset>
                    <div className="grid gap-5 md:grid-cols-2">
                        <Field label={t('workWeeks.effectiveFrom')} error={errors.effective_from} help={t('workWeeks.effectiveFromHelp')}>
                            <LocalizedDatePicker className={cx(inputClassName, 'w-full')} value={form.data.effective_from} onChange={(iso) => form.setData('effective_from', iso)} required />
                        </Field>
                        <Field label={t('workWeeks.note')} error={errors.note}>
                            <textarea className={cx(textareaClassName, 'min-h-20 w-full resize-y')} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} placeholder={t('workWeeks.notePlaceholder')} maxLength={500} />
                        </Field>
                    </div>
                </section>

                <div className="flex justify-end gap-3 border-t border-(--app-border) px-6 py-4">
                    <Link href={route('work-weeks.index')} className={buttonClassName({ variant: 'secondary' })}>{t('common.cancel')}</Link>
                    <button type="submit" disabled={form.processing || !subjectId || !chosen} className={buttonClassName({ variant: 'primary' })}>{t('workWeeks.assign')}</button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}

async function lookup(organizationId: string, search: string): Promise<{ units: Unit[]; employees: Employee[] }> {
    const response = await fetch(route('work-weeks.assignments.lookup', { organization_id: organizationId, search }), {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Activity': 'passive' },
        credentials: 'same-origin',
    });

    return response.ok ? response.json() : { units: [], employees: [] };
}

function Field({ children, error, help, label }: { children: ReactNode; error?: string; help?: string; label: string }) {
    return (
        <div className="space-y-1.5">
            <FormLabel>{label}</FormLabel>
            {children}
            {help && <p className="text-xs text-(--app-muted-foreground)">{help}</p>}
            {error && <p className="text-xs text-red-600 dark:text-red-400">{error}</p>}
        </div>
    );
}
