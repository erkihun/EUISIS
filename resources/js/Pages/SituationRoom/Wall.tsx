import { createContext, useCallback, useContext, useEffect, useRef, useState, type CSSProperties, type ReactNode } from 'react';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import ThemeToggle from '@/Components/ThemeToggle';
import { useDocumentTheme } from '@/hooks/useDocumentTheme';
import { useSystemSettings } from '@/hooks/useSystemSettings';
import type { Theme } from '@/lib/theme';
import { cx } from '@euisis/ui';
import LocalizedUiProvider from '@/Components/ui/LocalizedUiProvider';
import LanguageSwitcher from '@/Components/LanguageSwitcher';
import { AlertTriangle, Building2, CalendarIcon, CheckCircle } from '@/Components/Icons';
import CategoryIcon from '@/Components/SituationRoom/CategoryIcon';
import { useIssues, type Issue } from '@/Components/SituationRoom/Briefing';
import { HEADLINE_TILES, bandOf } from '@/Components/SituationRoom/Overview';
import PanelSkeleton from '@/Components/SituationRoom/PanelSkeleton';
import { useCategoryText } from '@/Components/SituationRoom/Panels';
import SituationChart from '@/Components/SituationRoom/charts/SituationChart';
import type { SrChartRow } from '@/Components/SituationRoom/charts/types';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { formatDateDisplay, formatDateTimeDisplay } from '@/lib/calendar/dateFormat';
import { useCalendarSystem } from '@/lib/calendar/calendarSystem';
import { useBranding } from '@/hooks/useBranding';
import { useChartColors } from '@/hooks/useChartColors';
import { PERIOD_PRESETS } from '@/Components/SituationRoom/SituationFilters';
import type { SrBriefing, SrCategory, SrFilters, SrKpiItem, SrLabels, SrPanel, SrResult, SrScope } from '@/types/situationRoom';

type Section = SrCategory['section'];
type Area = { category: string; section: Section; icon: string; panels: SrPanel[] };
type ChartPanel = Extract<SrPanel, { data: { series: unknown } }>;
type ChartPick = { area: string; panel: ChartPanel };
type Frame = { zoom: number; width: number; height: number };

type Props = {
    labels: SrLabels;
    scope: SrScope;
    filters: SrFilters;
    refresh_seconds: number;
    rotation_seconds: number;
    privacy: { small_cell: number };
    result?: SrResult<{ screens: Area[]; has_errors: boolean }>;
    briefing?: SrBriefing;
};

/** The board is designed at this size and scaled as a whole to the display it is on. */
const DESIGN = { width: 1920, height: 1080 };
/** Below this the scaled type is too small to read, so the board becomes an ordinary scrolling page. */
const FRAME_MIN = { width: 1700, height: 900 };
/** The lanes of the board, left to right, after the command lane. */
const LANES: Section[] = ['people', 'public_voice', 'operations', 'governance'];
/** The city-wide figures across the top, in reading order. */
const HEADLINES = ['headcount', 'vacancy_rate', 'complaints_received', 'tip_offs_received', 'average_rating', 'reporting_rate', 'in_field_now', 'actions_open'];
type Palette = {
    /** One colour per area of the room. */
    ACCENT: Record<Section, string>;
    /** The colours a chart may use after its lane's own. */
    SERIES: string[];
    CHART_TONE: { axisText: string; grid: string };
    BAND: Record<'good' | 'watch' | 'poor', string>;
};
/** Bright colours for the dark board, deeper ones of the same hues for the light board, where they sit on white. */
const PALETTES: Record<Theme, Palette> = {
    dark: {
        ACCENT: { command: '#60a5fa', people: '#2dd4bf', public_voice: '#fbbf24', operations: '#a78bfa', governance: '#fb7185' },
        SERIES: ['#60a5fa', '#fbbf24', '#f472b6', '#34d399', '#a78bfa', '#fb923c', '#22d3ee', '#fb7185'],
        CHART_TONE: { axisText: '#aab6dc', grid: 'rgba(255,255,255,0.09)' },
        BAND: { good: '#34d399', watch: '#fbbf24', poor: '#fb7185' },
    },
    light: {
        ACCENT: { command: '#2563eb', people: '#0d9488', public_voice: '#d97706', operations: '#7c3aed', governance: '#e11d48' },
        SERIES: ['#2563eb', '#d97706', '#db2777', '#059669', '#7c3aed', '#ea580c', '#0891b2', '#e11d48'],
        CHART_TONE: { axisText: '#44516f', grid: 'rgba(15,27,61,0.1)' },
        BAND: { good: '#059669', watch: '#d97706', poor: '#e11d48' },
    },
};
const WallPalette = createContext<Palette>(PALETTES.dark);
/** An area tile and the room one chart needs, in design pixels. */
const TILE_HEIGHT = 88;
const CHART_HEIGHT = 170;
const GAP = 10;
/** Everything on the board that is not lane content: header, headline strip, lane title, footer and padding. */
const BOARD_CHROME = 300;
/** Rows a horizontal chart can carry in a lane slot. */
const SLOT_ROWS = 6;
/** Rows a horizontal chart can carry on the large stage in the middle of the board. */
const STAGE_ROWS = 8;
/** Lines the status card has room for before it says how many more there are. */
const STATUS_LINES = 3;
const CONTROLS_IDLE_MS = 4000;

/** A control on the header. */
const wallControl = 'inline-flex h-9 min-w-9 items-center justify-center gap-1.5 rounded-full border border-(--wall-ink)/15 bg-(--wall-ink)/5 px-3 text-sm font-medium text-(--wall-ink) transition-colors hover:bg-(--wall-ink)/15 focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-(--wall-ink)';

// A figure that says "not configured" is about the system, not the city: it has no place on a wall.
const kpisOf = (area: Area): SrKpiItem[] => area.panels.flatMap((panel) => (panel.type === 'kpis' ? panel.data.items : [])).filter((item) => item.state !== 'not_configured');

const isChart = (panel: SrPanel): panel is ChartPanel => panel.type !== 'kpis' && panel.type !== 'table' && panel.type !== 'notice';

/** A chart worth a slot: it has a value above zero, or one withheld by the small-group rule. */
const hasData = (panel: ChartPanel): boolean => panel.data.series.some((s) => s.values.some((value) => value === null || value > 0));

const chartsOf = (areas: Area[]): ChartPick[] => areas.flatMap((area) => area.panels.filter(isChart).filter(hasData).map((panel) => ({ area: area.category, panel })));

/** A soft wash of an accent, for chips and icon plates on the dark surface. */
const wash = (accent: string, strength = 18): CSSProperties => ({ color: accent, background: `color-mix(in srgb, ${accent} ${strength}%, transparent)` });

