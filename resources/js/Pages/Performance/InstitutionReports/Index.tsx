import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { Notice, StateBadge, reportName, type ReportType } from '@/Components/performance/directive';
import { Card, ContextFilter, type Cycle, type Filters, type Named } from '@/Components/performance/strategy';
import { fill, linkBtn, smallPrimaryBtn, tableCls, tbodyCls, tdCls, thCls, theadCls } from '@/Components/performance/ui';
import { TableTools } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link } from '@inertiajs/react';

type Row = {
    report_type: ReportType; period_no: number; window_start: string; due_date: string;
    state: 'SUBMITTED' | 'NOT_OPEN' | 'OPEN' | 'LATE' | 'MISSED';
    id: string | null; submitted_at: string | null; days_late: number; deduction_points: string; can_submit: boolean;
};
type Props = {
    rows: Row[]; rules: { penalty_per_day: number; max_days: number; missing: number };
    filters: Filters; cycles: Cycle[]; organizations: Named[]; can: { submit: boolean };
};

/** The year's reports of one institution: what is due when, what was handed in, and the points lost. */
export default function InstitutionReportsIndex({ rows, rules, filters, cycles, organizations, can }: Props) {
    const { t } = useLocale();
    const r = (key: string) => t(`performance.directive.reports.${key}`);
    const ready = filters.cycle_id !== '' && filters.organization_id !== '';
    const lost = rows.filter((row) => row.state === 'SUBMITTED' || row.state === 'MISSED').reduce((sum, row) => sum + Number(row.deduction_points), 0);
    const count = (state: Row['state']) => rows.filter((row) => row.state === state).length;

    return (
        <AuthenticatedLayout header={<PageHeader title={r('title')} description={r('subtitle')} />}>
            <Head title={r('title')} />
            <div className="min-w-0 space-y-4">
                <ContextFilter routeName="performance.institution-reports.index" filters={filters} cycles={cycles} organizations={organizations} />

                {!ready && <Notice>{r('selectFirst')}</Notice>}

                {ready && (
                    <>
                        <Notice>{fill(r('help'), { perDay: rules.penalty_per_day, maxDays: rules.max_days, missing: rules.missing })}</Notice>

                        <div className="grid gap-3 sm:grid-cols-4">
                            <Card label={r('states.SUBMITTED')}>{count('SUBMITTED')}</Card>
                            <Card label={r('dueNow')}>{count('OPEN') + count('LATE')}</Card>
                            <Card label={r('states.MISSED')}>{count('MISSED')}</Card>
                            <Card label={r('totalLost')}>{lost.toFixed(2)}</Card>
                        </div>

                        <div className="overflow-hidden overflow-x-auto rounded-panel border border-(--app-border) bg-(--app-surface)">
                            <TableTools id="performance-institution-reports"><table className={`${tableCls} min-w-[860px]`}>
                                <thead className={theadCls}>
                                    <tr>
                                        <th className={thCls}>{r('report')}</th>
                                        <th className={`${thCls} w-36`}>{r('from')}</th>
                                        <th className={`${thCls} w-36`}>{r('due')}</th>
                                        <th className={`${thCls} w-36`}>{r('state')}</th>
                                        <th className={`${thCls} w-36`}>{r('handedIn')}</th>
                                        <th className={`${thCls} w-28`}>{r('daysLate')}</th>
                                        <th className={`${thCls} w-28`}>{r('pointsLost')}</th>
                                        <th className={`${thCls} w-36`}>{r('actions')}</th>
                                    </tr>
                                </thead>
                                <tbody className={tbodyCls}>
                                    {rows.length === 0 && <tr><td colSpan={8} className={`${tdCls} text-center text-(--app-muted-foreground)`}>{r('none')}</td></tr>}
                                    {rows.map((row) => (
                                        <tr key={`${row.report_type}-${row.period_no}`}>
                                            <td className={`${tdCls} font-medium`}>{reportName(t, row.report_type, row.period_no)}</td>
                                            <td className={tdCls}><LocalizedDateDisplay value={row.window_start} /></td>
                                            <td className={tdCls}><LocalizedDateDisplay value={row.due_date} /></td>
                                            <td className={tdCls}><StateBadge state={row.state} label={r(`states.${row.state}`)} /></td>
                                            <td className={tdCls}>{row.submitted_at ? <LocalizedDateDisplay value={row.submitted_at} /> : '—'}</td>
                                            <td className={`${tdCls} tabular-nums`}>{row.days_late > 0 ? row.days_late : '—'}</td>
                                            <td className={`${tdCls} tabular-nums`}>{Number(row.deduction_points) > 0 ? Number(row.deduction_points).toFixed(2) : '—'}</td>
                                            <td className={tdCls}>
                                                {row.id && <Link href={route('performance.institution-reports.show', row.id)} className={linkBtn}>{r('view')}</Link>}
                                                {!row.id && row.can_submit && can.submit && (
                                                    <Link href={route('performance.institution-reports.create', { ...filters, type: row.report_type, period: row.period_no })} className={smallPrimaryBtn}>{r('submit')}</Link>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table></TableTools>
                        </div>
                    </>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
