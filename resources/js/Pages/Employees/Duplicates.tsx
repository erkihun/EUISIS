import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { ArrowLeftIcon } from '@/Components/Icons';
import { useLocale } from '@/hooks/useLocale';
import { useDisplayFormat } from '@/hooks/useDisplayFormat';
import {
    ListPagination,
    badgeClassName,
    buttonClassName,
    cx,
    tableBodyClassName,
    tableCellClassName,
    tableClassName,
    tableContainerClassName,
    tableHeadClassName,
    tableHeaderCellClassName,
    type LaravelPageMeta,
} from '@/Components/ui';

type MatchField = 'employee_number' | 'phone' | 'full_name/date_of_birth';

const FIELDS: MatchField[] = ['employee_number', 'phone', 'full_name/date_of_birth'];

type Person = {
    id: string | null;
    employee_number: string;
    full_name: string;
    name_en?: string | null;
    in_scope: boolean;
    phone: string | null;
    date_of_birth: string | null;
    organization: { name_en: string | null; name_am: string | null } | null;
};

type Flag = {
    id: string;
    risk_score: number;
    status: string;
    matched_fields: string[];
    flagged_at: string | null;
    employee: Person | null;
    matched_employee: Person | null;
};

type Props = {
    duplicateFlags: Flag[];
    duplicatePagination: LaravelPageMeta;
    duplicateSummary: {
        total: number;
        by_field: Record<MatchField, number>;
        top_matches: Array<{ count: number; employee: Person | null }>;
    };
    duplicateFilters: { field: MatchField | null };
};

type Row = { key: string; label: string; mine: string | null; theirs: string | null; isDate?: boolean };

/** The compared values behind one matched field; the name/birth-date rule compares two values. */
function rowsFor(field: string, flag: Flag, t: (key: string) => string): Row[] {
    const mine = flag.employee;
    const theirs = flag.matched_employee;

    if (field === 'employee_number') {
        return [{ key: field, label: t('employees.employeeNumber'), mine: mine?.employee_number ?? null, theirs: theirs?.employee_number ?? null }];
    }

    if (field === 'phone') {
        return [{ key: field, label: t('employees.phone'), mine: mine?.phone ?? null, theirs: theirs?.phone ?? null }];
    }

    if (field === 'full_name/date_of_birth') {
        return [
            { key: 'full_name', label: t('employees.fullName'), mine: mine?.full_name ?? null, theirs: theirs?.full_name ?? null },
            { key: 'date_of_birth', label: t('employees.dateOfBirth'), mine: mine?.date_of_birth ?? null, theirs: theirs?.date_of_birth ?? null, isDate: true },
        ];
    }

    return [{ key: field, label: field, mine: null, theirs: null }];
}