/**
 * Wall Mode: one board for an operations room, with nothing to scroll and no
 * screens to wait for. Reading order is fixed and every figure stays where it is:
 *
 *   - across the top, the city-wide headline figures;
 *   - the command lane: what needs attention, how the public was answered and
 *     this period against the last;
 *   - one lane per area of the room (people, community voice, operations,
 *     governance), each in its own colour. Full-width area tiles line up at
 *     the top of each lane, with its charts below them.
 *
 * Only the chart slots turn, each through the charts of its own lane, so a figure
 * of one area never appears under another. The wall keeps its own dark surface
 * whatever theme the app is in. No names (the server leaves out every table and
 * every panel that names a person) and nothing about how the system is set up.
 * Space pauses the charts, the arrow keys step them.
 */
export default function SituationRoomWall(props: Props) {
    const theme = useDocumentTheme();

    return (
        <LocalizedUiProvider>
            <WallPalette.Provider value={PALETTES[theme]}>
                <WallBody {...props} />
            </WallPalette.Provider>
        </LocalizedUiProvider>
    );
}

function WallBody({ scope, filters, refresh_seconds, rotation_seconds, privacy, result, briefing }: Props) {
    const { ACCENT } = useContext(WallPalette);
    const { sr, label, locale } = useSituationLabels();
    const system = useCalendarSystem();
    const frame = useFrame();
    const fixed = frame !== null;
    const { fullscreen, idle } = useFullscreenIdle();
    const { brandName, logoUrl } = useBranding();
    const [turn, setTurn] = useState(0);
    const [paused, setPaused] = useState(false);

    const areas = result?.payload.screens ?? [];
    const overview = areas.find((area) => area.category === 'overview');
    const overviewItems = overview ? kpisOf(overview) : [];
    const headlines = HEADLINES.flatMap((key) => overviewItems.filter((item) => item.key === key));
    const issues = useIssues({ items: overviewItems, briefing, query: {}, categories: [] });
    const commandCharts = chartsOf(areas.filter((area) => area.section === 'command'));
    const lanes = LANES
        .map((section) => {
            const own = areas.filter((area) => area.section === section);
            return { section, areas: own.filter((area) => kpisOf(area).length > 0), charts: chartsOf(own) };
        })
        .filter((lane) => lane.areas.length > 0 || lane.charts.length > 0);
    // On the board each area of the room has one large chart in the middle, turning through its own charts.
    const stage = stageSlots(lanes);
    const turning = commandCharts.length > 1 || (fixed ? stage.some((slot) => slot.picks.length > 1) : lanes.some((lane) => lane.charts.length > slotsFor(lane.areas.length, lane.charts.length, frame)));
    const step = useCallback((by: number) => setTurn((t) => Math.max(0, t + by)), []);

    // Restarted by every step, so a chart always gets its full time and the progress line stays true.
    useEffect(() => {
        if (paused || !turning) return undefined;
        const timer = window.setTimeout(() => step(1), rotation_seconds * 1000);
        return () => window.clearTimeout(timer);
    }, [paused, turn, turning, rotation_seconds, step]);

    useEffect(() => {
        const timer = window.setInterval(() => router.reload({ only: ['result', 'briefing'] }), refresh_seconds * 1000);
        return () => window.clearInterval(timer);
    }, [refresh_seconds]);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (event.target instanceof HTMLElement && ['INPUT', 'SELECT', 'TEXTAREA', 'BUTTON', 'A'].includes(event.target.tagName)) return;
            if (event.key === ' ') { event.preventDefault(); setPaused((p) => !p); }
            if (event.key === 'ArrowRight') step(1);
            if (event.key === 'ArrowLeft') step(-1);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [step]);

    const scopeName = scope.breadcrumb.length > 0 ? label(scope.breadcrumb[scope.breadcrumb.length - 1].label) : sr(scope.unrestricted ? 'ui.scope_all' : 'ui.scope_mine');
    const setPeriod = (preset: string) => {
        const query = Object.fromEntries(new URLSearchParams(window.location.search));
        delete query.from;
        delete query.to;
        router.get(route('situation-room.wall'), { ...query, period: preset });
    };

    return (
        <div
            className={cx('sr-wall flex flex-col', fixed ? 'overflow-hidden' : 'min-h-dvh', idle && 'cursor-none')}
            style={frame ? { zoom: frame.zoom, width: frame.width, height: frame.height } : undefined}
        >
            <Head title={sr('wall.title')} />

            <header className="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-2 border-b border-(--wall-ink)/10 bg-(--wall-ink)/[0.04] px-5 py-2.5">
                {logoUrl && <img src={logoUrl} alt="" className="h-11 w-11 shrink-0 rounded-card bg-white object-contain p-1" />}
                <div className="min-w-0">
                    <p className="truncate text-[11px] font-semibold uppercase leading-tight tracking-[0.18em] text-(--app-muted-foreground)">{brandName}</p>
                    <h1 className="truncate sr-wall-title bg-clip-text text-2xl font-extrabold leading-tight tracking-tight text-transparent">{sr('title')}</h1>
                </div>
                <p className="ml-2 flex min-w-0 items-center gap-2 rounded-full border border-(--wall-ink)/10 bg-(--wall-ink)/5 px-3.5 py-1.5 text-sm font-semibold"><Building2 className="h-4 w-4 shrink-0 text-(--wall-icon)" aria-hidden="true" /><span className="truncate">{scopeName}</span></p>
                <p className="flex items-center gap-2 rounded-full border border-(--wall-ink)/10 bg-(--wall-ink)/5 px-3.5 py-1.5 text-sm font-semibold tabular-nums"><CalendarIcon className="h-4 w-4 shrink-0 text-(--wall-icon)" aria-hidden="true" />{formatDateDisplay(filters.period.from, system, locale)} – {formatDateDisplay(filters.period.to, system, locale)}</p>
                <span role="group" aria-label={sr('ui.period')} className="inline-flex items-center gap-0.5 rounded-full border border-(--wall-ink)/10 bg-(--wall-ink)/5 p-1 text-xs font-semibold">
                    {PERIOD_PRESETS.filter((preset) => preset !== 'custom').map((preset) => (
                        <button
                            key={preset}
                            type="button"
                            onClick={() => setPeriod(preset)}
                            aria-pressed={filters.period.preset === preset}
                            className={cx('rounded-full px-3 py-1 transition-colors focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-(--wall-ink)', filters.period.preset === preset ? 'bg-sky-400 text-slate-950 shadow-[0_0_18px_rgba(56,189,248,0.55)]' : 'text-(--wall-ink)/75 hover:bg-(--wall-ink)/10')}
                        >
                            {sr(`ui.periods.${preset}`)}
                        </button>
                    ))}
                </span>
                <span className="flex-1" />
                <Clock />
                <div className={cx('flex max-w-full flex-wrap items-center gap-1.5 transition-opacity duration-300 focus-within:opacity-100', idle && 'opacity-0')}>
                    {turning && (
                        <div className="flex items-center gap-1.5" role="group" aria-label={sr('wall.rotation_active')}>
                            <WallButton label={sr('wall.previous')} onClick={() => step(-1)}><Glyph d="M15 6l-6 6 6 6" /></WallButton>
                            <WallButton label={sr(paused ? 'wall.resume' : 'wall.pause')} onClick={() => setPaused((p) => !p)} pressed={paused}>
                                {paused ? <Glyph d="M8 5v14l11-7z" /> : <Glyph d="M9 5v14M15 5v14" />}
                            </WallButton>
                            <WallButton label={sr('wall.next')} onClick={() => step(1)}><Glyph d="M9 6l6 6-6 6" /></WallButton>
                        </div>
                    )}
                    <WallButton label={sr(fullscreen ? 'wall.exit_fullscreen' : 'wall.fullscreen')} onClick={toggleFullscreen} pressed={fullscreen}>
                        <Glyph d={fullscreen ? 'M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5' : 'M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5'} />
                    </WallButton>
                    <span className="flex items-center rounded-full border border-(--wall-ink)/15 bg-(--wall-ink)/5 px-1"><LanguageSwitcher variant="toolbar" /></span>
                    <WallTheme />
                    <Link href={route('situation-room.index')} className={wallControl}>{sr('wall.exit')}</Link>
                </div>
            </header>

            <main id="main-content" className="flex min-h-0 flex-1 flex-col gap-3 p-3">
                <Deferred data="result" fallback={<PanelSkeleton label={sr('ui.loading')} />}>
                    {areas.length === 0
                        ? <p className="p-6 text-lg text-(--app-muted-foreground)">{sr('wall.nothing')}</p>
                        : (
                            <>
                                {headlines.length > 0 && (
                                    <ul
                                        aria-label={sr('sections.command')}
                                        className={cx('grid shrink-0 gap-3', !fixed && 'grid-cols-2 md:grid-cols-4')}
                                        style={fixed ? { gridTemplateColumns: `repeat(${headlines.length}, minmax(0, 1fr))` } : undefined}
                                    >
                                        {headlines.map((item) => <HeadlineTile key={item.key} item={item} />)}
                                    </ul>
                                )}

                                {fixed ? (
                                    <div className="grid min-h-0 flex-1 gap-3" style={{ gridTemplateColumns: '360px minmax(0, 1fr) 420px' }}>
                                        <Lane title={sr('sections.command')} accent={ACCENT.command} icon="RadarIcon">
                                            <StatusCard issues={issues} loading={!briefing} fixed={fixed} />
                                            {briefing && briefing.scorecard.response.length > 0 && <ResponseCard briefing={briefing} />}
                                            {briefing && briefing.comparison.length > 0 && <ComparisonCard rows={briefing.comparison} />}
                                            {commandCharts.length > 0 && <ChartSlot picks={commandCharts} turn={turn} accent={ACCENT.command} smallCell={privacy.small_cell} fixed={fixed} />}
                                        </Lane>

                                        <div
                                            className="grid min-h-0 min-w-0 gap-3"
                                            style={{ gridTemplateColumns: stage.length > 1 ? 'repeat(2, minmax(0, 1fr))' : 'minmax(0, 1fr)', gridTemplateRows: `repeat(${Math.max(1, Math.ceil(stage.length / 2))}, minmax(0, 1fr))` }}
                                        >
                                            {stage.map((slot, i) => (
                                                <div key={slot.key} className={cx('flex min-h-0 min-w-0', stage.length % 2 === 1 && i === stage.length - 1 && stage.length > 1 && 'col-span-2')}>
                                                    <ChartSlot picks={slot.picks} turn={turn} accent={ACCENT[slot.section]} smallCell={privacy.small_cell} fixed big section={sr(`sections.${slot.section}`)} />
                                                </div>
                                            ))}
                                        </div>

                                        <aside className="flex min-h-0 min-w-0 flex-col gap-2 overflow-hidden">
                                            {lanes.filter((lane) => lane.areas.length > 0).map((lane) => (
                                                <section key={lane.section} className="shrink-0">
                                                    <h2 className="mb-1.5 flex h-7 items-center gap-2 rounded-[10px] px-2.5 text-[13px] font-bold leading-none" style={wash(ACCENT[lane.section], 14)}>
                                                        <CategoryIcon name={lane.areas[0]?.icon ?? 'LayoutDashboard'} className="h-3.5 w-3.5 shrink-0" />
                                                        <span className="min-w-0 flex-1 truncate text-(--wall-ink)">{sr(`sections.${lane.section}`)}</span>
                                                        <span className="shrink-0 text-[11px] font-semibold">{sr('wall.coverage', { count: lane.areas.length })}</span>
                                                    </h2>
                                                    <ul className="grid grid-cols-2 gap-1.5">
                                                        {lane.areas.map((area) => <MiniTile key={area.category} area={area} accent={ACCENT[lane.section]} />)}
                                                    </ul>
                                                </section>
                                            ))}
                                        </aside>
                                    </div>
                                ) : (
                                    <div
                                        className={cx('grid min-h-0 flex-1 gap-3', !fixed && 'md:grid-cols-2 xl:grid-cols-3')}
                                        style={fixed ? { gridTemplateColumns: `minmax(0, 1.1fr) repeat(${lanes.length}, minmax(0, 1fr))` } : undefined}
                                    >
                                        <Lane title={sr('sections.command')} accent={ACCENT.command} icon="RadarIcon">
                                            <StatusCard issues={issues} loading={!briefing} fixed={fixed} />
                                            {briefing && briefing.scorecard.response.length > 0 && <ResponseCard briefing={briefing} />}
                                            {briefing && briefing.comparison.length > 0 && <ComparisonCard rows={briefing.comparison} />}
                                            {commandCharts.length > 0 && <ChartSlot picks={commandCharts} turn={turn} accent={ACCENT.command} smallCell={privacy.small_cell} fixed={fixed} />}
                                        </Lane>

                                        {lanes.map((lane) => {
                                            const accent = ACCENT[lane.section];
                                                const slots = slotsFor(lane.areas.length, lane.charts.length, frame);

                                            return (
                                                <Lane key={lane.section} title={sr(`sections.${lane.section}`)} accent={accent} icon={lane.areas[0]?.icon} note={sr('wall.coverage', { count: lane.areas.length })}>
                                                    <ul className="grid shrink-0 grid-cols-1 gap-2.5">
                                                        {lane.areas.map((area, i) => <AreaTile key={area.category} area={area} accent={accent} expanded={lane.areas.length % 2 === 1 && i === lane.areas.length - 1} fixed={fixed} />)}
                                                    </ul>
                                                    {Array.from({ length: slots }, (_, slot) => (
                                                        <ChartSlot
                                                            key={slot}
                                                            picks={lane.charts.filter((_pick, i) => i % slots === slot)}
                                                            turn={turn}
                                                            accent={accent}
                                                            smallCell={privacy.small_cell}
                                                            fixed={fixed}
                                                        />
                                                    ))}
                                                </Lane>
                                            );
                                        })}
                                    </div>
                                )}
                            </>
                        )}
                </Deferred>
            </main>

            {result && (
                <footer className="relative flex shrink-0 flex-wrap items-center gap-x-5 gap-y-1 border-t border-(--wall-ink)/10 bg-(--wall-ink)/[0.04] px-5 py-2 text-xs text-(--app-muted-foreground)">
                    {turning && (
                        <span
                            key={`${turn}:${paused}`}
                            aria-hidden="true"
                            className={cx('absolute inset-x-0 top-0 h-0.5 origin-left bg-linear-to-r from-sky-400 via-teal-300 to-violet-400', !paused && 'sr-wall-progress')}
                            style={{ animationDuration: `${rotation_seconds}s` }}
                        />
                    )}
                    <p className="flex items-center gap-2 font-bold uppercase tracking-[0.16em] text-emerald-300">
                        <span aria-hidden="true" className={cx('h-2 w-2 rounded-full bg-current', !paused && 'sr-wall-pulse')} />
                        {sr('wall.live')}
                    </p>
                    {turning && <p className="font-medium text-(--app-foreground)">{paused ? sr('wall.rotation_paused') : sr('wall.rotation_interval', { seconds: rotation_seconds })}</p>}
                    {result.payload.has_errors && <p role="status" className="flex items-center gap-1.5 font-medium text-amber-300"><AlertTriangle className="h-3.5 w-3.5" aria-hidden="true" />{sr('wall.partial_data')}</p>}
                    <p className="ml-auto">{sr('ui.computed_at', { time: formatDateTimeDisplay(result.generated_at, system, locale) })} · {sr('wall.refreshes', { minutes: Math.max(1, Math.round(refresh_seconds / 60)) })} · {sr('wall.aggregates_only')}</p>
                </footer>
            )}
        </div>
    );
}

