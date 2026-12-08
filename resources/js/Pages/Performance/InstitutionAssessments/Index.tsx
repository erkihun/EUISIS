import PageHeader from '@/Components/PageHeader';
import { Notice, StateBadge, score } from '@/Components/performance/directive';
import { ContextFilter, type Cycle, type Filters, type Named } from '@/Components/performance/strategy';
import { fill, linkBtn, nameOf, smallBtn, smallPrimaryBtn, tableCls, tbodyCls, tdCls, thCls, theadCls } from '@/Components/performance/ui';
import { TableTools } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link, router, usePage } from '@inertiajs/react';

export type Formula = { sector: number; institutional: number; field: number; penalty_per_day: number; max_days: number; missing: number; complaint_days: number; top_ranks: number };
type Row = {
    organization: Named; id: string | null; status: string | null; final_score: string | null;
    level_en: string | null; level_am: string | null; late_deduction: string | null; rank: number | null; recognized: boolean; can_start: boolean;
};
type Props = {
    rows: Row[]; period: string; periods: string[]; formula: Formula;
    filters: Filters; cycles: Cycle[]; organizations: Named[]; can: { assess: boolean };
};

/** Institutions with their score, level and place for the half year or the year. */
export default function InstitutionAssessmentsIndex({ rows, period, periods, formula, filters, cycles, organizations }: Props) {
    const { t, locale } = useLocale();
    const a = (key: string) => t(`performance.directive.assessments.${key}`);
    const ready = filters.cycle_id !== '';
    const errors = usePage().props.errors as Record<string, string | undefined>;

    const choose = (next: string) => router.get(route('performance.institution-assessments.index'), { ...filters, period: next }, { preserveState: true, replace: true });
    const start = (organizationId: string) => router.post(route('performance.institution-assessments.store'), { cycle_id: filters.cycle_id, organization_id: organizationId, period });

    return (
        <AuthenticatedLayout header={<PageHeader title={a('title')} description={a('subtitle')} />}>
            <Head title={a('title')} />
            <div className="min-w-0 space-y-4">
                <ContextFilter routeName="performance.institution-assessments.index" filters={filters} cycles={cycles} organizations={organizations} />

                <div className="flex flex-wrap items-center gap-2" role="group" aria-label={a('period')}>
                    <span className="text-sm text-(--app-muted-foreground)">{a('period')}:</span>
                    {periods.map((p) => (
                        <button key={p} type="button" className={p === period ? smallPrimaryBtn : smallBtn} aria-pressed={p === period} onClick={() => choose(p)}>{a(`periods.${p}`)}</button>
                    ))}
                </div>

                <Notice>{fill(a('formulaText'), { sector: formula.sector, institutional: formula.institutional, field: formula.field, report: 100 - formula.field })}</Notice>

                {!ready && <Notice>{a('selectCycle')}</Notice>}
                {errors.assessment && <Notice tone="warn">{errors.assessment}</Notice>}

                {ready && (
                    <div className="overflow-hidden overflow-x-auto rounded-panel border border-(--app-border) bg-(--app-surface)">
                        <TableTools id="performance-institution-assessments"><table className={`${tableCls} min-w-[860px]`}>
                            <thead className={theadCls}>
                                <tr>
                                    <th className={`${thCls} w-20`}>{a('rank')}</th>
                                    <th className={thCls}>{a('institution')}</th>
                                    <th className={`${thCls} w-28`}>{a('score')}</th>
                                    <th className={`${thCls} w-44`}>{a('level')}</th>
                                    <th className={`${thCls} w-32`}>{a('lost')}</th>
                                    <th className={`${thCls} w-36`}>{a('status')}</th>
                                    <th className={`${thCls} w-36`}>{a('actions')}</th>
                                </tr>
                            </thead>
                            <tbody className={tbodyCls}>
                                {rows.length === 0 && <tr><td colSpan={7} className={`${tdCls} text-center text-(--app-muted-foreground)`}>{a('none')}</td></tr>}
                                {rows.map((row) => (
                                    <tr key={row.organization.id}>
                                        <td className={`${tdCls} tabular-nums`}>
                                            {row.rank ?? '—'}
                                            {row.recognized && <span className="ml-1 text-amber-600 dark:text-amber-400" title={a('recognized')} aria-label={a('recognized')}>★</span>}
                                        </td>
                                        <td className={`${tdCls} font-medium`}>{nameOf(row.organization, locale)}</td>
                                        <td className={`${tdCls} font-semibold tabular-nums`}>{score(row.final_score)}</td>
                                        <td className={tdCls}>{(locale === 'am' ? row.level_am : row.level_en) ?? '—'}</td>
                                        <td className={`${tdCls} tabular-nums`}>{row.late_deduction !== null && Number(row.late_deduction) > 0 ? Number(row.late_deduction).toFixed(2) : '—'}</td>
                                        <td className={tdCls}>{row.status ? <StateBadge state={row.status} label={a(`statuses.${row.status}`)} /> : <span className="text-xs text-(--app-muted-foreground)">{a(row.can_start ? 'notStarted' : 'notReleased')}</span>}</td>
                                        <td className={tdCls}>
                                            {row.id && row.status !== 'CANCELLED' && <Link href={route('performance.institution-assessments.show', row.id)} className={linkBtn}>{a('open')}</Link>}
                                            {row.can_start && <button type="button" className={smallPrimaryBtn} onClick={() => start(row.organization.id)}>{a('start')}</button>}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table></TableTools>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
