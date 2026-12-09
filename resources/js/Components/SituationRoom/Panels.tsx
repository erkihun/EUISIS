import { useId, useState, type CSSProperties, type ReactNode } from 'react';
import { Link, router } from '@inertiajs/react';
import { Button, Card, StatusBadge, TBody, THead, Table, Td, Th, Tr, cx, type Tone } from '@euisis/ui';
import ListPagination from '@/Components/ui/ListPagination';
import { formatDateDisplay } from '@/lib/calendar/dateFormat';
import { useCalendarSystem } from '@/lib/calendar/calendarSystem';
import SituationChart from './charts/SituationChart';
import type { SrChartRow } from './charts/types';
import { useSituationLabels } from './useSituationLabels';
import type { SrColumn, SrKpiItem, SrLabel, SrPanel, SrReason } from '@/types/situationRoom';

/** What a panel may offer beyond its figures. */
export interface PanelOptions {
    /** Small-group threshold, for "fewer than k". */
    smallCell: number;
    /** Link that records an executive action prompted by this panel; null hides it. */
    actionHref?: (panelKey: string) => string | null;
    wall?: boolean;
    /** The area's colour, drawn as a small marker beside each title so a category's panels read as one family. */
    accent?: string;
}

/** A horizontal chart longer than this opens on its largest rows; a city has dozens of institutions. */
const LONG_CHART_ROWS = 10;

/**
 * A row of cards that never leaves a hole: one card per row on a phone, two on
 * a tablet, three on a desktop, and whatever is left on the last row grows to
 * fill it. FLOW_ITEM is a third of the row, FLOW_WIDE two thirds, FLOW_FULL all of it.
 */
export const FLOW = 'flex flex-wrap gap-4';
export const FLOW_ITEM = 'min-w-0 grow basis-full md:basis-[calc(50%_-_0.5rem)] xl:basis-[calc(33.3%_-_0.67rem)]';
export const FLOW_WIDE = 'min-w-0 grow basis-full xl:basis-[calc(66.6%_-_0.34rem)]';
export const FLOW_FULL = 'min-w-0 grow basis-full';

const SPAN: Record<1 | 2 | 3, string> = { 1: FLOW_ITEM, 2: FLOW_WIDE, 3: FLOW_FULL };

/**
 * The panels of one category. Each panel is rendered on its own: a failed
 * or empty one is a card saying so, never a hole in the page.
 */
export function PanelGrid({ panels, options }: { panels: SrPanel[]; options: PanelOptions }) {
    return (
        <div className={FLOW}>
            {panels.map((panel) => (
                <div key={panel.key} className={panel.type === 'kpis' ? FLOW_FULL : SPAN[panel.span] ?? FLOW_ITEM}>
                    <PanelCard panel={panel} options={options} />
                </div>
            ))}
        </div>
    );
}

/**
 * A category's panels in the order every page of the room keeps: the figures,
 * then the charts, then the tables. A reader who has seen one page knows where
 * to look on the next; a group with nothing in it is left out.
 */
export function PanelGroups({ panels, options }: { panels: SrPanel[]; options: PanelOptions }) {
    const { sr } = useSituationLabels();
    const isChart = (panel: SrPanel) => panel.type !== 'kpis' && panel.type !== 'table' && panel.type !== 'notice';
    const groups = [
        { key: 'figures', panels: panels.filter((p) => p.type === 'kpis') },
        { key: 'charts', panels: panels.filter(isChart) },
        { key: 'tables', panels: panels.filter((p) => p.type === 'table') },
    ].filter((group) => group.panels.length > 0);
    // A panel that says why it has nothing to show keeps its card, after the ones that do.
    const notices = panels.filter((p) => p.type === 'notice');

    return (
        <div className="space-y-6">
            {groups.map((group, index) => (
                <section key={group.key} aria-labelledby={`sr-group-${group.key}`} className="space-y-3">
                    <h2 id={`sr-group-${group.key}`} className="flex items-center gap-2.5 text-lg font-bold text-(--app-foreground)">
                        <span aria-hidden="true" className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-sm tabular-nums text-white" style={{ background: `color-mix(in srgb, ${options.accent ?? 'var(--color-primary)'} 78%, black)` }}>{index + 1}</span>
                        {sr(`ui.group_${group.key}`)}
                    </h2>
                    <PanelGrid panels={group.panels} options={options} />
                </section>
            ))}
            {notices.length > 0 && <PanelGrid panels={notices} options={options} />}
        </div>
    );
}