/**
 * How many chart slots a lane has room for below its area tiles. On the fixed
 * board that is what the height left over allows; on a scrolling page two.
 */
/** Places on the large stage in the middle of the board. */
const STAGE_SLOTS = 4;

/**
 * The charts of the stage, one place per area of the room that has any. When
 * fewer areas have charts than the stage has places, an area with several
 * charts takes a second place and shares its charts between the two, so the
 * stage is full whenever there are charts enough to fill it.
 */
function stageSlots(lanes: { section: Section; charts: ChartPick[] }[]): { key: string; section: Section; picks: ChartPick[] }[] {
    const slots = lanes.filter((lane) => lane.charts.length > 0).map((lane) => ({ key: lane.section as string, section: lane.section, picks: lane.charts }));

    while (slots.length > 0 && slots.length < STAGE_SLOTS) {
        // The area holding the fewest places goes first, so two areas end with two places each; among equals, the one with more charts.
        const held = (section: Section) => slots.filter((slot) => slot.section === section).length;
        const widest = slots.filter((slot) => slot.picks.length > 1)
            .sort((a, b) => held(a.section) - held(b.section) || b.picks.length - a.picks.length)[0];
        if (!widest) break;
        const at = slots.indexOf(widest);
        slots.splice(at, 1,
            { ...widest, picks: widest.picks.filter((_pick, i) => i % 2 === 0) },
            { ...widest, picks: widest.picks.filter((_pick, i) => i % 2 === 1) },
        );
    }

    return slots.map((slot, i) => ({ ...slot, key: `${slot.section}-${i}` }));
}

