import { Link, usePage } from '@inertiajs/react';
import AreaIcon from '@/Components/intelligence/AreaIcon';
import IntelligenceLayout from '@/Components/intelligence/IntelligenceLayout';
import { StatTiles, type StatTileItem } from '@/Components/intelligence/Section';
import { ChevronRight } from '@/Components/Icons';
import { Card } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { IntelligenceFrame, IntelligenceNav } from '@/types/intelligence';

/**
 * The Intelligence overview: first the work queues that wait for a person
 * (real records, counted), then one door per permitted area, grouped by
 * section. A door carries no figure: an area shows figures only on its own
 * page, from authoritative data (docs/intelligence-architecture.md).
 */
export default function Index({ areas, sections }: PageProps<IntelligenceFrame>) {
    const { t } = useLocale();
    const nav = usePage<PageProps<{ intelligenceNav?: IntelligenceNav | null }>>().props.intelligenceNav ?? null;

    const doors = areas.filter((area) => area.key !== 'overview');
    const visibleSections = sections.filter((section) => doors.some((area) => area.section === section));
    const hrefOf = (key: string) => areas.find((area) => area.key === key)?.href;

    const queues: StatTileItem[] = [];
    if (nav && nav.queues.alerts !== null) {
        queues.push({ key: 'alerts', label: t('intelligence.overview.alerts'), value: nav.queues.alerts, tone: nav.queues.alerts > 0 ? 'danger' : 'success', href: hrefOf('alerts'), hint: t('intelligence.overview.alertsHint') });
    }
    if (nav && nav.queues.incidents !== null) {
        queues.push({ key: 'incidents', label: t('intelligence.overview.incidents'), value: nav.queues.incidents, tone: nav.queues.incidents > 0 ? 'danger' : 'success', href: hrefOf('incidents'), hint: t('intelligence.overview.incidentsHint') });
    }
    if (nav && nav.queues.recommendations !== null) {
        queues.push({ key: 'recommendations', label: t('intelligence.overview.recommendations'), value: nav.queues.recommendations, tone: nav.queues.recommendations > 0 ? 'warning' : 'success', href: hrefOf('recommendations'), hint: t('intelligence.overview.recommendationsHint') });
    }

    return (
        <IntelligenceLayout current="overview" title={t('intelligence.title')} description={t('intelligence.description')}>
            {queues.length > 0 && (
                <section aria-labelledby="intelligence-queues-title">
                    <h2 id="intelligence-queues-title" className="text-section-title text-(--app-foreground)">{t('intelligence.overview.queuesTitle')}</h2>
                    <p className="mb-3 mt-0.5 text-sm text-(--app-muted-foreground)">{t('intelligence.overview.queuesHint')}</p>
                    <StatTiles items={queues} label={t('intelligence.overview.queuesTitle')} />
                </section>
            )}

            {visibleSections.map((section) => (
                <section key={section} aria-labelledby={`intelligence-section-${section}`}>
                    <h2 id={`intelligence-section-${section}`} className="text-section-title text-(--app-foreground)">
                        {t(`intelligence.sections.${section}.title`)}
                    </h2>
                    <p className="mt-0.5 text-sm text-(--app-muted-foreground)">{t(`intelligence.sections.${section}.description`)}</p>
                    <ul className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {doors.filter((area) => area.section === section).map((area) => (
                            <li key={area.key}>
                                <Link href={area.href} className="group block h-full rounded-card focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                                    <Card className="flex h-full items-start gap-3 p-4 transition-colors group-hover:border-primary">
                                        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-control bg-primary/10 text-primary">
                                            <AreaIcon name={area.icon} className="h-5 w-5" />
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-semibold text-(--app-foreground)">{t(`intelligence.areas.${area.key}.title`)}</span>
                                            <span className="mt-0.5 block text-sm text-(--app-muted-foreground)">{t(`intelligence.areas.${area.key}.description`)}</span>
                                        </span>
                                        <ChevronRight className="mt-1 h-4 w-4 shrink-0 text-(--app-muted-foreground) transition-colors group-hover:text-primary rtl:rotate-180" aria-hidden="true" />
                                    </Card>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
        </IntelligenceLayout>
    );
}