export function PanelCard({ panel, options }: { panel: SrPanel; options: PanelOptions }) {
    const { sr } = useSituationLabels();
    const titleId = useId();
    const actionHref = options.actionHref?.(panel.key) ?? null;

    if (panel.type === 'kpis') {
        return (
            <section aria-labelledby={titleId}>
                <h2 id={titleId} className={cx('mb-2.5 flex items-center gap-2 font-semibold text-(--app-foreground)', options.wall ? 'text-xl' : 'text-sm')}>
                    {options.accent && <span aria-hidden="true" className="h-3.5 w-1 shrink-0 rounded-full" style={{ background: options.accent }} />}
                    {sr(panel.title)}
                </h2>
                <KpiTiles items={panel.data.items} />
            </section>
        );
    }

    return (
        <Card
            className={cx('flex h-full flex-col p-4', options.wall && 'min-h-0 overflow-hidden p-5')}
            aria-labelledby={titleId}
            role="region"
        >
            <header className="mb-3 flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 id={titleId} className={cx('flex items-center gap-2 font-semibold text-(--app-foreground)', options.wall ? 'text-lg' : 'text-sm')}>
                        {options.accent && <span aria-hidden="true" className="h-3.5 w-1 shrink-0 rounded-full" style={{ background: options.accent }} />}
                        {sr(panel.title)}
                    </h2>
                    {panel.description && <p className={cx('mt-1 text-xs leading-relaxed text-(--app-muted-foreground)', options.accent && 'pl-3')}>{sr(panel.description)}</p>}
                </div>
                {panel.href && !options.wall && (
                    <Link href={panel.href} className="inline-flex shrink-0 items-center gap-0.5 rounded-full bg-primary-light px-2.5 py-1 text-xs font-semibold text-primary transition-colors hover:bg-primary-200 focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-primary dark:hover:bg-primary-600">
                        {sr('ui.open')}<span aria-hidden="true">›</span>
                    </Link>
                )}
            </header>

            <div className="min-h-0 flex-1">
                {panel.type === 'notice' && <PanelNotice reason={panel.reason} />}
                {panel.type === 'table' && <PanelTable columns={panel.data.columns} rows={panel.data.rows} pagination={panel.data.pagination} />}
                {panel.type !== 'notice' && panel.type !== 'table' && <ChartBody panel={panel} options={options} />}
            </div>

            {options.wall && <p className="mt-3 border-t border-(--app-border) pt-2 text-xs text-(--app-muted-foreground)">{sr('ui.source', { source: sr(panel.source) })}</p>}
            {!options.wall && (
                <footer className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-(--app-border) pt-2 text-xs text-(--app-muted-foreground)">
                    <span>{sr('ui.source', { source: sr(panel.source) })}</span>
                    {actionHref && <Link href={actionHref} className="font-medium text-primary hover:underline">{sr('ui.record_action')}</Link>}
                </footer>
            )}
        </Card>
    );
}

/** Chart category text in the reader's language: dates in their calendar, names in their language. */
export function useCategoryText() {
    const { label, locale } = useSituationLabels();
    const system = useCalendarSystem();

    return (value: SrLabel): string => {
        if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) return formatDateDisplay(value, system, locale);
        if (typeof value === 'string' && /^\d{4}-\d{2}$/.test(value)) return formatDateDisplay(`${value}-01`, system, locale);
        return label(value);
    };
}