function slotsFor(areaCount: number, chartCount: number, frame: Frame | null): number {
    if (chartCount === 0) return 0;
    if (!frame) return Math.min(2, chartCount);
    const left = frame.height - BOARD_CHROME - areaCount * (TILE_HEIGHT + GAP) - (areaCount % 2 === 1 ? 44 : 0);

    return Math.max(1, Math.min(2, chartCount, Math.floor((left + GAP) / (CHART_HEIGHT + GAP))));
}

/** One area of the room: a titled column in its own colour that holds only what belongs to it. */
function Lane({ title, accent, icon, note, children }: { title: string; accent: string; icon?: string; note?: string; children: ReactNode }) {
    return (
        <section className="sr-wall-lane flex min-h-0 min-w-0 flex-col gap-2.5" style={{ '--lane-accent': accent } as CSSProperties}>
            <header
                className="flex h-11 shrink-0 items-center gap-2.5 rounded-[14px] border px-3"
                style={{ borderColor: `color-mix(in srgb, ${accent} 35%, transparent)`, background: `color-mix(in srgb, ${accent} 12%, var(--wall-card))` }}
            >
                <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg" style={wash(accent)}><CategoryIcon name={icon ?? 'LayoutDashboard'} className="h-4 w-4" /></span>
                <h2 className="min-w-0 flex-1 text-[16px] font-bold leading-snug text-(--wall-ink)">{title}</h2>
                {note && <p className="shrink-0 rounded-full bg-(--wall-chip) px-2.5 py-0.5 text-xs font-semibold" style={{ color: accent }}>{note}</p>}
            </header>
            {children}
        </section>
    );
}

/** A ring that fills to a share of 100, with whatever it is given at its centre. */
function Ring({ share, color, size, stroke = 7, children }: { share: number | null; color: string; size: number; stroke?: number; children?: ReactNode }) {
    const radius = (size - stroke) / 2;
    const length = 2 * Math.PI * radius;
    const filled = Math.min(100, Math.max(0, share ?? 0)) / 100;

    return (
        <span className="relative inline-flex shrink-0 items-center justify-center" style={{ width: size, height: size }}>
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} className="-rotate-90" aria-hidden="true">
                <circle cx={size / 2} cy={size / 2} r={radius} fill="none" stroke="currentColor" className="text-(--wall-ink)/10" strokeWidth={stroke} />
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={radius}
                    fill="none"
                    stroke={color}
                    strokeWidth={stroke}
                    strokeLinecap="round"
                    strokeDasharray={length}
                    strokeDashoffset={length * (1 - filled)}
                    className="sr-wall-ring"
                    style={{ '--ring-length': length, filter: `drop-shadow(0 0 5px ${color})` } as CSSProperties}
                />
            </svg>
            <span className="absolute inset-0 flex items-center justify-center">{children}</span>
        </span>
    );
}

