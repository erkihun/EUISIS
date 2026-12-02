import { Head } from '@inertiajs/react';
import { Alert } from '@euisis/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import { AreaPagesTable, AreaTabs, PagePills, areaFigures, type Area } from '@/Components/SituationRoom/Areas';
import { ComparisonBlock, InstitutionsBlock, PeriodSwitch, SectionHeading, Skeleton, StructureBlock } from '@/Components/SituationRoom/Briefing';
import HeaderActions from '@/Components/SituationRoom/HeaderActions';
import { AreaCharts, BandLegend, LimitsBlock, ReportingBlock, ResponseBlock } from '@/Components/SituationRoom/Overview';
import { FLOW, FLOW_ITEM, FLOW_WIDE, KpiTiles, PanelCard, type PanelOptions } from '@/Components/SituationRoom/Panels';
import { SECTION_ACCENT } from '@/Components/SituationRoom/sectionAccent';
import { Freshness, ScopeTrail } from '@/Components/SituationRoom/SituationFilters';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import type { SrBriefing, SrFrameProps, SrKpiItem, SrResult } from '@/types/situationRoom';

type Props = SrFrameProps & { section: Area; result?: SrResult; briefing?: SrBriefing; privacy: { small_cell: number } };

/** The most figure tiles an area opens on; the rest are on its pages. */
const FIGURES = 8;

/**
 * One area of the room, always in the same order: its headline figures, its
 * charts, then its pages as a plain table. Only this area's pages are offered
 * here; the tabs lead to the others.
 */
export default function SituationRoomArea({ section, categories, filters, query, scope, can, result, briefing, privacy }: Props) {
    const { sr } = useSituationLabels();
    const url = route('situation-room.area', section);
    const accent = SECTION_ACCENT[section];
    const panels = result?.payload.panels ?? [];
    const kpiPanel = panels.find((p) => p.type === 'kpis');
    const items: SrKpiItem[] = kpiPanel?.type === 'kpis' ? kpiPanel.data.items : [];
    const panel = (key: string) => panels.find((p) => p.key === key);
    const categoryHref = (key: string) => (categories.some((c) => c.key === key) ? route('situation-room.category', { category: key, ...query }) : null);
    const options: PanelOptions = { smallCell: privacy.small_cell, accent };
    const figures = areaFigures(section, items, briefing, categories, query).slice(0, FIGURES);
    const charts = briefing?.area_charts?.[section] ?? [];
    const headcount = section === 'people' ? panel('overview_headcount') : undefined;
    const trend = section === 'public_voice' ? panel('overview_public_voice_trend') : undefined;
    const limits = section === 'public_voice' ? briefing?.attention.filter((rule) => rule.state !== 'not_configured') ?? [] : [];
    const loading = !result || !briefing;

    return (
        <AuthenticatedLayout header={<PageHeader title={sr(`sections.${section}`)} description={sr(`briefing.area_hint_${section}`)} backHref={route('situation-room.index', query)} actions={<HeaderActions can={can} query={query} />} />}>
            <Head title={`${sr(`sections.${section}`)} · ${sr('title')}`} />

            <div className="sr-overview space-y-5">
                {scope.empty && <Alert tone="warning">{sr('ui.empty_scope')}</Alert>}
                <ScopeTrail url={url} query={query} scope={scope} actions={<PeriodSwitch key={`${query.period ?? ''}${query.from ?? ''}`} url={url} query={query} filters={filters} />} />
                <AreaTabs current={section} categories={categories} query={query} />
                <PagePills section={section} current={null} categories={categories} query={query} />

                <section className="sr-overview-section space-y-4" aria-labelledby="sr-figures-title">
                    <SectionHeading id="sr-figures" title={sr('briefing.nav_headlines')} accent={accent}>
                        {result && <Freshness generatedAt={result.generated_at} cachedFor={result.cached_for} only={['result', 'briefing']} />}
                    </SectionHeading>
                    {loading
                        ? <div className="grid grid-cols-2 gap-3 lg:grid-cols-4" role="status" aria-label={sr('ui.loading')}>{[0, 1, 2, 3].map((i) => <Skeleton key={i} className="h-24" />)}</div>
                        : figures.length > 0 ? <KpiTiles items={figures} /> : <Alert tone="info">{sr('ui.nothing_available')}</Alert>}
                </section>

                <section className="sr-overview-section space-y-4" aria-labelledby="sr-charts-title">
                    <SectionHeading id="sr-charts" title={sr('briefing.area_charts_title')} hint={sr('briefing.area_charts_hint')} accent={accent}>
                        {section === 'public_voice' && briefing && <BandLegend bands={briefing.scorecard.bands} />}
                    </SectionHeading>
                    <div className={FLOW}>
                        {loading && [0, 1, 2].map((i) => <Skeleton key={i} className={`h-80 ${FLOW_ITEM}`} />)}
                        {headcount && <div className={FLOW_WIDE}><PanelCard panel={{ ...headcount, href: categoryHref('workforce') }} options={options} /></div>}
                        {trend && <div className={FLOW_WIDE}><PanelCard panel={{ ...trend, href: categoryHref('trends') }} options={options} /></div>}
                        {!loading && <AreaCharts charts={charts} href={categoryHref} options={options} />}
                        {section === 'public_voice' && briefing && briefing.comparison.length > 0 && <div className={FLOW_ITEM}><ComparisonBlock rows={briefing.comparison} href={categoryHref('trends')} /></div>}
                        {section === 'public_voice' && briefing && briefing.scorecard.response.length > 0 && <div className={FLOW_WIDE}><ResponseBlock scorecard={briefing.scorecard} href={categoryHref} /></div>}
                        {limits.length > 0 && <div className={FLOW_ITEM}><LimitsBlock rules={limits} href={categoryHref('critical_attention')} /></div>}
                        {section === 'operations' && briefing && <div className={FLOW_ITEM}><ReportingBlock scorecard={briefing.scorecard} href={categoryHref('service_monitoring')} /></div>}
                        {section === 'operations' && briefing?.institutions && <div className={FLOW_WIDE}><InstitutionsBlock data={briefing.institutions} href={categoryHref('trends')} /></div>}
                        {section === 'people' && briefing && briefing.structure.length > 0 && <div className={FLOW_WIDE}><StructureBlock items={briefing.structure} placement={briefing.placement} href={categoryHref('structure')} /></div>}
                    </div>
                </section>

                <section className="sr-overview-section space-y-4" aria-labelledby="sr-pages-title">
                    <SectionHeading id="sr-pages" title={sr('briefing.area_pages_title')} hint={sr('briefing.area_pages_hint')} accent={accent} />
                    <AreaPagesTable section={section} categories={categories} briefing={briefing} query={query} />
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
