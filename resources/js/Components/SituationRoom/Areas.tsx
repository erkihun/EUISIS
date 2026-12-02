import { Link } from '@inertiajs/react';
import { Card, TBody, THead, Table, Td, Th, Tr, cx } from '@euisis/ui';
import { ChevronRight } from '@/Components/NavIcons';
import { Skeleton } from './Briefing';
import CategoryIcon from './CategoryIcon';
import SituationChart from './charts/SituationChart';
import type { SrChartRow } from './charts/types';
import { HEADLINE_TILES } from './Overview';
import { PanelNotice, formatKpi, useCategoryText } from './Panels';
import { SECTION_ACCENT, tinted } from './sectionAccent';
import { useSituationLabels } from './useSituationLabels';
import type { SrBriefing, SrCategory, SrKpiItem, SrPanel, SrQuery } from '@/types/situationRoom';

/** An area with a page of its own; `command` is the landing page itself. */
export type Area = Exclude<SrCategory['section'], 'command'>;

export const AREAS: Area[] = ['people', 'public_voice', 'operations', 'governance'];

const AREA_ICON: Record<Area, string> = { people: 'Users', public_voice: 'MessageSquareIcon', operations: 'ClipboardListIcon', governance: 'ScaleIcon' };

/** The pages that sit under an area, in the room's own order. */
export const pagesOf = (section: SrCategory['section'], categories: SrCategory[]) => categories.filter((c) => c.section === section && c.key !== 'overview');

/**
 * The room's one navigation, the same on every page: the overview and the four
 * areas. A reader always knows which area they are in and is one click from any other.
 */