/** Counts a figure up to its value when it first appears or changes. */
function useCountUp(target: number | null): number | null {
    const [shown, setShown] = useState(target);

    useEffect(() => {
        if (target === null || target === 0 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            setShown(target);
            return undefined;
        }
        const started = performance.now();
        const whole = Number.isInteger(target);
        let frame = 0;
        const tick = (now: number) => {
            const progress = Math.min(1, (now - started) / 900);
            const value = target * (1 - (1 - progress) ** 3);
            setShown(progress === 1 ? target : whole ? Math.round(value) : Math.round(value * 10) / 10);
            if (progress < 1) frame = requestAnimationFrame(tick);
        };
        frame = requestAnimationFrame(tick);
        return () => cancelAnimationFrame(frame);
    }, [target]);

    return shown;
}

/** A figure for a narrow cell: the number, and its unit as a small suffix beside it. */
function figureParts(item: Pick<SrKpiItem, 'value' | 'unit'>, sr: (key: string) => string): { value: string; suffix: string } {
    if (item.value === null) return { value: '—', suffix: '' };
    const number = Number(item.value);
    const value = Math.abs(number) >= 100000
        ? number.toLocaleString(undefined, { notation: 'compact', maximumFractionDigits: 1 })
        : number.toLocaleString(undefined, { maximumFractionDigits: 1 });
    const suffix: Record<string, string> = { '%': '%', '/5': '/5', days: sr('ui.unit_days'), h: sr('ui.unit_hours'), ETB: sr('ui.unit_birr') };

    return { value, suffix: suffix[item.unit ?? ''] ?? '' };
}

/** A city-wide figure on the strip across the top, in the colour of the area it comes from. */
function HeadlineTile({ item }: { item: SrKpiItem }) {
    const { ACCENT, BAND } = useContext(WallPalette);
    const { sr } = useSituationLabels();
    const meta = HEADLINE_TILES[item.key];
    const accent = item.state === 'attention' ? BAND.poor : ACCENT[meta?.section ?? 'command'];
    const counted = useCountUp(item.value);
    const { value, suffix } = figureParts({ value: counted, unit: item.unit }, sr);
    const change = item.previous !== undefined && item.value !== null ? item.value - item.previous : null;
    const share = item.value === null ? null : item.unit === '%' ? item.value : item.unit === '/5' ? item.value * 20 : null;

    return (
        <li className="sr-wall-card relative flex h-[124px] min-w-0 flex-col justify-between overflow-hidden p-3.5" title={item.definition ? sr(item.definition) : undefined}>
            <span aria-hidden="true" className="absolute inset-x-0 top-0 h-[3px]" style={{ background: `linear-gradient(90deg, ${accent}, transparent)` }} />
            <div className="relative flex items-center gap-2">
                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg" style={wash(accent, 22)}><CategoryIcon name={meta?.icon ?? 'LayoutDashboard'} className="h-[18px] w-[18px]" /></span>
                <p className="min-w-0 flex-1 text-[14px] font-medium leading-snug text-(--app-muted-foreground)">{sr(item.label)}</p>
            </div>
            <div className="relative flex items-end justify-between gap-2">
                <div className="min-w-0">
                    <p className="whitespace-nowrap text-[38px] font-bold leading-none tracking-tight tabular-nums text-(--wall-ink)">
                        {value}{suffix && <span className="ml-1 text-xl font-bold" style={{ color: accent }}>{suffix}</span>}
                    </p>
                    {change !== null && (
                        <p className="mt-1.5 truncate text-xs font-semibold" style={{ color: change === 0 ? 'var(--app-muted-foreground)' : accent }}>
                            {change === 0 ? sr('briefing.no_change') : sr('briefing.change_vs_previous', { change: `${change > 0 ? '▲ +' : '▼ '}${change.toLocaleString()}` })}
                        </p>
                    )}
                </div>
                {share !== null
                    ? <Ring share={share} color={accent} size={42} stroke={5} />
                    : null}
            </div>
        </li>
    );
}

/**
 * One area and its leading figures. An area with something recorded is lit in its
 * lane's colour; a zero is drawn quietly, so what has happened stands out.
 */
function AreaTile({ area, accent, expanded, fixed }: { area: Area; accent: string; expanded: boolean; fixed: boolean }) {
    const { BAND } = useContext(WallPalette);
    const { sr } = useSituationLabels();
    const items = kpisOf(area).slice(0, expanded ? 4 : 2);
    const attention = items.some((item) => item.state === 'attention');
    const active = items.some((item) => item.value !== null && item.value !== 0);
    const edge = attention ? BAND.poor : accent;

    return (
        <li
            className={cx('sr-wall-card sr-wall-area relative min-w-0 px-3 py-2', fixed && (items.length > 2 ? 'h-[132px]' : 'h-[88px]'))}
            style={active ? { borderColor: `color-mix(in srgb, ${edge} 45%, transparent)`, background: `color-mix(in srgb, ${edge} 7%, var(--wall-card))` } : undefined}
        >
            <h3 className="flex items-center gap-2 text-[13px] font-semibold leading-[20px]" style={{ color: active ? edge : 'var(--app-muted-foreground)' }}>
                <CategoryIcon name={area.icon ?? 'LayoutDashboard'} className="h-4 w-4 shrink-0" />
                <span>{sr(`categories.${area.category}.title`)}</span>
                {active && <span aria-hidden="true" className="ml-auto h-1.5 w-1.5 shrink-0 rounded-full bg-current" />}
            </h3>
            <ul className="mt-2 grid grid-cols-2 gap-x-4 gap-y-2">
                {items.map((item) => {
                    const { value, suffix } = figureParts(item, sr);
                    const quiet = item.value === null || item.value === 0;

                    return (
                        <li key={item.key} className="flex min-w-0 items-center gap-2" title={sr(item.label)}>
                            <p className={cx('shrink-0 whitespace-nowrap text-[26px] leading-[28px] tabular-nums', quiet ? 'font-medium text-(--app-muted-foreground)' : 'font-bold text-(--wall-ink)', item.state === 'attention' && 'text-rose-300')}>
                                {value}{suffix && <span className="ml-0.5 text-xs font-bold opacity-70">{suffix}</span>}
                            </p>
                            <p className="text-[12px] leading-[16px] text-(--app-muted-foreground)">{sr(item.label)}</p>
                        </li>
                    );
                })}
            </ul>
        </li>
    );
}

