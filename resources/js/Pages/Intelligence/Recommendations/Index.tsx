import { FilterChips, FilterPanel } from '@/Components/intelligence/Filters';
import IntelligenceLayout from '@/Components/intelligence/IntelligenceLayout';
import RecommendationCard from '@/Components/intelligence/RecommendationCard';
import { EmptyNote } from '@/Components/intelligence/Section';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { Card, ListPagination } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { SrLabels } from '@/types/situationRoom';
import type { Paginated, RecommendationRow } from '@/types/intelligenceSystem';

type Props = {
    labels: SrLabels;
    filters: { review_status: string; risk: string; source_type: string };
    options: { reviews: string[]; risks: string[]; sources: string[] };
    recommendations: Paginated<RecommendationRow>;
    can: { review: boolean };
};

/** Every recommendation ever recorded, with its review (brief §52–53). Nothing is overwritten; a verdict sits beside the text. */
export default function RecommendationsIndex({ filters, options, recommendations, can }: PageProps<Props>) {
    const { t } = useLocale();
    const { sr } = useSituationLabels();
    const build = (patch: Partial<typeof filters>) => route('intelligence.recommendations.index', Object.fromEntries(Object.entries({ ...filters, ...patch }).filter(([, v]) => v !== '')));
    const all = { key: '', label: t('intelligence.incidents.all') };

    return (
        <IntelligenceLayout current="recommendations" title={t('intelligence.areas.recommendations.title')} description={t('intelligence.areas.recommendations.description')}>
            <FilterPanel label={t('intelligence.filters.label')}>
                <FilterChips label={t('intelligence.recommendations.reviewStatus')} value={filters.review_status}
                    options={[all, ...options.reviews.map((key) => ({ key, label: sr(`intelligence.review.${key}`) }))]} build={(key) => build({ review_status: key })} />
                <FilterChips label={t('intelligence.recommendations.risk')} value={filters.risk}
                    options={[all, ...options.risks.map((key) => ({ key, label: sr(`intelligence.risk.${key}`) }))]} build={(key) => build({ risk: key })} />
            </FilterPanel>

            {recommendations.data.length === 0 ? (
                <Card className="p-0"><EmptyNote>{t('intelligence.recommendations.none')}</EmptyNote></Card>
            ) : (
                <ul className="space-y-3">
                    {recommendations.data.map((r) => <li key={r.id}><RecommendationCard recommendation={r} canReview={can.review} /></li>)}
                </ul>
            )}
            <ListPagination meta={recommendations} bare />
        </IntelligenceLayout>
    );
}