export function AreaTabs({ current, categories, query }: { current: SrCategory['section']; categories: SrCategory[]; query: SrQuery }) {
    const { sr } = useSituationLabels();
    const tabs = [
        { key: 'command', label: sr('briefing.nav_overview'), href: route('situation-room.index', query) },
        ...AREAS.filter((area) => pagesOf(area, categories).length > 0).map((area) => ({ key: area, label: sr(`sections.${area}`), href: route('situation-room.area', { section: area, ...query }) })),
    ];

    return (
        <nav aria-label={sr('briefing.areas_title')} className="overflow-x-auto overflow-y-hidden border-b border-(--app-border) [scrollbar-width:thin]">
            <ul className="flex min-w-max gap-1">
                {tabs.map((tab) => {
                    const active = tab.key === current;
                    return (
                        <li key={tab.key}>
                            <Link
                                href={tab.href}
                                aria-current={active ? 'page' : undefined}
                                className={cx(
                                    'flex min-h-11 items-center gap-2 border-b-[3px] px-4 text-sm font-semibold transition-colors focus-visible:outline-solid focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary',
                                    active ? 'border-primary text-primary' : 'border-transparent text-(--app-muted-foreground) hover:text-(--app-foreground)',
                                )}
                            >
                                <span aria-hidden="true" className="h-2 w-2 shrink-0 rounded-full" style={{ background: SECTION_ACCENT[tab.key as SrCategory['section']] }} />
                                {tab.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

/** The pages of the area in view, and nothing from the others; the first pill is the area's own summary. */
export function PagePills({ section, current, categories, query }: { section: SrCategory['section']; current: string | null; categories: SrCategory[]; query: SrQuery }) {
    const { sr } = useSituationLabels();
    const accent = SECTION_ACCENT[section];
    const pills = [
        { key: null as string | null, label: sr('briefing.area_summary'), href: section === 'command' ? route('situation-room.index', query) : route('situation-room.area', { section, ...query }) },
        ...pagesOf(section, categories).map((c) => ({ key: c.key as string | null, label: sr(`categories.${c.key}.title`), href: route('situation-room.category', { category: c.key, ...query }) })),
    ];

    return (
        <nav aria-label={sr('briefing.area_pages_title')}>
            <ul className="flex flex-wrap gap-2">
                {pills.map((pill) => {
                    const active = pill.key === current;
                    return (
                        <li key={pill.key ?? 'summary'}>
                            <Link
                                href={pill.href}
                                aria-current={active ? 'page' : undefined}
                                className={cx(
                                    'flex min-h-10 items-center rounded-control border px-3.5 text-sm font-medium transition-colors focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary',
                                    active ? 'border-transparent text-white' : 'border-(--app-border) bg-(--app-surface) text-(--app-foreground) hover:border-(--app-muted-foreground)',
                                )}
                                style={active ? { background: `color-mix(in srgb, ${accent} 78%, black)` } : undefined}
                            >
                                {pill.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

/** A category's chart drawn small, for a card that has room for the shape and not for the detail. */
export function CompactChart({ panel, smallCell, className }: { panel: SrPanel; smallCell: number; className?: string }) {
    const { sr, label } = useSituationLabels();
    const text = useCategoryText();
    if (panel.type === 'kpis' || panel.type === 'table' || panel.type === 'notice') return null;

    const series = panel.data.series.map((s) => ({ key: s.key, label: label(s.label) }));
    const all: SrChartRow[] = panel.data.categories.map((category, i) => {
        const row: SrChartRow = { label: text(category) };
        panel.data.series.forEach((s) => { row[s.key] = s.values[i] ?? null; });
        return row;
    });
    const total = (row: SrChartRow) => series.reduce((sum, s) => sum + Number(row[s.key] ?? 0), 0);
    // A horizontal chart keeps its largest rows; the area's page has the rest.
    const rows = panel.type === 'hbar' || panel.type === 'stacked' ? [...all].sort((a, b) => total(b) - total(a)).slice(0, 5) : all;
    const fewer = sr('ui.fewer_than', { k: smallCell });
    const summary = `${sr(panel.title)}: ${rows.slice(0, 6).map((r) => `${r.label} ${series.map((s) => r[s.key] ?? fewer).join('/')}`).join(', ')}`;

    return (
        <div role="img" aria-label={summary} className={cx('h-44', className)}>
            <SituationChart type={panel.type} rows={rows} series={series} unit={panel.data.unit} suppressedLabel={fewer} dense palette={panel.data.palette} />
        </div>
    );
}

export type Figure = SrKpiItem;

/**
 * An area's headline figures: the ones the overview already computes for it,
 * then the leading figure of each of its pages. A limit that is not set up is
 * the administrator's business and is left out.
 */
export function areaFigures(section: Area, items: SrKpiItem[], briefing: SrBriefing | undefined, categories: SrCategory[], query: SrQuery): Figure[] {
    const figures: Figure[] = [];
    const seen = new Set<string>();
    const push = (figure: Figure) => {
        if (seen.has(figure.key) || seen.has(figure.label) || figure.state === 'not_configured') return;
        seen.add(figure.key);
        seen.add(figure.label);
        figures.push(figure);
    };

    if (section === 'people') {
        const organizations = briefing?.structure.find((item) => item.key === 'organizations');
        if (organizations) push({ ...organizations, definition: null });
    }
    items.filter((item) => HEADLINE_TILES[item.key]?.section === section).forEach((item) => push({ ...item, definition: null }));
    pagesOf(section, categories).forEach((c) => {
        const lead = briefing?.headlines[c.key]?.[0];
        if (lead) push({ ...lead, unit: lead.unit ?? undefined, state: lead.state ?? undefined, definition: null, href: route('situation-room.category', { category: c.key, ...query }) });
    });

    return figures;
}

/**
 * The landing page's way into the room: one card per area with the chart that
 * best shows its shape, its three headline figures, and one link to its page.
 */
export function AreaCards({ categories, items, briefing, loading, query, smallCell }: { categories: SrCategory[]; items: SrKpiItem[]; briefing?: SrBriefing; loading: boolean; query: SrQuery; smallCell: number }) {
    const { sr } = useSituationLabels();
    const areas = AREAS.filter((area) => pagesOf(area, categories).length > 0);

    return (
        <ul className="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-4">
            {areas.map((area) => {
                const accent = SECTION_ACCENT[area];
                const href = route('situation-room.area', { section: area, ...query });
                const chart = briefing?.area_charts?.[area]?.[0];
                const figures = areaFigures(area, items, briefing, categories, query).slice(0, 3);

                return (
                    <li key={area}>
                        <Card className="flex h-full flex-col overflow-hidden p-0">
                            <header className="flex items-center gap-2.5 border-b border-(--app-border) px-4 py-3">
                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-control" style={tinted(accent)}><CategoryIcon name={AREA_ICON[area]} className="h-5 w-5" /></span>
                                <h3 className="min-w-0 flex-1 text-sm font-semibold text-(--app-foreground)">{sr(`sections.${area}`)}</h3>
                                <span className="shrink-0 rounded-full bg-(--app-surface-muted) px-2 py-0.5 text-[11px] font-medium text-(--app-muted-foreground)">{sr('briefing.area_pages', { count: pagesOf(area, categories).length })}</span>
                            </header>
                            <div className="px-4 pt-3">
                                {loading && <Skeleton className="h-44" />}
                                {!loading && chart && (
                                    <>
                                        <p className="mb-1 text-xs font-medium text-(--app-muted-foreground)">{sr(chart.panel.title)}</p>
                                        <CompactChart panel={chart.panel} smallCell={smallCell} />
                                    </>
                                )}
                                {/* A quiet period keeps the card's shape, so the four areas still line up. */}
                                {!loading && !chart && <div className="flex h-44 items-center justify-center rounded-card bg-(--app-surface-muted)"><PanelNotice reason="NO_DATA" /></div>}
                            </div>
                            <dl className="mt-3 flex-1 divide-y divide-(--app-border) border-t border-(--app-border)">
                                {loading && <div className="p-4"><Skeleton className="h-16" /></div>}
                                {!loading && figures.map((figure) => (
                                    <div key={figure.key} className="flex items-baseline justify-between gap-3 px-4 py-2.5">
                                        <dt className="min-w-0 text-sm leading-snug text-(--app-muted-foreground)">{sr(figure.label)}</dt>
                                        <dd className="shrink-0 text-xl font-bold tabular-nums text-(--app-foreground)">{formatKpi(figure, sr)}</dd>
                                    </div>
                                ))}
                            </dl>
                            <Link href={href} className="flex min-h-11 items-center justify-between gap-2 border-t border-(--app-border) px-4 text-sm font-semibold text-primary transition-colors hover:bg-(--app-surface-muted) focus-visible:outline-solid focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary">
                                {sr('briefing.area_open')}
                                <ChevronRight className="h-4 w-4" aria-hidden="true" />
                            </Link>
                        </Card>
                    </li>
                );
            })}
        </ul>
    );
}

/** The area's pages as one plain table: the page, the figure it leads with, and the way in. */
export function AreaPagesTable({ section, categories, briefing, query }: { section: Area; categories: SrCategory[]; briefing?: SrBriefing; query: SrQuery }) {
    const { sr } = useSituationLabels();

    return (
        <Card className="overflow-x-auto p-0">
            <Table>
                <THead>
                    <Tr>
                        <Th>{sr('briefing.col_page')}</Th>
                        <Th>{sr('briefing.col_headline')}</Th>
                        <Th align="right">{sr('briefing.col_value')}</Th>
                        <Th align="right"><span className="sr-only">{sr('ui.open')}</span></Th>
                    </Tr>
                </THead>
                <TBody>
                    {pagesOf(section, categories).map((c) => {
                        const lead = briefing?.headlines[c.key]?.[0];
                        const href = route('situation-room.category', { category: c.key, ...query });
                        return (
                            <Tr key={c.key}>
                                <Td>
                                    <span className="flex items-center gap-2.5 font-medium text-(--app-foreground)">
                                        <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-control" style={tinted(SECTION_ACCENT[section])}><CategoryIcon name={c.icon} className="h-4 w-4" /></span>
                                        {sr(`categories.${c.key}.title`)}
                                    </span>
                                </Td>
                                <Td>{lead ? sr(lead.label) : sr(`categories.${c.key}.description`)}</Td>
                                <Td numeric>{lead ? formatKpi({ value: lead.value, unit: lead.unit ?? undefined }, sr) : '—'}</Td>
                                <Td align="right"><Link href={href} className="inline-flex min-h-9 items-center gap-0.5 font-semibold text-primary hover:underline">{sr('ui.open')}<span aria-hidden="true">›</span></Link></Td>
                            </Tr>
                        );
                    })}
                </TBody>
            </Table>
        </Card>
    );
}