/** One area on the board's side rail: its name and its leading figure, lit when something is recorded. */
function MiniTile({ area, accent }: { area: Area; accent: string }) {
    const { BAND } = useContext(WallPalette);
    const { sr } = useSituationLabels();
    const item = kpisOf(area)[0];
    if (!item) return null;
    const { value, suffix } = figureParts(item, sr);
    const quiet = item.value === null || item.value === 0;
    const edge = item.state === 'attention' ? BAND.poor : accent;

    return (
        <li
            className="sr-wall-card flex h-[46px] min-w-0 items-center gap-2 px-2.5"
            style={quiet ? undefined : { borderColor: `color-mix(in srgb, ${edge} 45%, transparent)`, background: `color-mix(in srgb, ${edge} 8%, var(--wall-card))` }}
            title={`${sr(`categories.${area.category}.title`)}: ${sr(item.label)}`}
        >
            <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md" style={quiet ? { color: 'var(--app-muted-foreground)', background: 'color-mix(in srgb, var(--wall-ink) 5%, transparent)' } : wash(edge)}>
                <CategoryIcon name={area.icon ?? 'LayoutDashboard'} className="h-3.5 w-3.5" />
            </span>
            <span className="min-w-0 flex-1">
                <span className={cx('block truncate text-[12px] font-semibold leading-[15px]', quiet ? 'text-(--app-muted-foreground)' : 'text-(--wall-ink)')}>{sr(`categories.${area.category}.title`)}</span>
                <span className="block truncate text-[10.5px] leading-[13px] text-(--app-muted-foreground)">{sr(item.label)}</span>
            </span>
            <span className={cx('shrink-0 whitespace-nowrap text-[19px] leading-none tabular-nums', quiet ? 'font-medium text-(--app-muted-foreground)' : 'font-bold')} style={quiet ? undefined : { color: edge }}>
                {value}{suffix && <span className="ml-0.5 text-[10px] font-bold opacity-70">{suffix}</span>}
            </span>
        </li>
    );
}

/** A chart slot of one lane. It turns through that lane's charts only, and names the area each belongs to. */
function ChartSlot({ picks, turn, accent, smallCell, fixed, big = false, section }: { picks: ChartPick[]; turn: number; accent: string; smallCell: number; fixed: boolean; big?: boolean; section?: string }) {
    const { SERIES, CHART_TONE } = useContext(WallPalette);
    const { sr, label } = useSituationLabels();
    const text = useCategoryText();
    const chartColors = useChartColors();
    const chartRef = useRef<HTMLDivElement>(null);
    const [chartHeight, setChartHeight] = useState(180);
    useEffect(() => {
        const element = chartRef.current;
        if (!element) return;
        const observer = new ResizeObserver(([entry]) => setChartHeight(entry.contentRect.height));
        observer.observe(element);
        return () => observer.disconnect();
    }, []);
    if (picks.length === 0) return null;

    const position = turn % picks.length;
    const { area, panel } = picks[position];
    const series = panel.data.series.map((s) => ({ key: s.key, label: label(s.label) }));
    const rows: SrChartRow[] = panel.data.categories.map((category, i) => {
        const row: SrChartRow = { label: text(category) };
        panel.data.series.forEach((s) => { row[s.key] = s.values[i] ?? null; });
        return row;
    });
    // A figure withheld as "fewer than k" is still something recorded: it ranks above a true zero.
    const total = (row: SrChartRow) => series.reduce((sum, s) => sum + (row[s.key] === null ? 0.5 : Number(row[s.key] ?? 0)), 0);
    const horizontal = panel.type === 'hbar' || panel.type === 'stacked';
    const stackedBars = panel.type === 'stacked';
    const rowHeight = big ? 44 + (stackedBars ? 20 : series.length * 20) : 42;
    const rowLimit = Math.max(1, Math.min(big ? STAGE_ROWS : SLOT_ROWS, Math.floor((chartHeight - (series.length > 1 ? (big ? 44 : 36) : 0)) / rowHeight)));
    const long = horizontal && rows.length > rowLimit;
    const shown = long ? [...rows].sort((a, b) => total(b) - total(a)).slice(0, rowLimit) : rows;
    const fewer = sr('ui.fewer_than', { k: smallCell });
    const summary = `${sr(panel.title)}: ${shown.slice(0, 6).map((r) => `${r.label} ${series.map((s) => r[s.key] ?? fewer).join('/')}`).join(', ')}`;
    const tone = { ...CHART_TONE, series: [accent, ...SERIES.filter((color) => color !== accent)] };

    return (
        <div
            className={cx('sr-wall-card flex min-w-0 flex-col', big ? 'p-5' : 'p-3', fixed ? 'min-h-0 flex-1' : 'h-80')}
            style={big ? { borderColor: `color-mix(in srgb, ${accent} 40%, transparent)`, background: `linear-gradient(180deg, color-mix(in srgb, ${accent} 9%, var(--wall-card)), var(--wall-card-deep))` } : undefined}
        >
            <header className="flex shrink-0 items-center gap-2">
                <div className="min-w-0 flex-1">
                    {big && section && <p className="mb-1 truncate text-[12px] font-bold uppercase leading-none tracking-[0.14em]" style={{ color: accent }}>{section}</p>}
                    <h3 className={cx('truncate font-bold leading-snug text-(--wall-ink)', big ? 'text-[24px]' : 'text-[15px]')} title={panel.description ? sr(panel.description) : undefined}>{sr(panel.title)}</h3>
                    <p className={cx('truncate font-semibold leading-tight', big ? 'text-[15px] text-(--app-muted-foreground)' : 'text-xs')} style={big ? undefined : { color: accent }}>{sr(`categories.${area}.title`)}</p>
                </div>
                {picks.length > 1 && (
                    <p aria-label={`${position + 1} / ${picks.length}`} className="flex shrink-0 items-center gap-1">
                        {picks.map((pick, i) => <span key={pick.panel.key} aria-hidden="true" className={cx('h-1.5 rounded-full transition-all', i === position ? 'w-4' : 'w-1.5 bg-(--wall-ink)/20')} style={i === position ? { background: accent } : undefined} />)}
                    </p>
                )}
            </header>
            <div ref={chartRef} role="img" aria-label={summary} className={cx('min-h-0 flex-1 overflow-hidden', big ? 'mt-4' : 'mt-2')}>
                {horizontal
                    ? <WallBars big={big} rows={shown} series={series} colors={panel.data.palette === 'diverging' ? chartColors.diverging : tone.series} stacked={panel.type === 'stacked'} suppressedLabel={fewer} unit={panel.data.unit} />
                    : <SituationChart type={panel.type} rows={shown} series={series} unit={panel.data.unit} suppressedLabel={fewer} dense={!big} wall={big} tone={tone} palette={panel.data.palette} />}
            </div>
            {long && <p className={cx('shrink-0 leading-tight text-(--app-muted-foreground)', big ? 'mt-1 text-[13px]' : 'text-[11px]')}>{sr('ui.top_rows', { shown: shown.length, total: rows.length })}</p>}
        </div>
    );
}

