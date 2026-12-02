import { Deferred, Head } from '@inertiajs/react';
import { Alert } from '@euisis/ui';
import PanelSkeleton from '@/Components/SituationRoom/PanelSkeleton';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import { AreaTabs, PagePills } from '@/Components/SituationRoom/Areas';
import HeaderActions from '@/Components/SituationRoom/HeaderActions';
import { PanelGroups } from '@/Components/SituationRoom/Panels';
import { SECTION_ACCENT } from '@/Components/SituationRoom/sectionAccent';
import { Freshness, ScopeTrail, SituationFilterBar, type FilterOptions } from '@/Components/SituationRoom/SituationFilters';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import type { SrCategory, SrFrameProps, SrResult } from '@/types/situationRoom';

type Props = SrFrameProps & { category: SrCategory; options: FilterOptions; result?: SrResult; privacy: { small_cell: number } };

/**
 * One Situation Room category. The frame (filters, scope trail, category
 * tabs) paints at once; the figures are a deferred prop and arrive after.
 * Every panel stands alone, so one that failed or has nothing to show is a
 * card saying so. The tabs and panels carry the area's colour, the same one
 * the landing page and the wall use for it.
 */
export default function SituationRoomCategory({ categories, category, filters, query, scope, can, options, result, privacy }: Props) {
    const { sr } = useSituationLabels();
    const url = route('situation-room.category', category.key);
    const accent = SECTION_ACCENT[category.section] ?? SECTION_ACCENT.command;
    // Actions are recorded against one institution, so the link appears once the view is focused on one.
    const actionHref = can.actions_manage && scope.focus
        ? (panelKey: string) => route('situation-room.actions.index', { organization: scope.focus, new: 1, source_type: 'panel', source_reference: `${category.key}:${panelKey}` })
        : undefined;

    return (
        <AuthenticatedLayout header={<PageHeader title={sr(`categories.${category.key}.title`)} description={sr(`categories.${category.key}.description`)} backHref={category.section === 'command' ? route('situation-room.index', query) : route('situation-room.area', { section: category.section, ...query })} actions={<HeaderActions can={can} query={query} />} />}>
            <Head title={`${sr(`categories.${category.key}.title`)} · ${sr('title')}`} />

            <div className="space-y-5">
                <AreaTabs current={category.section} categories={categories} query={query} />
                <PagePills section={category.section} current={category.key} categories={categories} query={query} />

                {scope.empty && <Alert tone="warning">{sr('ui.empty_scope')}</Alert>}
                <ScopeTrail url={url} query={query} scope={scope} actions={result ? <Freshness generatedAt={result.generated_at} cachedFor={result.cached_for} /> : undefined} />
                <SituationFilterBar url={url} filters={filters} query={query} scope={scope} options={{ ...options, tip_types: category.key === 'tip_offs' }} />

                <Deferred data="result" fallback={<PanelSkeleton label={sr('ui.loading')} />}>
                    <PanelGroups panels={result?.payload.panels ?? []} options={{ smallCell: privacy.small_cell, actionHref, accent }} />
                </Deferred>
            </div>
        </AuthenticatedLayout>
    );
}
