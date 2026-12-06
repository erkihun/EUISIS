import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import StatusDistribution from '@/Components/dashboard/StatusDistribution';
import { MultiSeriesLineChart, SimpleBarChart } from '@/Components/dashboard/charts/SimpleCharts';
import { AlertTriangle, CheckCircle, ClockIcon, Inbox } from '@/Components/Icons';
import { statusLabelKey } from '@/Components/ServiceFeedback/feedbackUi';
import { caseRoute } from '@/Components/ServiceFeedback/caseRoutes';
import { useLocale } from '@/hooks/useLocale';
import { useCalendarSystem } from '@/lib/calendar/calendarSystem';
import { ethiopianMonthName } from '@/lib/calendar/dateFormat';
import { gregorianToEthiopian } from '@/lib/calendar/ethiopianCalendar';
import { cx } from '@euisis/ui';
import { tableBodyClassName, tableCellClassName, tableClassName, tableHeadClassName, tableHeaderCellClassName, tableRowClassName } from '@/Components/ui';
import { Head, Link } from '@inertiajs/react';
import { useMemo, type JSX, type ReactNode } from 'react';

type Row = { id: string; reference: string | null; status: string; organization?: string | null; created_at?: string | null; submitted_at?: string | null };

type Insights = {
    since: string;
    until: string;
    total: number;
    daily: { date: string; received: number; concluded: number }[];
    institutionCount: number;
    byInstitution: { id: string; name: string; total: number }[];
    unitCount: number;
    unitless: number;
    byUnit: { key: string; name: string; organization: string | null; total: number }[];
    byGender: Record<'male' | 'female' | 'unknown' | 'not_named', number>;
    byTipType: Record<string, number>;
    violations: Record<string, number>;
    byTarget: Record<'employee' | 'organization', number>;
    bySource: Record<string, number>;
    identity: Record<'named' | 'anonymous', number>;
    confidentiality: Record<'confidential' | 'not_needed' | 'not_stated', number>;
    handling: { concluded: number; still_open: number; average_days: number | null; within_30_days: number };
};

type Props = {
    type: 'suggestion';
    figures: { total: number; open: number; waiting: number; unrouted: number; in_progress: number; outcome: number; closed: number; mine: number; overdue: number; older_than_30_days: number };
    byStatus: Record<string, number>;
    byTipType: Record<string, number>;
    recent: Row[];
    insights: Insights;
    canManageRouting: boolean;
};

const panel = 'rounded-panel border border-(--app-border) bg-(--app-surface)';
const heading = 'text-[15px] font-semibold text-(--app-foreground)';
const muted = 'text-(--app-muted-foreground)';
const SOURCES = ['employee_card_qr', 'organization_feedback_qr'];