/** Labels sit above the bars so long organization names do not collide on a narrow axis. */
function WallBars({ rows, series, colors, stacked, suppressedLabel, unit, big = false }: {
    big?: boolean;
    rows: SrChartRow[];
    series: Array<{ key: string; label: string }>;
    colors: string[];
    stacked: boolean;
    suppressedLabel: string;
    unit: string | null;
}) {
    const valueOf = (row: SrChartRow, key: string) => Number(row[key] ?? 0);
    const max = Math.max(1, ...rows.map((row) => stacked
        ? series.reduce((sum, s) => sum + valueOf(row, s.key), 0)
        : Math.max(...series.map((s) => valueOf(row, s.key)))));
    const format = (value: SrChartRow[string]) => value === null || value === undefined
        ? suppressedLabel
        : `${Number(value).toLocaleString()}${unit ? ` ${unit}` : ''}`;

    return (
        <div className="flex h-full flex-col gap-2">
            <ul className={big ? 'flex min-h-0 flex-1 flex-col justify-evenly gap-3' : 'space-y-2'}>
                {rows.map((row, index) => (
                    <li key={`${row.label}:${index}`} title={`${row.label}: ${series.map((s) => `${s.label} ${format(row[s.key])}`).join(' · ')}`}>
                        <div className={cx('flex items-baseline justify-between gap-3', big ? 'mb-1.5 text-[17px] leading-6' : 'mb-1 text-xs leading-4')}>
                            <span className="min-w-0 truncate text-(--app-muted-foreground)">{row.label}</span>
                            <span className={cx('flex shrink-0 font-semibold tabular-nums', big ? 'gap-4 text-[20px] font-bold' : 'gap-2')}>
                                {series.map((s, i) => <span key={s.key} style={{ color: colors[i % colors.length] }}>{format(row[s.key])}</span>)}
                            </span>
                        </div>
                        <div className={cx('overflow-hidden bg-(--wall-ink)/5', big ? 'rounded-md' : 'rounded-sm', stacked ? (big ? 'flex h-5' : 'flex h-2') : (big ? 'space-y-1' : 'space-y-0.5'))}>
                            {series.map((s, i) => (
                                <span key={s.key} className={cx('block', big ? (stacked ? 'h-5' : 'h-4 rounded-md') : 'h-1.5 rounded-sm')} style={{ width: `${valueOf(row, s.key) / max * 100}%`, background: colors[i % colors.length] }} />
                            ))}
                        </div>
                    </li>
                ))}
            </ul>
            {series.length > 1 && <ul className={cx('mt-auto flex flex-wrap text-(--app-muted-foreground)', big ? 'gap-x-5 gap-y-1 text-[15px] leading-5' : 'gap-x-3 gap-y-1 text-[11px] leading-4')}>
                {series.map((s, i) => <li key={s.key} className="flex items-center gap-1.5"><span className="h-2 w-2 shrink-0 rounded-sm" style={{ background: colors[i % colors.length] }} />{s.label}</li>)}
            </ul>}
        </div>
    );
}

/** What needs a leader's attention: how many things, and each in words. */
function StatusCard({ issues, loading, fixed }: { issues: Issue[]; loading: boolean; fixed: boolean }) {
    const { ACCENT, BAND } = useContext(WallPalette);
    const { sr } = useSituationLabels();
    const warnings = issues.filter((issue) => issue.tone === 'warning').length;
    const shown = fixed ? issues.slice(0, STATUS_LINES) : issues;
    const color = warnings > 0 ? BAND.watch : BAND.good;

    return (
        <div className="sr-wall-card shrink-0 p-3" style={{ borderColor: `color-mix(in srgb, ${color} 45%, transparent)`, background: `linear-gradient(180deg, color-mix(in srgb, ${color} 14%, transparent), rgb(255 255 255 / 0.03))` }}>
            <div className="flex items-center gap-3">
                <span className={cx('flex h-12 w-12 shrink-0 items-center justify-center rounded-full text-2xl font-extrabold tabular-nums text-slate-950', warnings > 0 && 'sr-wall-pulse')} style={{ background: color, color: 'var(--wall-on-band)', boxShadow: `0 0 22px color-mix(in srgb, ${color} 60%, transparent)` }}>
                    {warnings > 0 ? warnings : <CheckCircle className="h-6 w-6" aria-hidden="true" />}
                </span>
                <h3 className="min-w-0 text-[17px] font-extrabold leading-tight text-(--wall-ink)">{warnings > 0 ? sr('briefing.attention_title') : sr('briefing.status_clear')}</h3>
            </div>
            {loading && issues.length === 0 && <div className="mt-2 h-10 animate-pulse rounded-lg bg-(--wall-ink)/10" />}
            {shown.length > 0 && (
                <ul className="mt-2.5 space-y-1.5">
                    {shown.map((issue) => (
                        <li key={issue.key} className="flex items-start gap-2 text-sm font-medium leading-snug text-(--wall-ink)/90">
                            <span aria-hidden="true" className="mt-1.5 h-2 w-2 shrink-0 rounded-full" style={{ background: issue.tone === 'warning' ? BAND.watch : ACCENT.command }} />
                            {issue.text}
                        </li>
                    ))}
                </ul>
            )}
            {issues.length > shown.length && <p className="mt-1.5 text-xs font-semibold text-(--app-muted-foreground)">{sr('wall.more', { count: issues.length - shown.length })}</p>}
        </div>
    );
}

function CardTitle({ children }: { children: ReactNode }) {
    return <h3 className="text-[15px] font-bold leading-snug text-(--wall-ink)">{children}</h3>;
}

/** How what the public sent was answered: a ring per kind for the share closed, with received and still open beneath. */
function ResponseCard({ briefing }: { briefing: SrBriefing }) {
    const { BAND } = useContext(WallPalette);
    const { sr } = useSituationLabels();
    const { response, bands } = briefing.scorecard;
    const legend: Array<['good' | 'watch' | 'poor', string]> = [
        ['good', sr('briefing.legend_good', { value: bands.good })],
        ['watch', sr('briefing.legend_watch', { from: bands.watch, to: bands.good - 1 })],
        ['poor', sr('briefing.legend_poor', { value: bands.watch })],
    ];

    return (
        <div className="sr-wall-card shrink-0 p-3">
            <div className="flex items-baseline justify-between gap-2">
                <CardTitle>{sr('briefing.response_title')}</CardTitle>
                <p className="shrink-0 text-[11px] font-medium text-(--app-muted-foreground)">{sr('briefing.col_share')}</p>
            </div>
            <ul className="mt-2 grid grid-flow-col auto-cols-fr gap-2">
                {response.map((row) => {
                    const band = bandOf(row.share, bands);
                    const color = band ? BAND[band] : 'color-mix(in srgb, var(--wall-ink) 35%, transparent)';

                    return (
                        <li key={row.category} className="flex min-w-0 flex-col items-center text-center">
                            <Ring share={row.share} color={color} size={66} stroke={7}>
                                <span className="text-lg font-extrabold tabular-nums text-(--wall-ink)">{row.share === null ? '—' : `${row.share}%`}</span>
                            </Ring>
                            <p className="mt-1.5 w-full truncate text-[13px] font-bold text-(--wall-ink)">{sr(`categories.${row.category}.title`)}</p>
                            <p className="w-full truncate text-[11px] leading-tight text-(--app-muted-foreground)">{sr('briefing.col_received')} <span className="font-bold text-(--wall-ink)">{row.received?.toLocaleString() ?? '—'}</span></p>
                            <p className="w-full truncate text-[11px] leading-tight text-(--app-muted-foreground)">{sr('briefing.col_open')} <span className="font-bold" style={{ color: (row.open ?? 0) > 0 ? BAND.watch : '#fff' }}>{row.open?.toLocaleString() ?? '—'}</span></p>
                        </li>
                    );
                })}
            </ul>
            <ul className="mt-2 flex flex-wrap items-center justify-center gap-x-3 gap-y-0.5 border-t border-(--wall-ink)/10 pt-1.5 text-[11px] text-(--app-muted-foreground)">
                {legend.map(([band, text]) => <li key={band} className="inline-flex items-center gap-1.5"><span aria-hidden="true" className="h-2 w-2 rounded-full" style={{ background: BAND[band] }} />{text}</li>)}
            </ul>
        </div>
    );
}

