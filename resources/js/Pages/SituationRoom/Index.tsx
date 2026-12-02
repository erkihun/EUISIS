import { Head } from '@inertiajs/react';
import { Alert } from '@euisis/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import { AreaCards, AreaTabs } from '@/Components/SituationRoom/Areas';
import { ActionsBlock, AdminNotes, ComparisonBlock, ExploreCard, PeriodSwitch, SectionHeading, Skeleton, useAdminNotes, useIssues, type ExploreItem } from '@/Components/SituationRoom/Briefing';
import HeaderActions from '@/Components/SituationRoom/HeaderActions';
import { StatusPanel } from '@/Components/SituationRoom/Overview';
import { SECTION_ACCENT } from '@/Components/SituationRoom/sectionAccent';
import { Freshness, ScopeTrail } from '@/Components/SituationRoom/SituationFilters';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { useLocale } from '@/hooks/useLocale';
import type { SrBriefing, SrFrameProps, SrKpiItem, SrResult } from '@/types/situationRoom';

type Props = SrFrameProps & { result?: SrResult; briefing?: SrBriefing; privacy: { small_cell: number }; settings_href: string | null };

/**
 * The Situation Room's landing page, short enough to take in at once: what
 * needs attention, then one card per area with its shape and three figures,
 * then the leadership's own follow-up. The detail of an area lives on that
 * area's page, one click away through the tabs or its card. Everything is
 * inside the viewer's scope and period.
 */
export default function SituationRoomIndex({ categories, filters, query, scope, can, result, briefing, privacy, settings_href }: Props) {
    const { sr } = useSituationLabels();
    const { t } = useLocale();
    const url = route('situation-room.index');
    const panels = result?.payload.panels ?? [];
    const kpiPanel = panels.find((p) => p.type === 'kpis');
    const items: SrKpiItem[] = kpiPanel?.type === 'kpis' ? kpiPanel.data.items : [];
    const issues = useIssues({ items, briefing, query, categories });
    const adminNotes = useAdminNotes({ briefing, query, settingsHref: settings_href ?? '', categories });
    const trendsHref = categories.some((c) => c.key === 'trends') ? route('situation-room.category', { category: 'trends', ...query }) : null;
    // The views that look across every area rather than into one.
    const across: ExploreItem[] = categories
        .filter((c) => c.section === 'command' && c.key !== 'overview')
        .map((c) => ({ key: c.key, section: c.section, icon: c.icon, href: c.href, data: query, title: sr(`categories.${c.key}.title`), description: sr(`categories.${c.key}.description`) }));
    if (can.community_voice) {
        across.push({ key: 'community_voice', section: 'public_voice', icon: 'MessageSquareIcon', href: route('situation-room.community-voice'), data: query, title: sr('categories.community_voice.title'), description: sr('categories.community_voice.description') });
    }
    if (can.intelligence) {
        across.push({ key: 'intelligence', section: 'command', icon: 'LightbulbIcon', href: route('intelligence.index'), title: t('intelligence.title'), description: t('intelligence.fromSituationRoom') });
    }

    return (
        <AuthenticatedLayout header={<PageHeader title={sr('title')} description={sr('subtitle')} actions={<HeaderActions can={can} query={query} />} />}>
            <Head title={sr('title')} />

            <div className="sr-overview space-y-5">
                {scope.empty && <Alert tone="warning">{sr('ui.empty_scope')}</Alert>}
                <ScopeTrail url={url} query={query} scope={scope} actions={<PeriodSwitch key={`${query.period ?? ''}${query.from ?? ''}`} url={url} query={query} filters={filters} />} />
                <AreaTabs current="command" categories={categories} query={query} />

                <StatusPanel
                    scope={scope}
                    filters={filters}
                    items={items}
                    briefing={briefing}
                    issues={issues}
                    loading={!result || !briefing}
                    freshness={result ? <Freshness generatedAt={result.generated_at} cachedFor={result.cached_for} only={['result', 'briefing']} /> : undefined}
                />

                {categories.length === 0 && <Alert tone="info">{sr('ui.nothing_available')}</Alert>}

                <section className="sr-overview-section space-y-4" aria-labelledby="sr-areas-title">
                    <SectionHeading id="sr-areas" title={sr('briefing.areas_title')} hint={sr('briefing.areas_hint')} />
                    <AreaCards categories={categories} items={items} briefing={briefing} loading={!result || !briefing} query={query} smallCell={privacy.small_cell} />
                </section>

                <section className="sr-overview-section space-y-4" aria-labelledby="sr-follow-title">
                    <SectionHeading id="sr-follow" title={sr('sections.command')} hint={sr('briefing.follow_hint')} accent={SECTION_ACCENT.command} />
                    <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                        {!result ? <Skeleton className="h-56" /> : <ActionsBlock panel={panels.find((p) => p.key === 'overview_actions')} href={route('situation-room.actions.index')} />}
                        {!briefing && <Skeleton className="h-56" />}
                        {briefing && briefing.comparison.length > 0 && <ComparisonBlock rows={briefing.comparison} href={trendsHref} />}
                    </div>
                    {across.length > 0 && (
                        <ul className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
                            {across.map((item) => <li key={item.key}><ExploreCard item={item} headlines={briefing?.headlines[item.key]} /></li>)}
                        </ul>
                    )}
                </section>

                {settings_href && <AdminNotes notes={adminNotes} />}
            </div>
        </AuthenticatedLayout>
    );
}