function ChartBody({ panel, options }: { panel: Extract<SrPanel, { data: { series: unknown } }>; options: PanelOptions }) {
    const { sr, label } = useSituationLabels();
    const text = useCategoryText();
    const [showData, setShowData] = useState(false);
    const [showAll, setShowAll] = useState(false);
    const tableId = useId();
    const series = panel.data.series.map((s) => ({ key: s.key, label: label(s.label) }));
    const rows: SrChartRow[] = panel.data.categories.map((category, i) => {
        const row: SrChartRow = { label: text(category) };
        panel.data.series.forEach((s) => { row[s.key] = s.values[i] ?? null; });
        return row;
    });
    const fewer = sr('ui.fewer_than', { k: options.smallCell });
    const isLong = (panel.type === 'hbar' || panel.type === 'stacked') && rows.length > LONG_CHART_ROWS;
    const rowTotal = (row: SrChartRow) => series.reduce((sum, s) => sum + Number(row[s.key] ?? 0), 0);
    const ranked = isLong ? [...rows].sort((a, b) => rowTotal(b) - rowTotal(a)) : rows;
    // A withheld (null) value is not a zero: its row stays.
    const withFigures = ranked.filter((row) => series.some((s) => row[s.key] === null || Number(row[s.key]) > 0));
    if (isLong && withFigures.length === 0) return <PanelNotice reason="NO_DATA" />;
    const top = withFigures.slice(0, LONG_CHART_ROWS);
    const chartRows = isLong && !showAll ? top : ranked;
    const summary = `${sr(panel.title)}: ${chartRows.slice(0, 6).map((r) => `${r.label} ${series.map((s) => r[s.key] ?? fewer).join('/')}`).join(', ')}${chartRows.length > 6 ? '…' : ''}`;

    return (
        <div className={options.wall ? 'flex h-full min-h-0 flex-col' : undefined}>
            <div className={cx(isLong && showAll && 'max-h-[28rem] overflow-y-auto', options.wall && 'min-h-0 flex-1')} tabIndex={isLong && showAll ? 0 : undefined}>
                <div role="img" aria-label={summary} className={options.wall ? 'h-full' : undefined}>
                    <SituationChart type={panel.type} rows={chartRows} series={series} unit={panel.data.unit} suppressedLabel={fewer} wall={options.wall} palette={panel.data.palette} />
                </div>
            </div>
            {isLong && !showAll && <p className="mt-1 text-xs text-(--app-muted-foreground)">{sr('ui.top_rows', { shown: top.length, total: rows.length })}</p>}
            {!options.wall && (
                <>
                    {isLong && (
                        <Button variant="ghost" size="xs" className="mt-1" aria-expanded={showAll} onClick={() => setShowAll((v) => !v)}>
                            {showAll ? sr('ui.show_top', { shown: top.length }) : sr('ui.show_all', { total: rows.length })}
                        </Button>
                    )}
                    <Button variant="ghost" size="xs" className="mt-1" aria-expanded={showData} aria-controls={tableId} onClick={() => setShowData((v) => !v)}>
                        {sr(showData ? 'ui.hide_data' : 'ui.show_data')}
                    </Button>
                    <div id={tableId} hidden={!showData} className="mt-2 max-h-72 overflow-auto">
                        <Table>
                            <THead><Tr><Th>{sr('export.item')}</Th>{series.map((s) => <Th key={s.key} align="right">{s.label}</Th>)}</Tr></THead>
                            <TBody>
                                {rows.map((row) => (
                                    <Tr key={row.label}><Td>{row.label}</Td>{series.map((s) => <Td key={s.key} numeric>{row[s.key] === null ? fewer : Number(row[s.key]).toLocaleString()}</Td>)}</Tr>
                                ))}
                            </TBody>
                        </Table>
                    </div>
                </>
            )}
        </div>
    );
}

const STATE_TONE: Record<NonNullable<SrKpiItem['state']>, Tone> = { not_configured: 'neutral', attention: 'warning', clear: 'success' };

export function formatKpi(item: Pick<SrKpiItem, 'value' | 'unit'>, sr: (key: string) => string): string {
    if (item.value === null) return '—';
    const value = Number(item.value).toLocaleString(undefined, { maximumFractionDigits: 2 });
    switch (item.unit) {
        case '%': return `${value}%`;
        case '/5': return `${value} / 5`;
        case 'days': return `${value} ${sr('ui.unit_days')}`;
        case 'h': return `${value} ${sr('ui.unit_hours')}`;
        case 'ETB': return `${value} ${sr('ui.unit_birr')}`;
        default: return value;
    }
}

/** At most this many figure tiles on one row; more are split into rows of equal length. */
const KPI_ROW = 6;

export function KpiTiles({ items }: { items: SrKpiItem[] }) {
    const { sr } = useSituationLabels();
    // Seven tiles are four and three, not six and a stray one; a short last row grows to fill.
    const perRow = Math.max(1, Math.ceil(items.length / Math.ceil(items.length / KPI_ROW)));

    return (
        <div className="flex flex-wrap gap-3 *:min-w-40 *:grow *:basis-[calc(100%/var(--kpi-row)_-_0.75rem)]" style={{ '--kpi-row': perRow } as CSSProperties}>
            {items.map((item) => {
                const body: ReactNode = (
                    <>
                        <p className="text-xs font-medium text-(--app-muted-foreground)">{sr(item.label)}</p>
                        <p className="mt-1 text-2xl font-semibold tabular-nums text-(--app-foreground)">
                            {item.state === 'not_configured' ? <span className="text-base font-medium text-(--app-muted-foreground)">{sr('ui.not_configured')}</span> : formatKpi(item, sr)}
                        </p>
                        {item.previous !== undefined && <p className="mt-1 text-xs text-(--app-muted-foreground)">{sr('ui.previous', { value: Number(item.previous).toLocaleString() })}</p>}
                        {item.state && item.state !== 'not_configured' && (
                            <StatusBadge tone={STATE_TONE[item.state]} className="mt-2">{sr(item.state === 'attention' ? 'ui.attention' : 'ui.clear')}</StatusBadge>
                        )}
                        {item.definition && <p className="mt-1 text-[11px] leading-snug text-(--app-muted-foreground)">{sr(item.definition)}</p>}
                    </>
                );
                const tile = 'block rounded-card border border-(--app-border) bg-(--app-surface) p-4';

                return item.href
                    ? <Link key={item.key} href={item.href} className={cx(tile, 'transition-colors hover:border-primary focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-primary')}>{body}</Link>
                    : <div key={item.key} className={tile}>{body}</div>;
            })}
        </div>
    );
}