/** This period against the one before it: a pair of bars per figure, the bright one for now. */
function ComparisonCard({ rows }: { rows: SrBriefing['comparison'] }) {
    const { ACCENT } = useContext(WallPalette);
    const { sr, label } = useSituationLabels();

    return (
        <div className="sr-wall-card shrink-0 p-3">
            <div className="flex items-baseline justify-between gap-2">
                <CardTitle>{sr('panels.trends_comparison.title')}</CardTitle>
                <p className="flex shrink-0 items-center gap-2.5 text-[11px] font-medium text-(--app-muted-foreground)">
                    <span className="inline-flex items-center gap-1"><span aria-hidden="true" className="h-2 w-2 rounded-full" style={{ background: ACCENT.command }} />{sr('briefing.this_period')}</span>
                    <span className="inline-flex items-center gap-1"><span aria-hidden="true" className="h-2 w-2 rounded-full bg-(--wall-ink)/30" />{sr('briefing.previous_period')}</span>
                </p>
            </div>
            <ul className="mt-2 grid grid-cols-2 gap-x-4 gap-y-2">
                {rows.map((row, i) => {
                    const max = Math.max(row.current, row.previous, 1);

                    return (
                        <li key={i} className="min-w-0">
                            <div className="flex items-baseline justify-between gap-2">
                                <p className="truncate text-xs font-medium text-(--wall-ink)/85">{label(row.metric)}</p>
                                <p className="shrink-0 text-sm leading-none tabular-nums"><span className="font-extrabold text-(--wall-ink)">{row.current.toLocaleString()}</span><span className="text-xs text-(--app-muted-foreground)"> / {row.previous.toLocaleString()}</span></p>
                            </div>
                            <span aria-hidden="true" className="mt-1 flex flex-col gap-0.5">
                                <span className="h-1.5 rounded-full bg-(--wall-ink)/[0.07]"><span className="block h-full rounded-full" style={{ width: `${(row.current / max) * 100}%`, background: ACCENT.command, boxShadow: `0 0 8px ${ACCENT.command}` }} /></span>
                                <span className="h-1 rounded-full bg-(--wall-ink)/[0.07]"><span className="block h-full rounded-full bg-(--wall-ink)/30" style={{ width: `${(row.previous / max) * 100}%` }} /></span>
                            </span>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

/**
 * The board's scale on this display. It is laid out at 1920 x 1080 and zoomed as
 * a whole, so a full-HD screen shows it one to one and a 4K wall shows the same
 * board at twice the size. A wider or taller display gives the board the extra
 * room; a small window gets an ordinary scrolling page instead.
 */
function useFrame(): Frame | null {
    const [frame, setFrame] = useState<Frame | null>(null);

    useEffect(() => {
        const measure = () => {
            const { innerWidth: width, innerHeight: height } = window;
            if (width < FRAME_MIN.width || height < FRAME_MIN.height) {
                setFrame(null);
                return;
            }
            const zoom = Math.min(width / DESIGN.width, height / DESIGN.height);
            setFrame({ zoom, width: width / zoom, height: height / zoom });
        };
        measure();
        window.addEventListener('resize', measure);
        return () => window.removeEventListener('resize', measure);
    }, []);

    return frame;
}

function toggleFullscreen() {
    if (document.fullscreenElement) void document.exitFullscreen?.();
    else void document.documentElement.requestFullscreen?.();
}

/** In full screen the controls and the pointer step aside until someone moves the mouse or presses a key. */
function useFullscreenIdle() {
    const [fullscreen, setFullscreen] = useState(false);
    const [idle, setIdle] = useState(false);

    useEffect(() => {
        const onChange = () => setFullscreen(Boolean(document.fullscreenElement));
        document.addEventListener('fullscreenchange', onChange);
        return () => document.removeEventListener('fullscreenchange', onChange);
    }, []);

    useEffect(() => {
        if (!fullscreen) {
            setIdle(false);
            return undefined;
        }
        let timer = window.setTimeout(() => setIdle(true), CONTROLS_IDLE_MS);
        const wake = () => {
            setIdle(false);
            window.clearTimeout(timer);
            timer = window.setTimeout(() => setIdle(true), CONTROLS_IDLE_MS);
        };
        const events = ['mousemove', 'keydown', 'touchstart'] as const;
        events.forEach((name) => window.addEventListener(name, wake));
        return () => {
            window.clearTimeout(timer);
            events.forEach((name) => window.removeEventListener(name, wake));
        };
    }, [fullscreen]);

    return { fullscreen, idle };
}

function Clock() {
    const { locale } = useSituationLabels();
    const system = useCalendarSystem();
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 15000);
        return () => window.clearInterval(timer);
    }, []);

    return <p className="shrink-0 text-xl font-extrabold tabular-nums text-(--wall-ink)">{formatDateTimeDisplay(now.toISOString(), system, locale)}</p>;
}

function Glyph({ d }: { d: string }) {
    return (
        <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d={d} />
        </svg>
    );
}

/** The app's own appearance menu. Where the administrator has turned theme switching off, the menu draws nothing, so its frame is left out too. */
function WallTheme() {
    const { getBoolean } = useSystemSettings();

    if (!getBoolean('appearance.allow_user_theme_switching', true)) return null;

    return <span className="sr-wall-theme flex items-center rounded-full border border-(--wall-ink)/15 bg-(--wall-ink)/5 px-1"><ThemeToggle variant="toolbar" /></span>;
}

function WallButton({ label, onClick, pressed, children }: { label: string; onClick: () => void; pressed?: boolean; children: ReactNode }) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-label={label}
            aria-pressed={pressed}
            title={label}
            className={cx(wallControl, pressed && 'bg-(--wall-ink)/20')}
        >
            {children}
        </button>
    );
}
