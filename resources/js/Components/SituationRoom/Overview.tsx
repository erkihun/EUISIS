import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { Card, StatusBadge, TBody, THead, Table, Td, Th, Tr, cx } from '@euisis/ui';
import { AlertTriangle, Building2, CalendarIcon, CheckCircle } from '@/Components/Icons';
import { ChevronRight } from '@/Components/NavIcons';
import { formatDateDisplay } from '@/lib/calendar/dateFormat';
import { useCalendarSystem } from '@/lib/calendar/calendarSystem';
import { Block, Skeleton, type Issue } from './Briefing';
import CategoryIcon from './CategoryIcon';
import { FLOW_ITEM, PanelCard, formatKpi, type PanelOptions } from './Panels';
import { SECTION_ACCENT, tinted } from './sectionAccent';
import { useSituationLabels } from './useSituationLabels';
import type { SrBriefing, SrCategory, SrChartPick, SrFilters, SrKpiItem, SrPanel, SrScope, SrScorecard } from '@/types/situationRoom';

/**
 * The first card on the page: where the view is looking, what the figures say
 * in a sentence, and the short list of things that need someone's eye. Drawn as
 * an ordinary card so the room reads like every other page of the system.
 */
export function StatusPanel({ scope, filters, items, briefing, issues, loading, freshness }: { scope: SrScope; filters: SrFilters; items: SrKpiItem[]; briefing?: SrBriefing; issues: Issue[]; loading: boolean; freshness?: ReactNode }) {
    const { sr, label, locale } = useSituationLabels();
    const system = useCalendarSystem();
    const scopeName = scope.breadcrumb.length > 0 ? label(scope.breadcrumb[scope.breadcrumb.length - 1].label) : sr(scope.unrestricted ? 'ui.scope_all' : 'ui.scope_mine');
    const value = (key: string) => items.find((item) => item.key === key) ?? null;
    const organizations = briefing?.structure.find((item) => item.key === 'organizations') ?? null;
    const headcount = value('headcount');
    const complaints = value('complaints_received');
    const tips = value('tip_offs_received');
    const rating = value('average_rating');
    const warnings = issues.filter((issue) => issue.tone === 'warning').length;
    const lines = [
        organizations && headcount && sr('briefing.line_structure', { organizations: Number(organizations.value).toLocaleString(), headcount: Number(headcount.value).toLocaleString() }),
        complaints && tips && sr('briefing.line_voice', { complaints: Number(complaints.value).toLocaleString(), tips: Number(tips.value).toLocaleString() }),
        rating && rating.value !== null && sr('briefing.line_rating', { rating: rating.value }),
    ].filter(Boolean);
    const tone = loading ? null : warnings > 0 ? 'attention' : 'clear';
    const chip = 'inline-flex max-w-full items-center gap-1.5 rounded-full bg-(--app-surface-muted) px-2.5 py-1 text-xs font-medium text-(--app-muted-foreground)';

    return (
        <section id="sr-status" aria-labelledby="sr-status-heading" className="scroll-mt-16">
            <Card className={cx('grid overflow-hidden border-l-4 p-0 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]', tone === 'attention' ? 'border-l-amber-500' : tone === 'clear' ? 'border-l-emerald-500' : 'border-l-(--app-border)')}>
                <div className="flex flex-col gap-4 p-5">
                    <div className="flex flex-wrap gap-2">
                        <span className={chip}><Building2 className="h-3.5 w-3.5 shrink-0" aria-hidden="true" /><span className="truncate">{scopeName}</span></span>
                        <span className={chip}>
                            <CalendarIcon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                            <span className="truncate">{sr(`ui.periods.${filters.period.preset}`)} · {formatDateDisplay(filters.period.from, system, locale)} – {formatDateDisplay(filters.period.to, system, locale)}</span>
                        </span>
                    </div>
                    <div className="flex items-start gap-3.5">
                        <span aria-hidden="true" className={cx('flex h-11 w-11 shrink-0 items-center justify-center rounded-card', tone === 'attention' ? 'bg-amber-100 text-amber-600 dark:bg-amber-400/15 dark:text-amber-300' : tone === 'clear' ? 'bg-emerald-100 text-emerald-600 dark:bg-emerald-400/15 dark:text-emerald-300' : 'bg-(--app-surface-muted) text-(--app-muted-foreground)')}>
                            {tone === 'clear' ? <CheckCircle className="h-6 w-6" /> : <AlertTriangle className="h-6 w-6" />}
                        </span>
                        <div className="min-w-0 flex-1">
                            {loading
                                ? <Skeleton className="mt-1 h-7 w-2/3" />
                                : <h2 id="sr-status-heading" className="text-xl font-bold tracking-tight text-(--app-foreground) sm:text-2xl">{warnings > 0 ? sr('briefing.status_attention', { count: warnings }) : sr('briefing.status_clear')}</h2>}
                            {lines.length > 0 && <p className="mt-1.5 max-w-2xl text-sm leading-relaxed text-(--app-muted-foreground)">{lines.join(' ')}</p>}
                        </div>
                    </div>
                    {freshness && <div className="mt-auto border-t border-(--app-border) pt-3">{freshness}</div>}
                </div>
                <div className="flex flex-col border-t border-(--app-border) bg-(--app-surface-muted)/40 p-5 lg:border-l lg:border-t-0">
                    <h3 className="flex items-center gap-2 text-sm font-semibold text-(--app-foreground)">
                        {sr('briefing.attention_title')}
                        {!loading && issues.length > 0 && <span className="rounded-full bg-(--app-surface-muted) px-1.5 text-[11px] font-medium tabular-nums text-(--app-muted-foreground)">{issues.length}</span>}
                    </h3>
                    {loading && <div className="mt-3 space-y-2">{[0, 1, 2].map((i) => <Skeleton key={i} className="h-9" />)}</div>}
                    {!loading && issues.length === 0 && <p className="mt-3 text-sm text-(--app-muted-foreground)">{sr('briefing.nothing_outstanding')}</p>}
                    {!loading && issues.length > 0 && (
                        <ol className="mt-1 divide-y divide-(--app-border)">
                            {issues.map((issue) => (
                                <li key={issue.key}>
                                    <Link href={issue.href} className="group flex items-start gap-2.5 py-2.5 text-sm focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-primary">
                                        <span aria-hidden="true" className={cx('mt-1.5 h-2 w-2 shrink-0 rounded-full', issue.tone === 'warning' ? 'bg-amber-500' : 'bg-sky-500')} />
                                        <span className="min-w-0 flex-1 leading-snug text-(--app-foreground) group-hover:text-primary">{issue.text}</span>
                                        <ChevronRight className="mt-0.5 h-4 w-4 shrink-0 text-(--app-muted-foreground) transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    )}
                </div>
            </Card>
        </section>
    );
}

type Band = 'good' | 'watch' | 'poor';

/** One meaning per colour across the page: green is on track, amber is to be watched, red needs someone to step in. */
export const BAND_COLOR: Record<Band, string> = { good: '#10b981', watch: '#f59e0b', poor: '#f43f5e' };

export function bandOf(share: number | null, bands: SrScorecard['bands'] | undefined): Band | null {
    if (share === null || !bands) return null;
    return share >= bands.good ? 'good' : share >= bands.watch ? 'watch' : 'poor';
}

/** What each colour means, in the page's own thresholds, so no one has to guess. */
export function BandLegend({ bands }: { bands: SrScorecard['bands'] }) {
    const { sr } = useSituationLabels();
    const entries: [Band, string][] = [
        ['good', sr('briefing.legend_good', { value: bands.good })],
        ['watch', sr('briefing.legend_watch', { from: bands.watch, to: bands.good - 1 })],
        ['poor', sr('briefing.legend_poor', { value: bands.watch })],
    ];

    return (
        <ul className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-(--app-muted-foreground)">
            {entries.map(([band, text]) => (
                <li key={band} className="inline-flex items-center gap-1.5"><span aria-hidden="true" className="h-2 w-2 rounded-full" style={{ background: BAND_COLOR[band] }} />{text}</li>
            ))}
        </ul>
    );
}

/** Where each headline figure belongs and the icon it carries; the wall reads the same map. */
export const HEADLINE_TILES: Record<string, { section: SrCategory['section']; icon: string; trend?: string }> = {
    organizations: { section: 'people', icon: 'Building2' },
    headcount: { section: 'people', icon: 'Users' },
    vacancy_rate: { section: 'people', icon: 'Briefcase' },
    complaints_received: { section: 'public_voice', icon: 'ComplaintIcon', trend: 'complaints' },
    tip_offs_received: { section: 'public_voice', icon: 'ShieldWarningIcon', trend: 'tip_offs' },
    average_rating: { section: 'public_voice', icon: 'StarIcon' },
    reporting_rate: { section: 'operations', icon: 'ClipboardCheckIcon' },
    in_field_now: { section: 'operations', icon: 'MapPinned' },
    attention_items: { section: 'command', icon: 'AlertTriangle' },
    actions_open: { section: 'command', icon: 'TaskIcon' },
};

function delta(item: SrKpiItem, comparison: SrBriefing['comparison'] | undefined) {
    const row = comparison?.find((r) => typeof r.metric === 'object' && r.metric !== null && 'key' in r.metric && r.metric.key === `situationRoom.kpi.${item.key}`);

    return row ? { change: row.current - row.previous, previous: row.previous } : null;
}

/** The period's shape in the corner of a tile: a line with no axis, read for direction and not for values. */
function Sparkline({ values, color }: { values: number[]; color: string }) {
    const max = Math.max(...values, 1);
    const step = 100 / Math.max(values.length - 1, 1);
    const points = values.map((v, i) => `${(i * step).toFixed(1)},${(26 - (v / max) * 22).toFixed(1)}`);

    return (
        <svg viewBox="0 0 100 28" preserveAspectRatio="none" className="h-8 w-full" aria-hidden="true">
            <polygon points={`0,28 ${points.join(' ')} 100,28`} fill={color} opacity="0.12" />
            <polyline points={points.join(' ')} fill="none" stroke={color} strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" vectorEffect="non-scaling-stroke" />
        </svg>
    );
}

function Meter({ share, color }: { share: number; color: string }) {
    return (
        <div className="flex h-2 items-end" aria-hidden="true">
            <div className="h-1.5 w-full overflow-hidden rounded-full bg-(--app-surface-muted)">
                <div className="h-full rounded-full" style={{ width: `${Math.min(100, Math.max(0, share * 100))}%`, background: color }} />
            </div>
        </div>
    );
}

/**
 * Headline figures grouped by responsibility, with aligned labels and values.
 * Each group keeps its own comparison badges and small trend/rate indicators.
 */
export function HeadlineTiles({ items, briefing, briefingLoading, trend }: { items: SrKpiItem[]; briefing?: SrBriefing; briefingLoading: boolean; trend?: SrPanel }) {
    const { sr } = useSituationLabels();
    const organizations = briefing?.structure.find((item) => item.key === 'organizations');
    const all = [...(organizations ? [organizations] : []), ...items.filter((item) => item.key in HEADLINE_TILES)];
    const vacancyLimit = briefing?.attention.find((rule) => rule.key === 'attention_vacancy_rate_percent')?.threshold ?? null;
    const series = (key: string | undefined): number[] | null => {
        if (!key || !trend || trend.type !== 'line') return null;
        const values = trend.data.series.find((s) => s.key === key)?.values;
        return values && values.length > 1 && values.every((v) => v !== null) ? values.map(Number) : null;
    };

    return (
        <div className="grid grid-cols-1 items-start gap-4 md:grid-cols-2 2xl:grid-cols-4">
            {(['people', 'public_voice', 'operations', 'command'] as const).map((section) => {
                const grouped = all.filter((item) => HEADLINE_TILES[item.key].section === section);
                if (grouped.length === 0) return null;
                const groupAccent = SECTION_ACCENT[section];
                return (
                    <section key={section} aria-labelledby={`sr-headline-${section}`} className="sr-headline-group min-w-0 overflow-hidden rounded-card border border-(--app-border) bg-(--app-surface)">
                        <header className="flex items-center gap-2.5 border-b border-(--app-border) px-4 py-3">
                            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-control" style={tinted(groupAccent)}><CategoryIcon name={HEADLINE_TILES[grouped[0].key].icon} className="h-4 w-4" /></span>
                            <h3 id={`sr-headline-${section}`} className="text-sm font-semibold text-(--app-foreground)">{sr(`sections.${section}`)}</h3>
                        </header>
                        <ul className="divide-y divide-(--app-border)">
                            {section === 'people' && briefingLoading && <li className="p-4"><Skeleton className="h-10" /></li>}
                            {grouped.map((item) => {
                                const meta = HEADLINE_TILES[item.key];
                                const accent = SECTION_ACCENT[meta.section];
                                const change = delta(item, briefing?.comparison);
                                const line = series(meta.trend);
                                const attention = item.state === 'attention';
                                // A rate is coloured by where it stands; the vacancy rate by the limit set for it, where one is.
                                const share = item.value === null ? null : item.unit === '%' ? Number(item.value) : item.unit === '/5' ? Number(item.value) * 20 : null;
                                const band = item.key === 'vacancy_rate'
                                    ? (vacancyLimit === null || share === null ? null : share >= vacancyLimit ? 'poor' : 'good')
                                    : bandOf(share, briefing?.scorecard.bands);
                                const meter = band ? BAND_COLOR[band] : accent;
                                const body = (
                                    <>
                                        <div className="flex items-center justify-between gap-3">
                                            <p className="min-w-0 text-sm font-medium leading-relaxed text-(--app-muted-foreground)">{sr(item.label)}</p>
                                            <p className={cx('shrink-0 text-[28px] font-bold leading-tight tabular-nums', attention ? 'text-amber-700 dark:text-amber-300' : 'text-(--app-foreground)')}>
                                                {item.state === 'not_configured' ? <span className="text-xs font-medium text-(--app-muted-foreground)">{sr('ui.not_configured')}</span> : formatKpi(item, sr)}
                                            </p>
                                        </div>
                                        {(attention || item.state === 'clear' || change || (item.key === 'vacancy_rate' && vacancyLimit !== null)) && <div className="mt-1 flex flex-wrap items-center gap-1.5">
                                            {attention && <StatusBadge tone="warning">{sr('ui.attention')}</StatusBadge>}
                                            {item.state === 'clear' && <StatusBadge tone="success">{sr('ui.clear')}</StatusBadge>}
                                            {item.key === 'vacancy_rate' && vacancyLimit !== null && <span className="rounded-full bg-(--app-surface-muted) px-1.5 py-px text-[11px] font-medium text-(--app-muted-foreground)">{sr('briefing.limit_percent', { value: vacancyLimit })}</span>}
                                            {change && (
                                                <span className="rounded-full bg-(--app-surface-muted) px-1.5 py-px text-[11px] font-medium text-(--app-muted-foreground)" title={sr('ui.previous', { value: change.previous.toLocaleString() })}>
                                                    {change.change === 0 ? sr('briefing.no_change') : sr('briefing.change_vs_previous', { change: `${change.change > 0 ? '▲ +' : '▼ '}${change.change.toLocaleString()}` })}
                                                </span>
                                            )}
                                        </div>}
                                        {(line || share !== null) && <div className="mt-2">
                                            {line
                                                ? <Sparkline values={line} color={accent} />
                                                : item.value !== null && item.unit === '%'
                                                    ? <Meter share={Number(item.value) / 100} color={meter} />
                                                    : item.value !== null && item.unit === '/5'
                                                        ? <Meter share={Number(item.value) / 5} color={meter} />
                                                        : null}
                                        </div>}
                                    </>
                                );
                                const tile = 'block min-w-0 px-4 py-3';

                                return (
                                    <li key={item.key} title={item.definition ? sr(item.definition) : undefined}>
                                        {item.href
                                            ? <Link href={item.href} className={cx(tile, 'transition-colors hover:bg-(--app-surface-muted) focus-visible:outline-solid focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary')}>{body}</Link>
                                            : <div className={tile}>{body}</div>}
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                );
            })}
        </div>
    );
}

/** One area's charts, each a card of the same kind its category page draws, with a way in to that page. */
export function AreaCharts({ charts, href, options }: { charts: SrChartPick[]; href: (category: string) => string | null; options: PanelOptions }) {
    return (
        <>
            {charts.map(({ category, panel }) => (
                <div key={panel.key} className={FLOW_ITEM}>
                    <PanelCard panel={{ ...panel, href: href(category) }} options={options} />
                </div>
            ))}
        </>
    );
}

const number = (value: number | null) => (value === null ? '—' : value.toLocaleString());

/** A share as a figure and a bar in its band's colour. */
function ShareBar({ share, bands }: { share: number | null; bands: SrScorecard['bands'] }) {
    const band = bandOf(share, bands);
    if (share === null || band === null) return <span className="text-(--app-muted-foreground)">—</span>;

    return (
        <span className="flex items-center justify-end gap-2">
            <span aria-hidden="true" className="h-1.5 w-20 overflow-hidden rounded-full bg-(--app-surface-muted)"><span className="block h-full rounded-full" style={{ width: `${share}%`, background: BAND_COLOR[band] }} /></span>
            <span className="w-10 text-right font-semibold tabular-nums" style={{ color: BAND_COLOR[band] }}>{share}%</span>
        </span>
    );
}

/** What the public sent and how much of it was closed: one row per kind, one figure per column. */
export function ResponseBlock({ scorecard, href }: { scorecard: SrScorecard; href: (category: string) => string | null }) {
    const { sr } = useSituationLabels();

    return (
        <Block title={sr('briefing.response_title')} description={sr('briefing.response_hint')} accent={SECTION_ACCENT.public_voice}>
            <div className="overflow-x-auto">
                <Table>
                    <THead>
                        <Tr>
                            <Th>{sr('briefing.col_type')}</Th>
                            <Th align="right">{sr('briefing.col_received')}</Th>
                            <Th align="right">{sr('briefing.col_closed')}</Th>
                            <Th align="right">{sr('briefing.col_open')}</Th>
                            <Th align="right">{sr('briefing.col_share')}</Th>
                            <Th align="right">{sr('briefing.col_days')}</Th>
                        </Tr>
                    </THead>
                    <TBody>
                        {scorecard.response.map((row) => {
                            const target = href(row.category);
                            const name = sr(`categories.${row.category}.title`);
                            return (
                                <Tr key={row.category}>
                                    <Td>{target ? <Link href={target} className="font-medium text-(--app-foreground) hover:text-primary hover:underline">{name}</Link> : name}</Td>
                                    <Td numeric>{number(row.received)}</Td>
                                    <Td numeric>{number(row.resolved)}</Td>
                                    <Td numeric>{number(row.open)}</Td>
                                    <Td numeric><ShareBar share={row.share} bands={scorecard.bands} /></Td>
                                    <Td numeric>{row.days === null ? '—' : row.days.toLocaleString(undefined, { maximumFractionDigits: 1 })}</Td>
                                </Tr>
                            );
                        })}
                    </TBody>
                </Table>
            </div>
        </Block>
    );
}

/** Each limit the administration set, and how many items have passed it. Only limits that are set are passed in. */
export function LimitsBlock({ rules, href }: { rules: SrKpiItem[]; href: string | null }) {
    const { sr } = useSituationLabels();
    const limit = (rule: SrKpiItem) => {
        const unit = rule.key.endsWith('_hours') ? 'hours' : rule.key.endsWith('_percent') ? 'percent' : 'days';
        return sr(`briefing.limit_${unit}`, { value: rule.threshold ?? '' });
    };

    return (
        <Block title={sr('briefing.limits_title')} description={sr('briefing.limits_hint')} href={href} accent={SECTION_ACCENT.command}>
            <ul className="divide-y divide-(--app-border)">
                {rules.map((rule) => (
                    <li key={rule.key} className="flex items-center justify-between gap-3 py-2.5">
                        <span className="min-w-0">
                            <span className="block text-sm leading-snug text-(--app-foreground)">{sr(rule.label)}</span>
                            <span className="mt-0.5 block text-xs text-(--app-muted-foreground)">{limit(rule)}</span>
                        </span>
                        {rule.state === 'attention'
                            ? <StatusBadge tone="danger">{sr('briefing.over_limit', { count: Number(rule.value).toLocaleString() })}</StatusBadge>
                            : <StatusBadge tone="success">{sr('briefing.within_limit')}</StatusBadge>}
                    </li>
                ))}
            </ul>
        </Block>
    );
}

const REPORTING_COLOR: Record<string, string> = { sm_on_time: BAND_COLOR.good, sm_late: BAND_COLOR.watch, sm_missing: BAND_COLOR.poor, sm_in_progress: '#94a3b8' };

/** The monitoring reports that were due: on time, late or missing, as one bar and its parts. */
export function ReportingBlock({ scorecard, href }: { scorecard: SrScorecard; href: string | null }) {
    const { sr } = useSituationLabels();
    const reporting = scorecard.reporting;
    if (!reporting) return null;
    const total = reporting.rows.reduce((sum, row) => sum + row.value, 0);
    const band = bandOf(reporting.share, scorecard.bands);

    return (
        <Block title={sr('briefing.reporting_title')} description={sr('briefing.reporting_hint')} href={href} accent={SECTION_ACCENT.operations}>
            {total === 0
                ? <p className="rounded-card bg-(--app-surface-muted) p-3 text-xs text-(--app-muted-foreground)">{sr('briefing.reporting_empty')}</p>
                : (
                    <>
                        {reporting.share !== null && band && <p className="text-2xl font-bold tabular-nums" style={{ color: BAND_COLOR[band] }}>{sr('briefing.on_time_share', { share: reporting.share })}</p>}
                        <div aria-hidden="true" className="mt-2 flex h-2.5 overflow-hidden rounded-full bg-(--app-surface-muted)">
                            {reporting.rows.filter((row) => row.value > 0).map((row) => <span key={row.key} style={{ width: `${(100 * row.value) / total}%`, background: REPORTING_COLOR[row.key] }} />)}
                        </div>
                        <ul className="mt-3 space-y-1.5">
                            {reporting.rows.map((row) => (
                                <li key={row.key} className="flex items-center justify-between gap-3 text-sm">
                                    <span className="inline-flex min-w-0 items-center gap-2 text-(--app-foreground)"><span aria-hidden="true" className="h-2 w-2 shrink-0 rounded-full" style={{ background: REPORTING_COLOR[row.key] }} />{sr(row.label)}</span>
                                    <span className="font-semibold tabular-nums text-(--app-foreground)">{row.value.toLocaleString()}</span>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
        </Block>
    );
}