export default function Duplicates({ duplicateFlags, duplicatePagination, duplicateSummary, duplicateFilters }: Props) {
    const { t } = useLocale();
    const { organizationName, number } = useDisplayFormat();
    const [loading, setLoading] = useState(false);
    const activeField = duplicateFilters.field;

    const fieldLabel = (field: string): string => {
        const key = `employees.duplicates.field.${field.replace('/', '_')}`;
        const label = t(key);
        return label === key ? field : label;
    };

    const visit = (params: Record<string, string | number | undefined>) => {
        router.get(route('employees.duplicates'), params, {
            preserveScroll: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    };

    const personName = (person: Person | null): string => person?.full_name || person?.name_en || '—';
    const personOrganization = (person: Person | null): string | null =>
        person?.organization ? organizationName(person.organization.name_en, person.organization.name_am) : null;

    const repeated = duplicateSummary.top_matches.filter((item) => item.count > 1);

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title={t('employees.duplicates.title')}
                    description={t('employees.duplicates.description')}
                    actions={
                        <Link href={route('employees.index')} className={buttonClassName({ variant: 'outline' })}>
                            <ArrowLeftIcon className="h-4 w-4" />
                            {t('employees.duplicates.backToEmployees')}
                        </Link>
                    }
                />
            }
        >
            <Head title={t('employees.duplicates.title')} />

            <div className="min-w-0 space-y-4">
                {/* What was matched, counted per rule; each count filters the list. */}
                <section aria-label={t('employees.duplicates.byFieldLabel')} className="rounded-panel border border-(--app-border) bg-(--app-surface) p-4">
                    <p className="m-0 text-sm text-(--app-muted-foreground)">
                        {t('employees.duplicates.totalFlags').replace(':count', number(duplicateSummary.total))}
                    </p>
                    <div className="mt-3 flex flex-wrap gap-2">
                        <button
                            type="button"
                            disabled={loading}
                            onClick={() => visit({})}
                            aria-pressed={activeField === null}
                            className={buttonClassName({ variant: activeField === null ? 'primary' : 'outline', size: 'sm' })}
                        >
                            {t('employees.duplicates.allFields')} · {number(duplicateSummary.total)}
                        </button>
                        {FIELDS.filter((field) => (duplicateSummary.by_field[field] ?? 0) > 0 || activeField === field).map((field) => (
                            <button
                                key={field}
                                type="button"
                                disabled={loading}
                                onClick={() => visit({ field })}
                                aria-pressed={activeField === field}
                                className={buttonClassName({ variant: activeField === field ? 'primary' : 'outline', size: 'sm' })}
                            >
                                {fieldLabel(field)} · {number(duplicateSummary.by_field[field] ?? 0)}
                            </button>
                        ))}
                    </div>
                </section>

                {/* Many flags pointing at one record usually means one shared value (a placeholder phone, a reused number). */}
                {repeated.length > 0 && (
                    <section className="rounded-panel border border-amber-200 bg-amber-50 p-4 dark:border-amber-500/30 dark:bg-amber-500/5">
                        <h2 className="m-0 text-sm font-semibold text-amber-800 dark:text-amber-300">{t('employees.duplicates.repeatedTitle')}</h2>
                        <p className="m-0 mt-1 text-xs text-amber-800/80 dark:text-amber-300/80">{t('employees.duplicates.repeatedHint')}</p>
                        <ul className="m-0 mt-3 list-none space-y-2 p-0">
                            {repeated.map((item, index) => (
                                <li key={item.employee?.employee_number ?? index} className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                    <span className="min-w-0 text-(--app-foreground)">
                                        {item.employee?.id ? (
                                            <Link href={route('employees.show', item.employee.id)} className="font-medium underline-offset-2 hover:underline">
                                                {personName(item.employee)}
                                            </Link>
                                        ) : (
                                            <span className="font-medium">{personName(item.employee)}</span>
                                        )}
                                        <span className="ml-2 font-mono text-xs text-(--app-muted-foreground)">#{item.employee?.employee_number}</span>
                                        {item.employee?.phone && <span className="ml-2 text-xs text-(--app-muted-foreground)">{t('employees.phone')}: {item.employee.phone}</span>}
                                    </span>
                                    <span className={badgeClassName('warning')}>
                                        {t('employees.duplicates.repeatedCount').replace(':count', number(item.count))}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {duplicateFlags.length === 0 ? (
                    <EmptyState title={t('employees.duplicates.emptyTitle')} description={t('employees.duplicates.emptyDescription')} />
                ) : (
                    <ul className={cx('m-0 list-none space-y-3 p-0', loading && 'opacity-60')}>
                        {duplicateFlags.map((flag) => {
                            const rows = flag.matched_fields.flatMap((field) => rowsFor(field, flag, t));
                            const theirsHidden = flag.matched_employee !== null && !flag.matched_employee.in_scope;

                            return (
                                <li key={flag.id} className="rounded-panel border border-(--app-border) bg-(--app-surface) p-4">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="grid min-w-0 flex-1 gap-3 sm:grid-cols-2">
                                            {[
                                                { heading: t('employees.duplicates.thisEmployee'), person: flag.employee },
                                                { heading: t('employees.duplicates.matchedWith'), person: flag.matched_employee },
                                            ].map(({ heading, person }) => (
                                                <div key={heading} className="min-w-0">
                                                    <p className="m-0 text-xs font-medium uppercase tracking-wide text-(--app-muted-foreground)">{heading}</p>
                                                    <p className="m-0 mt-0.5 text-sm font-semibold text-(--app-foreground) wrap-break-word">
                                                        {person?.id ? (
                                                            <Link href={route('employees.show', person.id)} className="underline-offset-2 hover:underline">
                                                                {personName(person)}
                                                            </Link>
                                                        ) : (
                                                            personName(person)
                                                        )}
                                                    </p>
                                                    <p className="m-0 text-xs text-(--app-muted-foreground) wrap-break-word">
                                                        <span className="font-mono">#{person?.employee_number ?? '—'}</span>
                                                        {personOrganization(person) && <> · {personOrganization(person)}</>}
                                                    </p>
                                                </div>
                                            ))}
                                        </div>
                                        <div className="flex shrink-0 flex-col items-end gap-1 text-xs text-(--app-muted-foreground)">
                                            <span className={badgeClassName('warning')}>
                                                {t('employees.riskScore')} {number(flag.risk_score)}
                                            </span>
                                            {flag.flagged_at && (
                                                <span>
                                                    {t('employees.duplicates.flaggedOn')} <LocalizedDateDisplay value={flag.flagged_at} />
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    <div className={cx(tableContainerClassName, 'mt-3 overflow-x-auto')}>
                                        <table className={cx(tableClassName, 'min-w-[32rem]')}>
                                            <caption className="sr-only">{t('employees.duplicates.whatMatched')}</caption>
                                            <thead className={tableHeadClassName}>
                                                <tr>
                                                    <th scope="col" className={tableHeaderCellClassName}>{t('employees.duplicates.whatMatched')}</th>
                                                    <th scope="col" className={tableHeaderCellClassName}>{t('employees.duplicates.thisEmployee')}</th>
                                                    <th scope="col" className={tableHeaderCellClassName}>{t('employees.duplicates.matchedWith')}</th>
                                                    <th scope="col" className={tableHeaderCellClassName}>{t('employees.duplicates.today')}</th>
                                                </tr>
                                            </thead>
                                            <tbody className={tableBodyClassName}>
                                                {rows.length === 0 ? (
                                                    <tr>
                                                        <td colSpan={4} className={cx(tableCellClassName, 'text-(--app-muted-foreground)')}>{t('employees.duplicates.noFieldRecorded')}</td>
                                                    </tr>
                                                ) : rows.map((row) => {
                                                    const comparable = !theirsHidden && row.mine !== null && row.theirs !== null;
                                                    const same = comparable && row.mine === row.theirs;

                                                    return (
                                                        <tr key={row.key} className="align-top">
                                                            <th scope="row" className={cx(tableCellClassName, 'text-left font-medium')}>{row.label}</th>
                                                            <td className={cx(tableCellClassName, 'font-mono wrap-break-word')}>
                                                                {row.mine === null ? '—' : row.isDate ? <LocalizedDateDisplay value={row.mine} /> : row.mine}
                                                            </td>
                                                            <td className={cx(tableCellClassName, 'font-mono wrap-break-word')}>
                                                                {theirsHidden || row.theirs === null ? '—' : row.isDate ? <LocalizedDateDisplay value={row.theirs} /> : row.theirs}
                                                            </td>
                                                            <td className={tableCellClassName}>
                                                                {comparable ? (
                                                                    <span className={badgeClassName(same ? 'danger' : 'success')}>
                                                                        {same ? t('employees.duplicates.stillSame') : t('employees.duplicates.nowDifferent')}
                                                                    </span>
                                                                ) : (
                                                                    <span className="text-xs text-(--app-muted-foreground)">{t('employees.duplicates.cannotCompare')}</span>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>

                                    {theirsHidden && (
                                        <p className="m-0 mt-2 text-xs text-(--app-muted-foreground)">{t('employees.duplicates.otherOrganization')}</p>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}

                <ListPagination
                    meta={duplicatePagination}
                    label={t('employees.duplicates.pagination')}
                    disabled={loading}
                    onPageChange={(page) => visit({ field: activeField ?? undefined, page })}
                />
            </div>
        </AuthenticatedLayout>
    );
}
