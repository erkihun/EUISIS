import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { Notice, StateBadge, score, unitTone } from '@/Components/performance/directive';
import { Card, ContextFilter, type Cycle, type Filters, type Named } from '@/Components/performance/strategy';
import { inputCls, linkBtn, nameOf, smallPrimaryBtn, tableCls, tbodyCls, tdCls, thCls, theadCls } from '@/Components/performance/ui';
import { TableTools } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link, router } from '@inertiajs/react';

export type UnitState = 'ACCEPTED' | 'SUBMITTED' | 'RETURNED' | 'NOT_OPEN' | 'OPEN' | 'LATE';
type Month = { period_no: number; window_start: string; due_date: string };
type Row = {
    unit: Named; state: UnitState; id: string | null; submitted_at: string | null; days_late: number;
    plan_score: string | null; has_plan: boolean; can_submit: boolean;
};
type Props = {
    months: Month[]; month: number | null; rows: Row[];
    filters: Filters; cycles: Cycle[]; organizations: Named[]; can: { review: boolean; see_all: boolean };
};

/** One month, every work unit side by side: who reported, who is late, and what the head decided. */
export default function UnitReportsIndex({ months, month, rows, filters, cycles, organizations, can }: Props) {
    const { t, locale } = useLocale();
    const u = (key: string) => t(`performance.directive.unitReports.${key}`);
    const ready = filters.cycle_id !== '' && filters.organization_id !== '';
    const slot = months.find((m) => m.period_no === month) ?? null;
    const count = (...states: UnitState[]) => rows.filter((row) => states.includes(row.state)).length;
    const choose = (next: string) => router.get(route('performance.unit-reports.index'), { ...filters, month: next }, { preserveState: true, replace: true });

    return (
        <AuthenticatedLayout header={<PageHeader title={u('title')} description={u('subtitle')} />}>
            <Head title={u('title')} />
            <div className="min-w-0 space-y-4">
                <ContextFilter routeName="performance.unit-reports.index" filters={filters} cycles={cycles} organizations={organizations} />

                {!ready && <Notice>{u('selectFirst')}</Notice>}
                {ready && months.length === 0 && <Notice tone="warn">{u('noMonths')}</Notice>}

                {ready && slot && (
                    <>
                        <div className="flex flex-wrap items-end gap-3">
                            <label className="block text-sm">
                                <span className="mb-1 block text-(--app-muted-foreground)">{u('month')}</span>
                                <select className={`${inputCls} w-56`} value={slot.period_no} onChange={(e) => choose(e.target.value)}>
                                    {months.map((m) => <option key={m.period_no} value={m.period_no}>{t(`performance.directive.months.${m.period_no}`)}</option>)}
                                </select>
                            </label>
                            <p className="pb-2 text-sm text-(--app-muted-foreground)">
                                {u('opens')}: <LocalizedDateDisplay value={slot.window_start} /> · {u('due')}: <LocalizedDateDisplay value={slot.due_date} />
                            </p>
                        </div>

                        <Notice>{u('help')}</Notice>
                        {!can.see_all && <Notice>{u('ownOnly')}</Notice>}

                        {can.see_all && (
                            <div className="grid gap-3 sm:grid-cols-4">
                                <Card label={u('reported')}>{count('ACCEPTED', 'SUBMITTED', 'RETURNED')} / {rows.length}</Card>
                                <Card label={u('waiting')}>{count('SUBMITTED')}</Card>
                                <Card label={u('accepted')}>{count('ACCEPTED')}</Card>
                                <Card label={u('notYet')}>{count('OPEN', 'LATE')}</Card>
                            </div>
                        )}

                        <div className="overflow-hidden overflow-x-auto rounded-panel border border-(--app-border) bg-(--app-surface)">
                            <TableTools id="performance-unit-reports"><table className={`${tableCls} min-w-[820px]`}>
                                <thead className={theadCls}>
                                    <tr>
                                        <th className={thCls}>{u('unit')}</th>
                                        <th className={`${thCls} w-40`}>{u('planScore')}</th>
                                        <th className={`${thCls} w-44`}>{u('state')}</th>
                                        <th className={`${thCls} w-36`}>{u('handedIn')}</th>
                                        <th className={`${thCls} w-28`}>{u('daysLate')}</th>
                                        <th className={`${thCls} w-40`}>{u('actions')}</th>
                                    </tr>
                                </thead>
                                <tbody className={tbodyCls}>
                                    {rows.length === 0 && <tr><td colSpan={6} className={`${tdCls} text-center text-(--app-muted-foreground)`}>{u('none')}</td></tr>}
                                    {rows.map((row) => (
                                        <tr key={row.unit.id}>
                                            <td className={`${tdCls} font-medium`}>{nameOf(row.unit, locale)}</td>
                                            <td className={`${tdCls} tabular-nums`}>{row.has_plan ? score(row.plan_score) : <span className="text-xs text-(--app-muted-foreground)">{u('noPlan')}</span>}</td>
                                            <td className={tdCls}><StateBadge state={unitTone(row.state)} label={u(`states.${row.state}`)} /></td>
                                            <td className={tdCls}>{row.submitted_at ? <LocalizedDateDisplay value={row.submitted_at} /> : '—'}</td>
                                            <td className={`${tdCls} tabular-nums`}>{row.days_late > 0 ? row.days_late : '—'}</td>
                                            <td className={tdCls}>
                                                {row.id && (
                                                    <Link href={route('performance.unit-reports.show', row.id)} className={row.state === 'SUBMITTED' && can.review ? smallPrimaryBtn : linkBtn}>
                                                        {row.state === 'SUBMITTED' && can.review ? u('review') : u('view')}
                                                    </Link>
                                                )}
                                                {!row.id && row.can_submit && (
                                                    <Link href={route('performance.unit-reports.create', { ...filters, unit_id: row.unit.id, month: slot.period_no })} className={smallPrimaryBtn}>{u('submit')}</Link>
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
