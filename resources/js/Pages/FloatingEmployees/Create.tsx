import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import PageHeader from '@/Components/PageHeader';
import { buttonClassName, cx, inputClassName, tableBodyClassName, tableClassName, tableHeadClassName, tableRowClassName } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { localizedName } from '@/utils/localizedName';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

type Named = { id: string; name_en: string | null; name_am: string | null; code?: string | null };

type EmployeeOption = {
    id: string;
    employee_number: string | null;
    name_en: string | null;
    name_am: string | null;
    position: { title_en: string | null; title_am: string | null; grade_level: string | null; job_position_code: string | null } | null;
    unit: Named | null;
    assigned_from: string | null;
};

type Props = {
    organizations: Named[];
    units: Named[];
    employees: EmployeeOption[];
    filters: { organization_id: string | null; unit_id: string | null; search: string };
    reasons: string[];
    today: string;
};

/** Make employees floating (ADR 0071): choose the people a structure change left without a position, then record the decision. */
export default function FloatingEmployeesCreate({ organizations, units, employees, filters, reasons, today }: Props) {
    const { t, locale } = useLocale();
    const [organizationId, setOrganizationId] = useState(filters.organization_id ?? '');
    const [unitId, setUnitId] = useState(filters.unit_id ?? '');
    const [search, setSearch] = useState(filters.search ?? '');

    const form = useForm<{
        employee_ids: string[];
        started_on: string;
        reason: string;
        decision_reference: string;
        decision_date: string;
        host_organization_unit_id: string;
        notes: string;
    }>({
        employee_ids: [],
        started_on: today,
        reason: reasons[0] ?? 'restructuring',
        decision_reference: '',
        decision_date: '',
        host_organization_unit_id: '',
        notes: '',
    });

    const labelClass = 'block text-sm font-medium text-(--app-foreground)';
    const inputClass = cx(inputClassName, 'mt-1 block w-full');
    const panelClass = 'space-y-5 rounded-panel border border-(--app-border) bg-(--app-surface) p-6';
    const errorClass = 'mt-1 block text-sm text-red-600';
    const cell = 'px-4 py-2.5';
    const errors = form.errors as Record<string, string | undefined>;
    const employeeError = errors.employee_ids ?? Object.entries(errors).find(([key]) => key.startsWith('employee_ids.'))?.[1];

    function reload(next: { organization_id?: string; unit_id?: string; search?: string }) {
        const params: Record<string, string> = {};
        const organization = next.organization_id ?? organizationId;
        const unit = next.unit_id ?? unitId;
        const term = next.search ?? search;
        if (organization) params.organization_id = organization;
        if (unit) params.unit_id = unit;
        if (term) params.search = term;
        form.setData('employee_ids', []);
        router.get(route('floating-employees.create'), params, { preserveState: true, preserveScroll: true, only: ['units', 'employees', 'filters'] });
    }

    function toggle(id: string) {
        form.setData('employee_ids', form.data.employee_ids.includes(id) ? form.data.employee_ids.filter((value) => value !== id) : [...form.data.employee_ids, id]);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('floating-employees.store'));
    }

    const allSelected = employees.length > 0 && form.data.employee_ids.length === employees.length;

    return (
        <AuthenticatedLayout header={<PageHeader backHref={route('floating-employees.index')} title={t('floatingEmployees.create.title')} description={t('floatingEmployees.create.description')} />}>
            <Head title={t('floatingEmployees.create.title')} />

            <form onSubmit={submit} className="space-y-6">
                <section className={panelClass} aria-label={t('floatingEmployees.create.chooseTitle')}>
                    <h2 className="text-base font-semibold text-(--app-foreground)">{t('floatingEmployees.create.chooseTitle')}</h2>
                    <div className="grid gap-5 md:grid-cols-3">
                        <label className={labelClass}>
                            {t('floatingEmployees.create.organization')}
                            <select
                                className={inputClass}
                                value={organizationId}
                                onChange={(event) => {
                                    setOrganizationId(event.target.value);
                                    setUnitId('');
                                    reload({ organization_id: event.target.value, unit_id: '' });
                                }}
                            >
                                <option value="">{t('floatingEmployees.create.selectOrganization')}</option>
                                {organizations.map((organization) => (
                                    <option key={organization.id} value={organization.id}>{localizedName(organization.name_en ?? '', organization.name_am, locale)}</option>
                                ))}
                            </select>
                        </label>
                        <label className={labelClass}>
                            {t('floatingEmployees.create.unit')}
                            <select
                                className={inputClass}
                                value={unitId}
                                disabled={organizationId === ''}
                                onChange={(event) => {
                                    setUnitId(event.target.value);
                                    reload({ unit_id: event.target.value });
                                }}
                            >
                                <option value="">{t('floatingEmployees.create.allUnits')}</option>
                                {units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>{localizedName(unit.name_en ?? '', unit.name_am, locale)}</option>
                                ))}
                            </select>
                        </label>
                        <div>
                            <label className={labelClass} htmlFor="floating-search">{t('floatingEmployees.create.search')}</label>
                            <div className="mt-1 flex gap-2">
                                <input
                                    id="floating-search"
                                    type="search"
                                    className={cx(inputClassName, 'block w-full')}
                                    value={search}
                                    disabled={organizationId === ''}
                                    placeholder={t('floatingEmployees.searchPlaceholder')}
                                    onChange={(event) => setSearch(event.target.value)}
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter') {
                                            event.preventDefault();
                                            reload({});
                                        }
                                    }}
                                />
                                <button type="button" className={buttonClassName({ variant: 'outline' })} disabled={organizationId === ''} onClick={() => reload({})}>
                                    {t('floatingEmployees.create.find')}
                                </button>
                            </div>
                        </div>
                    </div>

                    {employees.length === 0 ? (
                        <p className="rounded-lg border border-dashed border-(--app-border) px-4 py-6 text-center text-sm text-(--app-muted-foreground)">
                            {organizationId !== '' && (unitId !== '' || filters.search !== '') ? t('floatingEmployees.create.noEmployees') : t('floatingEmployees.create.chooseHint')}
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border border-(--app-border)">
                            <table className={cx(tableClassName, 'min-w-full text-left')}>
                                <thead className={tableHeadClassName}>
                                    <tr>
                                        <th scope="col" className={cx(cell, 'w-10')}>
                                            <input
                                                type="checkbox"
                                                aria-label={t('floatingEmployees.create.selectAll')}
                                                checked={allSelected}
                                                onChange={() => form.setData('employee_ids', allSelected ? [] : employees.map((employee) => employee.id))}
                                            />
                                        </th>
                                        <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.employee')}</th>
                                        <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.create.position')}</th>
                                        <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.columns.grade')}</th>
                                        <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.create.unit')}</th>
                                        <th scope="col" className={cx(cell, 'font-medium')}>{t('floatingEmployees.create.assignedFrom')}</th>
                                    </tr>
                                </thead>
                                <tbody className={tableBodyClassName}>
                                    {employees.map((employee) => (
                                        <tr key={employee.id} className={tableRowClassName}>
                                            <td className={cell}>
                                                <input
                                                    type="checkbox"
                                                    aria-label={localizedName(employee.name_en ?? '', employee.name_am, locale)}
                                                    checked={form.data.employee_ids.includes(employee.id)}
                                                    onChange={() => toggle(employee.id)}
                                                />
                                            </td>
                                            <td className={cell}>
                                                <span className="font-medium">{localizedName(employee.name_en ?? '', employee.name_am, locale)}</span>
                                                <p className="mt-0.5 font-mono text-xs text-(--app-muted-foreground)">{employee.employee_number}</p>
                                            </td>
                                            <td className={cell}>{employee.position ? localizedName(employee.position.title_en ?? '', employee.position.title_am, locale) : '—'}</td>
                                            <td className={cx(cell, 'whitespace-nowrap')}>{employee.position?.grade_level ?? '—'}</td>
                                            <td className={cell}>{employee.unit ? localizedName(employee.unit.name_en ?? '', employee.unit.name_am, locale) : '—'}</td>
                                            <td className={cx(cell, 'whitespace-nowrap')}>{employee.assigned_from ? <LocalizedDateDisplay value={employee.assigned_from} /> : '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    {employees.length > 0 && (
                        <p className="text-sm text-(--app-muted-foreground)">{form.data.employee_ids.length.toLocaleString()} {t('floatingEmployees.create.selected')}</p>
                    )}
                    {employeeError && <span className={errorClass}>{employeeError}</span>}
                </section>

                <section className={panelClass} aria-label={t('floatingEmployees.create.decisionTitle')}>
                    <h2 className="text-base font-semibold text-(--app-foreground)">{t('floatingEmployees.create.decisionTitle')}</h2>
                    <div className="grid gap-5 md:grid-cols-3">
                        <div>
                            <label className={labelClass} htmlFor="floating-started-on">{t('floatingEmployees.create.startedOn')}</label>
                            <div className="mt-1">
                                <LocalizedDatePicker id="floating-started-on" value={form.data.started_on} max={today} required onChange={(value) => form.setData('started_on', value)} />
                            </div>
                            <p className="mt-1 text-xs text-(--app-muted-foreground)">{t('floatingEmployees.create.startedOnHint')}</p>
                            {errors.started_on && <span className={errorClass}>{errors.started_on}</span>}
                            {errors.effective_date && <span className={errorClass}>{errors.effective_date}</span>}
                        </div>
                        <label className={labelClass}>
                            {t('floatingEmployees.create.reason')}
                            <select className={inputClass} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)}>
                                {reasons.map((reason) => <option key={reason} value={reason}>{t(`floatingEmployees.reasons.${reason}`)}</option>)}
                            </select>
                            {errors.reason && <span className={errorClass}>{errors.reason}</span>}
                        </label>
                        <label className={labelClass}>
                            {t('floatingEmployees.create.hostUnit')}
                            <select className={inputClass} value={form.data.host_organization_unit_id} onChange={(event) => form.setData('host_organization_unit_id', event.target.value)}>
                                <option value="">{t('floatingEmployees.create.hostUnitSame')}</option>
                                {units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>{localizedName(unit.name_en ?? '', unit.name_am, locale)}</option>
                                ))}
                            </select>
                            {errors.host_organization_unit_id && <span className={errorClass}>{errors.host_organization_unit_id}</span>}
                        </label>
                        <label className={labelClass}>
                            {t('floatingEmployees.create.decisionReference')}
                            <input className={inputClass} maxLength={120} required value={form.data.decision_reference} onChange={(event) => form.setData('decision_reference', event.target.value)} />
                            {errors.decision_reference && <span className={errorClass}>{errors.decision_reference}</span>}
                        </label>
                        <div>
                            <label className={labelClass} htmlFor="floating-decision-date">{t('floatingEmployees.create.decisionDate')}</label>
                            <div className="mt-1">
                                <LocalizedDatePicker id="floating-decision-date" value={form.data.decision_date} max={today} onChange={(value) => form.setData('decision_date', value)} />
                            </div>
                            {errors.decision_date && <span className={errorClass}>{errors.decision_date}</span>}
                        </div>
                    </div>
                    <label className={labelClass}>
                        {t('floatingEmployees.create.notes')}
                        <textarea className={inputClass} rows={3} maxLength={2000} value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                        {errors.notes && <span className={errorClass}>{errors.notes}</span>}
                    </label>

                    <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-300">
                        <p className="font-medium">{t('floatingEmployees.create.rulesTitle')}</p>
                        <ul className="mt-1 list-disc space-y-1 pl-5">
                            <li>{t('floatingEmployees.create.ruleSalary')}</li>
                            <li>{t('floatingEmployees.create.rulePosition')}</li>
                            <li>{t('floatingEmployees.create.ruleNoLimit')}</li>
                        </ul>
                    </div>

                    <div className="flex justify-end gap-3">
                        <Link href={route('floating-employees.index')} className={buttonClassName({ variant: 'outline' })}>{t('common.cancel')}</Link>
                        <button type="submit" disabled={form.processing || form.data.employee_ids.length === 0} className={buttonClassName({ variant: 'primary' })}>
                            {t('floatingEmployees.create.submit')}
                        </button>
                    </div>
                </section>
            </form>
        </AuthenticatedLayout>
    );
}