const NOTICE_TONE: Partial<Record<SrReason, Tone>> = {
    ERROR: 'danger', CONFIGURATION_REQUIRED: 'warning', NEEDS_POLICY_DECISION_REPORTING_HIERARCHY: 'warning',
    ALL_CLEAR: 'success', HIERARCHY_PUBLISHED: 'info', SEPARATE_DOMAINS: 'info',
};

/** One distinct message per reason: empty, not configured, not recorded, not permitted, failed. */
export function PanelNotice({ reason }: { reason: SrReason }) {
    const { sr } = useSituationLabels();

    return (
        <div className="flex h-full min-h-24 flex-col justify-center gap-1 rounded-card bg-(--app-surface-muted) p-3" role={reason === 'ERROR' ? 'alert' : undefined}>
            <StatusBadge tone={NOTICE_TONE[reason] ?? 'neutral'} className="self-start">{sr(`reasons.${reason}.title`)}</StatusBadge>
            <p className="text-xs text-(--app-muted-foreground)">{sr(`reasons.${reason}.description`)}</p>
        </div>
    );
}

function PanelTable({ columns, rows, pagination }: { columns: SrColumn[]; rows: Array<Record<string, unknown>>; pagination: { page: number; per_page: number; total: number } | null }) {
    const { label, locale } = useSituationLabels();
    const system = useCalendarSystem();
    const cell = (column: SrColumn, value: unknown): string => {
        if (value === null || value === undefined) return '—';
        switch (column.type) {
            case 'label': return label(value as SrLabel);
            case 'percent': return `${Number(value).toLocaleString(undefined, { maximumFractionDigits: 1 })}%`;
            case 'number': return Number(value).toLocaleString(undefined, { maximumFractionDigits: 2 });
            case 'date': return formatDateDisplay(String(value), system, locale);
            default: return String(value);
        }
    };

    return (
        <div>
            <div className={cx('max-w-full overflow-x-auto', rows.length > LONG_CHART_ROWS && 'max-h-[32rem] overflow-y-auto [&_thead_th]:sticky [&_thead_th]:top-0 [&_thead_th]:z-10 [&_thead_th]:bg-(--app-surface)')}>
                <Table>
                    <THead><Tr>{columns.map((c) => <Th key={c.key} align={c.type === 'number' || c.type === 'percent' ? 'right' : 'left'}>{label(c.label)}</Th>)}</Tr></THead>
                    <TBody>
                        {rows.map((row, i) => {
                            // A row with an address opens the records behind it: the first cell is the link, the whole row is the target.
                            const href = typeof row.href === 'string' ? row.href : null;
                            return (
                                <Tr key={i} className={href ? 'cursor-pointer hover:bg-(--app-surface-muted)' : undefined} onClick={href ? () => router.visit(href) : undefined}>
                                    {columns.map((c, ci) => (
                                        <Td key={c.key} numeric={c.type === 'number' || c.type === 'percent'}>
                                            {href && ci === 0
                                                ? <Link href={href} onClick={(e) => e.stopPropagation()} className="font-medium text-primary hover:underline focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-primary">{cell(c, row[c.key])}</Link>
                                                : cell(c, row[c.key])}
                                        </Td>
                                    ))}
                                </Tr>
                            );
                        })}
                    </TBody>
                </Table>
            </div>
            {pagination && pagination.total > pagination.per_page && (
                <ListPagination meta={{ current_page: pagination.page, last_page: Math.ceil(pagination.total / pagination.per_page), per_page: pagination.per_page, total: pagination.total }} />
            )}
        </div>
    );
}