/** The Tip-offs module's own dashboard (TipOffDashboardController): where things stand now, then the past year in charts. */
export default function TipOffDashboard({ type, figures, byStatus, recent, insights, canManageRouting }: Props): JSX.Element {
    const { t, locale } = useLocale();
    const calendar = useCalendarSystem();
    const d = (key: string) => t(`serviceFeedback.typeDashboard.${key}`);
    const x = (key: string) => t(`serviceFeedback.tipDashboard.${key}`);
    const list = caseRoute(type, 'cases.index');
    const title = d('tipTitle');

    // Days into months of the reader's own calendar (an Ethiopian month is not a Gregorian one).
    const months = useMemo(() => {
        const keyOf = (iso: string): { key: string; label: string } => {
            const [year, month, day] = iso.split('-').map(Number);
            if (calendar === 'ethiopian') {
                const eth = gregorianToEthiopian(year, month, day);
                return { key: `${eth.year}-${String(eth.month).padStart(2, '0')}`, label: `${ethiopianMonthName(eth.month, locale)} ${eth.year}` };
            }
            return { key: iso.slice(0, 7), label: new Intl.DateTimeFormat(locale === 'am' ? 'am' : 'en', { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${iso}T00:00:00Z`)) };
        };
        const buckets = new Map<string, { month: string; received: number; concluded: number }>();
        const end = new Date(`${insights.until}T00:00:00Z`);
        for (const day = new Date(`${insights.since}T00:00:00Z`); day <= end; day.setUTCDate(day.getUTCDate() + 1)) {
            const { key, label } = keyOf(day.toISOString().slice(0, 10));
            if (!buckets.has(key)) buckets.set(key, { month: label, received: 0, concluded: 0 });
        }
        for (const row of insights.daily) {
            const bucket = buckets.get(keyOf(row.date).key);
            if (bucket) {
                bucket.received += row.received;
                bucket.concluded += row.concluded;
            }
        }
        return [...buckets.values()];
    }, [insights, calendar, locale]);

    const share = (part: number, whole: number) => (whole > 0 ? `${Math.round((part / whole) * 100)}%` : '—');
    const pie = (counts: Record<string, number>) => Object.entries(counts).filter(([, value]) => value > 0).map(([key, value]) => ({ key, value }));
    const busiestMonth = months.reduce<{ month: string; received: number } | null>((best, m) => (m.received > (best?.received ?? 0) ? m : best), null);
    const sourceLabel = (key: string) => (SOURCES.includes(key) ? x(`sources.${key}`) : x('sources.other'));
    const { handling } = insights;

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={x('help')} />}>
            <Head title={title} />
            <div className="space-y-6 p-4 sm:p-6">
                <section aria-label={x('now')} className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    <Kpi href={list} icon={<Inbox className="h-[17px] w-[17px]" />} label={d('open')} value={figures.open} footer={`${d('total')}: ${figures.total.toLocaleString()}`} />
                    <Kpi href={caseRoute(type, 'unrouted')} tone={figures.waiting > 0 ? 'warning' : undefined} icon={<ClockIcon className="h-[17px] w-[17px]" />} label={d('waiting')} value={figures.waiting} footer={`${d('unrouted')}: ${figures.unrouted.toLocaleString()}`} />
                    <Kpi href={`${list}?mine=1`} icon={<CheckCircle className="h-[17px] w-[17px]" />} label={d('mine')} value={figures.mine} footer={`${d('inProgress')}: ${figures.in_progress.toLocaleString()}`} />
                    <Kpi tone={figures.overdue > 0 ? 'danger' : undefined} icon={<AlertTriangle className="h-[17px] w-[17px]" />} label={d('overdue')} value={figures.overdue} footer={d('overdueHelp')} />
                    <Kpi tone={figures.older_than_30_days > 0 ? 'danger' : undefined} icon={<AlertTriangle className="h-[17px] w-[17px]" />} label={d('old')} value={figures.older_than_30_days} footer={`${d('outcome')}: ${figures.outcome.toLocaleString()} · ${d('closed')}: ${figures.closed.toLocaleString()}`} />
                </section>

                <Panel id="by-status" title={x('byStatus')} note={x('allTime')}>
                    <StatusDistribution data={pie(byStatus)} labelFor={(status) => t(statusLabelKey(status))} emptyTitle={d('none')} />
                </Panel>

                <div className="flex flex-wrap items-baseline justify-between gap-2 border-t border-(--app-border) pt-6">
                    <h2 className="text-lg font-semibold text-(--app-foreground)">{x('pastYear')}</h2>
                    <p className={cx('text-[13px]', muted)}><LocalizedDateDisplay value={insights.since} /> – <LocalizedDateDisplay value={insights.until} /></p>
                </div>

                <section aria-label={x('pastYear')} className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    <Stat label={x('received')} value={insights.total.toLocaleString()} footer={busiestMonth ? `${x('busiestMonth')}: ${busiestMonth.month} (${busiestMonth.received.toLocaleString()})` : d('none')} />
                    <Stat label={x('concluded')} value={handling.concluded.toLocaleString()} footer={`${share(handling.concluded, insights.total)} ${x('ofReceived')}`} />
                    <Stat label={x('averageDays')} value={handling.average_days === null ? '—' : handling.average_days.toLocaleString()} footer={`${x('within30')}: ${handling.within_30_days.toLocaleString()}`} />
                    <Stat label={x('stillOpen')} value={handling.still_open.toLocaleString()} footer={`${share(handling.still_open, insights.total)} ${x('ofReceived')}`} />
                    <Stat label={x('institutions')} value={insights.institutionCount.toLocaleString()} footer={`${x('units')}: ${insights.unitCount.toLocaleString()}`} />
                </section>

                <Panel id="by-month" title={x('byMonth')} note={x('byMonthNote')}>
                    {insights.total === 0 && handling.concluded === 0 ? <Empty text={d('none')} /> : (
                        <MultiSeriesLineChart data={months} xKey="month" series={[{ key: 'received', label: x('received') }, { key: 'concluded', label: x('concluded') }]} height={280} />
                    )}
                </Panel>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel id="by-org" title={x('byInstitution')} note={x('topTen')}>
                        {insights.byInstitution.length === 0 ? <Empty text={d('none')} />
                            : <Bars rows={insights.byInstitution.map((row) => ({ key: row.id, label: row.name, value: row.total, href: `${list}?organization_id=${row.id}` }))} total={insights.total} />}
                    </Panel>
                    <Panel id="by-unit" title={x('byUnit')} note={insights.unitless > 0 ? `${x('unitless')}: ${insights.unitless.toLocaleString()}` : x('topTen')}>
                        {insights.byUnit.length === 0 ? <Empty text={x('noUnit')} />
                            : <Bars rows={insights.byUnit.map((row) => ({ key: row.key, label: row.name, hint: row.organization, value: row.total }))} total={insights.total} />}
                    </Panel>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel id="by-gender" title={x('byGender')} note={x('byGenderNote')}>
                        <StatusDistribution data={pie(insights.byGender)} labelFor={(key) => x(`genders.${key}`)} emptyTitle={d('none')} />
                    </Panel>
                    <Panel id="by-kind" title={d('byKind')}>
                        <StatusDistribution data={pie(insights.byTipType)} labelFor={(key) => d(`tipTypes.${key}`)} emptyTitle={d('none')} />
                    </Panel>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel id="violations" title={x('violations')} note={x('violationsNote')}>
                        {Object.values(insights.violations).every((n) => n === 0) ? <Empty text={d('none')} />
                            : <SimpleBarChart data={Object.entries(insights.violations).map(([key, value]) => ({ key, value }))} labelFor={(key) => t(`serviceFeedback.tipForm.violations.${key}`)} emptyTitle={d('none')} />}
                    </Panel>
                    <Panel id="by-target" title={x('byTarget')}>
                        <StatusDistribution data={pie(insights.byTarget)} labelFor={(key) => x(`targets.${key}`)} emptyTitle={d('none')} />
                    </Panel>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <Panel id="identity" title={x('identity')}>
                        <Bars rows={(['named', 'anonymous'] as const).map((key) => ({ key, label: x(`identities.${key}`), value: insights.identity[key] }))} total={insights.total} />
                    </Panel>
                    <Panel id="confidentiality" title={x('confidentiality')}>
                        <Bars rows={(['confidential', 'not_needed', 'not_stated'] as const).map((key) => ({ key, label: x(`confidentialities.${key}`), value: insights.confidentiality[key] }))} total={insights.total} />
                    </Panel>
                    <Panel id="by-source" title={x('bySource')}>
                        {Object.keys(insights.bySource).length === 0 ? <Empty text={d('none')} />
                            : <Bars rows={Object.entries(insights.bySource).map(([key, value]) => ({ key, label: sourceLabel(key), value }))} total={insights.total} />}
                    </Panel>
                </div>

                <section aria-labelledby="recent" className="space-y-3">
                    <div className="flex flex-wrap items-end justify-between gap-2">
                        <h2 id="recent" className={heading}>{d('recent')}</h2>
                        <div className="flex gap-4">
                            {canManageRouting && <Link href={route('tip-offs.routing-rules.index')} className="text-[13px] font-semibold text-primary hover:underline">{t('nav.serviceFeedbackRoutingRules')}</Link>}
                            <Link href={list} className="text-[13px] font-semibold text-primary hover:underline">{d('viewAll')} →</Link>
                        </div>
                    </div>
                    {recent.length === 0 ? <p className={cx(panel, 'p-4 text-sm', muted)}>{d('none')}</p> : (
                        <div className={cx(panel, 'overflow-x-auto')}>
                            <table className={tableClassName}>
                                <thead className={tableHeadClassName}>
                                    <tr>
                                        <th scope="col" className={tableHeaderCellClassName}>{x('columns.reference')}</th>
                                        <th scope="col" className={tableHeaderCellClassName}>{x('columns.institution')}</th>
                                        <th scope="col" className={tableHeaderCellClassName}>{x('columns.status')}</th>
                                        <th scope="col" className={tableHeaderCellClassName}>{x('columns.received')}</th>
                                    </tr>
                                </thead>
                                <tbody className={tableBodyClassName}>
                                    {recent.map((row) => (
                                        <tr key={row.id} className={tableRowClassName}>
                                            <td className={tableCellClassName}><Link href={caseRoute(type, 'cases.show', { submission: row.id })} className="font-mono font-semibold text-primary hover:underline">{row.reference ?? '—'}</Link></td>
                                            <td className={tableCellClassName}>{row.organization ?? '—'}</td>
                                            <td className={tableCellClassName}>{t(statusLabelKey(row.status))}</td>
                                            <td className={cx(tableCellClassName, muted)}><LocalizedDateDisplay value={row.submitted_at ?? row.created_at ?? null} /></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </AuthenticatedLayout>
    );
}

function Panel({ id, title, note, children }: { id: string; title: string; note?: string; children: ReactNode }): JSX.Element {
    return (
        <section aria-labelledby={id} className={cx(panel, 'min-w-0 space-y-4 p-5')}>
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h3 id={id} className={heading}>{title}</h3>
                {note && <p className={cx('text-xs', muted)}>{note}</p>}
            </div>
            {children}
        </section>
    );
}

function Empty({ text }: { text: string }): JSX.Element {
    return <p className={cx('py-6 text-center text-sm', muted)}>{text}</p>;
}

/** Horizontal bars with the count and its share of the year's Tip-offs. */
function Bars({ rows, total }: { rows: { key: string; label: string; hint?: string | null; value: number; href?: string }[]; total: number }): JSX.Element {
    const max = Math.max(...rows.map((row) => row.value), 1);
    return (
        <ul className="space-y-2.5">
            {rows.map((row) => {
                const body = <>
                    <span className="w-36 shrink-0 truncate text-[13px] text-(--app-foreground) sm:w-48" title={row.hint ? `${row.label} — ${row.hint}` : row.label}>{row.label}</span>
                    <span className="h-2.5 flex-1 overflow-hidden rounded-full bg-(--app-surface-muted)" aria-hidden="true"><span className="block h-full rounded-full bg-primary" style={{ width: `${(row.value / max) * 100}%` }} /></span>
                    <span className="w-8 shrink-0 text-right text-[13px] font-semibold tabular-nums">{row.value.toLocaleString()}</span>
                    <span className={cx('w-10 shrink-0 text-right text-xs tabular-nums', muted)}>{total > 0 ? `${Math.round((row.value / total) * 100)}%` : ''}</span>
                </>;
                return <li key={row.key}>{row.href ? <Link href={row.href} className="flex items-center gap-3 rounded-control hover:bg-(--app-surface-muted)">{body}</Link> : <div className="flex items-center gap-3">{body}</div>}</li>;
            })}
        </ul>
    );
}

function Stat({ label, value, footer }: { label: string; value: string; footer: string }): JSX.Element {
    return (
        <div className={cx(panel, 'flex flex-col gap-2 p-5')}>
            <span className={cx('text-[13px] font-medium', muted)}>{label}</span>
            <span className="text-2xl font-bold leading-none tabular-nums text-(--app-foreground)">{value}</span>
            <span className={cx('text-xs', muted)}>{footer}</span>
        </div>
    );
}

function Kpi({ icon, label, value, footer, href, tone }: { icon: ReactNode; label: string; value: number; footer: ReactNode; href?: string; tone?: 'warning' | 'danger' }): JSX.Element {
    const box = tone === 'danger' ? 'border-red-300 bg-red-50 dark:border-red-900/70 dark:bg-red-950/30' : tone === 'warning' ? 'border-amber-300 bg-amber-50 dark:border-amber-900/70 dark:bg-amber-950/30' : 'border-(--app-border) bg-(--app-surface)';
    const body = <>
        <span className="flex items-center gap-2.5"><span aria-hidden="true" className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary dark:bg-primary-950 dark:text-primary-200">{icon}</span><span className={cx('text-[13px] font-medium', muted)}>{label}</span></span>
        <span className="text-3xl font-bold leading-none tabular-nums text-(--app-foreground)">{value.toLocaleString()}</span>
        <span className={cx('text-xs', muted)}>{footer}</span>
    </>;
    const className = cx('flex flex-col gap-2.5 rounded-panel border p-5', box, href && 'hover:border-(--app-border-strong)');
    return href ? <Link href={href} className={className}>{body}</Link> : <div className={className}>{body}</div>;
}
