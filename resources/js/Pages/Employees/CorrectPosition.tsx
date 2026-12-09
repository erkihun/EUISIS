import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { buttonClassName, cx, inputClassName } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { localizedName } from '@/utils/localizedName';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Named = { id: string; name_en: string | null; name_am: string | null };

type VacantPosition = {
    id: string;
    job_position_code: string | null;
    title_en: string | null;
    title_am: string | null;
    grade_level: string | null;
    unit: Named | null;
    is_locked: boolean;
};

type Props = {
    employee: { id: string; employee_number: string; name_en: string | null; name_am: string | null };
    current: {
        organization: Named | null;
        unit: Named | null;
        position: { id: string; job_position_code: string | null; title_en: string | null; title_am: string | null; grade_level: string | null } | null;
        effective_from: string | null;
    };
    positions: VacantPosition[];
};

/** Correct a placement that was recorded on the wrong position (ADR 0072). */
export default function EmployeesCorrectPosition({ employee, current, positions }: Props) {
    const { t, locale } = useLocale();
    const form = useForm({ position_id: '', reason: '' });

    const labelClass = 'block text-sm font-medium text-(--app-foreground)';
    const inputClass = cx(inputClassName, 'mt-1 block w-full');
    const errorClass = 'mt-1 block text-sm text-red-600';
    const mutedClass = 'text-(--app-muted-foreground)';
    const hasLocked = positions.some((position) => position.is_locked);
    const backHref = route('employees.show', employee.id);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('employees.correct-position.store', employee.id));
    }

    return (
        <AuthenticatedLayout contentWidth="form" header={<PageHeader backHref={backHref} title={t('floatingEmployees.correction.title')} description={t('floatingEmployees.correction.description')} />}>
            <Head title={t('floatingEmployees.correction.title')} />

            <form onSubmit={submit} className="space-y-6 rounded-panel border border-(--app-border) bg-(--app-surface) p-6">
                <dl className="grid gap-x-6 gap-y-3 text-sm md:grid-cols-2">
                    <div>
                        <dt className={mutedClass}>{t('floatingEmployees.correction.employee')}</dt>
                        <dd className="font-medium text-(--app-foreground)">
                            {localizedName(employee.name_en ?? '', employee.name_am, locale)}
                            <span className={cx('ml-2 font-mono text-xs', mutedClass)}>{employee.employee_number}</span>
                        </dd>
                    </div>
                    <div>
                        <dt className={mutedClass}>{t('floatingEmployees.columns.organization')}</dt>
                        <dd>{current.organization ? localizedName(current.organization.name_en ?? '', current.organization.name_am, locale) : '—'}</dd>
                    </div>
                    <div>
                        <dt className={mutedClass}>{t('floatingEmployees.correction.currentPosition')}</dt>
                        <dd>
                            {current.position
                                ? [current.position.job_position_code, localizedName(current.position.title_en ?? '', current.position.title_am, locale), current.position.grade_level].filter(Boolean).join(' · ')
                                : '—'}
                        </dd>
                    </div>
                    <div>
                        <dt className={mutedClass}>{t('floatingEmployees.correction.currentUnit')}</dt>
                        <dd>{current.unit ? localizedName(current.unit.name_en ?? '', current.unit.name_am, locale) : '—'}</dd>
                    </div>
                    <div>
                        <dt className={mutedClass}>{t('floatingEmployees.correction.since')}</dt>
                        <dd>{current.effective_from ? <LocalizedDateDisplay value={current.effective_from} /> : '—'}</dd>
                    </div>
                </dl>

                {positions.length === 0 ? (
                    <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-300">
                        {t('floatingEmployees.correction.noPositions')}
                    </div>
                ) : (
                    <label className={labelClass}>
                        {t('floatingEmployees.correction.position')}
                        <select className={inputClass} required value={form.data.position_id} onChange={(event) => form.setData('position_id', event.target.value)}>
                            <option value="">{t('floatingEmployees.correction.selectPosition')}</option>
                            {positions.map((position) => (
                                <option key={position.id} value={position.id} disabled={position.is_locked}>
                                    {[
                                        position.job_position_code,
                                        localizedName(position.title_en ?? '', position.title_am, locale),
                                        position.grade_level,
                                        position.unit ? localizedName(position.unit.name_en ?? '', position.unit.name_am, locale) : null,
                                    ].filter(Boolean).join(' · ')}
                                    {position.is_locked ? ` (${t('floatingEmployees.correction.locked')})` : ''}
                                </option>
                            ))}
                        </select>
                        {hasLocked && <span className={cx('mt-1 block text-xs', mutedClass)}>{t('floatingEmployees.correction.lockedHint')}</span>}
                        {form.errors.position_id && <span className={errorClass}>{form.errors.position_id}</span>}
                    </label>
                )}

                <label className={labelClass}>
                    {t('floatingEmployees.correction.reason')}
                    <textarea className={inputClass} rows={3} required minLength={5} maxLength={1000} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} />
                    <span className={cx('mt-1 block text-xs font-normal', mutedClass)}>{t('floatingEmployees.correction.reasonHint')}</span>
                    {form.errors.reason && <span className={errorClass}>{form.errors.reason}</span>}
                </label>

                <div className="rounded-lg border border-(--app-border) bg-(--app-surface-muted) px-4 py-3 text-sm text-(--app-foreground)">
                    <p className="font-medium">{t('floatingEmployees.correction.ruleTitle')}</p>
                    <ul className="mt-1 list-disc space-y-1 pl-5">
                        <li>{t('floatingEmployees.correction.ruleInPlace')}</li>
                        <li>{t('floatingEmployees.correction.ruleVacant')}</li>
                        <li>{t('floatingEmployees.correction.rulePay')}</li>
                    </ul>
                </div>

                <div className="flex justify-end gap-3">
                    <Link href={backHref} className={buttonClassName({ variant: 'outline' })}>{t('common.cancel')}</Link>
                    <button type="submit" disabled={form.processing || form.data.position_id === '' || form.data.reason.trim().length < 5} className={buttonClassName({ variant: 'primary' })}>
                        {t('floatingEmployees.correction.submit')}
                    </button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
