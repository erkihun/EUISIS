import { Deferred } from '@inertiajs/react';
import InsightCard from '@/Components/intelligence/InsightCard';
import IntelligenceLayout from '@/Components/intelligence/IntelligenceLayout';
import { EmptyNote } from '@/Components/intelligence/Section';
import PanelSkeleton from '@/Components/SituationRoom/PanelSkeleton';
import { PanelGrid } from '@/Components/SituationRoom/Panels';
import { Freshness, ScopeTrail, SituationFilterBar } from '@/Components/SituationRoom/SituationFilters';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { Alert, Card, badgeClassName } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { IntelligenceAnalysisFrame, IntelligenceAreaInfo, IntelligenceFrame } from '@/types/intelligence';

type Props = IntelligenceFrame & Partial<IntelligenceAnalysisFrame> & { area: IntelligenceAreaInfo };

/**
 * One Intelligence area. The frame (scope trail, filters) paints at once; the
 * insights and panels are a deferred prop. The page reads top to bottom:
 * where and when, what stands out, then the figures behind it. An area
 * without an analysis class says so instead of showing a placeholder figure
 * (docs/intelligence-architecture.md, D-5).
 */
export default function Area({ area, labels, filters, query, scope, options, result }: PageProps<Props>) {
    const { t } = useLocale();
    const { sr } = useSituationLabels();
    const analysed = Boolean(labels && filters && scope && options);
    const url = route('intelligence.area', area.key);
    const insights = result?.payload.insights ?? [];

    return (
        <IntelligenceLayout current={area.key} title={t(`intelligence.areas.${area.key}.title`)} description={t(`intelligence.areas.${area.key}.description`)}>
            {!analysed ? (
                <Alert tone="info" title={t('intelligence.notReady.title')}>{t('intelligence.notReady.body')}</Alert>
            ) : (
                <>
                    {scope!.empty && <Alert tone="warning">{sr('ui.empty_scope')}</Alert>}
                    <ScopeTrail url={url} query={query!} scope={scope!} />
                    <SituationFilterBar url={url} filters={filters!} query={query!} scope={scope!} options={options!} />

                    <Deferred data="result" fallback={<PanelSkeleton label={sr('ui.loading')} />}>
                        <div className="space-y-5">
                            <section aria-labelledby="intelligence-insights-title">
                                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <h2 id="intelligence-insights-title" className="flex items-center gap-2 text-section-title text-(--app-foreground)">
                                        {sr('intelligence.ui.insights')}
                                        {insights.length > 0 && <span className={badgeClassName('neutral')}>{insights.length}</span>}
                                    </h2>
                                    {result && <Freshness generatedAt={result.generated_at} cachedFor={result.cached_for} />}
                                </div>
                                {insights.length === 0 ? (
                                    <Card className="p-0"><EmptyNote className="py-6">{sr('intelligence.ui.no_insights')}</EmptyNote></Card>
                                ) : (
                                    <ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                                        {insights.map((insight) => (
                                            <li key={insight.key}><InsightCard insight={insight} /></li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                            <PanelGrid panels={result?.payload.panels ?? []} options={{ smallCell: 5 }} />
                        </div>
                    </Deferred>
                </>
            )}
        </IntelligenceLayout>
    );
}
