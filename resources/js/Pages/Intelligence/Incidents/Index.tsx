import { Link } from '@inertiajs/react';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { SeverityBadge } from '@/Components/intelligence/Badges';
import { FilterChips, FilterPanel } from '@/Components/intelligence/Filters';
import IntelligenceLayout from '@/Components/intelligence/IntelligenceLayout';
import { EmptyNote, StatTiles, type TileTone } from '@/Components/intelligence/Section';
import { IncidentStatusBadge } from '@/Components/intelligence/StatusBadges';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { ListPagination, TBody, THead, Table, TableCard, Td, Th, Tr, TableTools } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { SrLabels } from '@/types/situationRoom';
import type { IncidentSummary, Paginated } from '@/types/intelligenceSystem';

type Severity = 'critical' | 'high' | 'medium' | 'low' | 'info';

type Props = {
    labels: SrLabels;
    filters: { status: string; severity: string; component: string };
    options: { statuses: string[]; severities: string[]; components: string[] };
    counts: Record<Severity, number>;
    incidents: Paginated<IncidentSummary>;
    can: { manage: boolean; review: boolean; diagnostics: boolean; runbooks: boolean };
};

const SEVERITY_TONE: Record<Severity, TileTone> = { critical: 'danger', high: 'danger', medium: 'warning', low: 'info', info: 'neutral' };

/**
 * Active incidents first, most severe first. The tiles count the active
 * incidents by severity and filter the list; every row is a measured
 * condition with its evidence one click away, never an AI verdict.
 */
export default function IncidentsIndex({ filters, options, counts, incidents }: PageProps<Props>) {
    const { t } = useLocale();
    const { sr } = useSituationLabels();
    const build = (patch: Partial<typeof filters>) => route('intelligence.incidents.index', Object.fromEntries(Object.entries({ ...filters, ...patch }).filter(([, v]) => v !== '')));
    const total = options.severities.reduce((sum, severity) => sum + (counts[severity as Severity] ?? 0), 0);

    return (
        <IntelligenceLayout current="incidents" title={t('intelligence.areas.incidents.title')} description={t('intelligence.areas.incidents.description')}>
            <StatTiles
                label={t('intelligence.incidents.bySeverity')}
                items={[
                    { key: 'all', label: t('intelligence.incidents.allActive'), value: total, tone: 'primary', href: build({ status: 'active', severity: '' }), active: filters.status === 'active' && filters.severity === '' },
                    ...(['critical', 'high', 'medium', 'low'] as const).filter((severity) => options.severities.includes(severity)).map((severity) => ({
                        key: severity,
                        label: sr(`intelligence.severity.${severity}`),
                        value: counts[severity],
                        tone: SEVERITY_TONE[severity],
                        href: build({ status: 'active', severity }),
                        active: filters.status === 'active' && filters.severity === severity,
                    })),
                ]}
            />

            <FilterPanel label={t('intelligence.filters.label')}>
                <FilterChips
                    label={t('intelligence.incidents.status')}
                    value={filters.status}
                    options={['active', ...options.statuses].map((key) => ({ key, label: key === 'active' ? t('intelligence.incidents.active') : sr(`intelligence.status.${key}`) }))}
                    build={(key) => build({ status: key })}
                />
                <FilterChips
                    label={t('intelligence.incidents.component')}
                    value={filters.component}
                    options={[{ key: '', label: t('intelligence.incidents.all') }, ...options.components.map((key) => ({ key, label: sr(`intelligence.components.${key}`) }))]}
                    build={(key) => build({ component: key })}
                />
            </FilterPanel>

            <TableCard title={t('intelligence.incidents.list')} footer={<ListPagination meta={incidents} />}>
                {incidents.data.length === 0 ? (
                    <EmptyNote>{t('intelligence.incidents.none')}</EmptyNote>
                ) : (
                    <TableTools id="intelligence-incidents-index"><Table>
                        <THead>
                            <Tr>
                                <Th>{t('intelligence.incidents.reference')}</Th>
                                <Th>{t('intelligence.incidents.incident')}</Th>
                                <Th>{t('intelligence.incidents.severity')}</Th>
                                <Th>{t('intelligence.incidents.status')}</Th>
                                <Th>{t('intelligence.incidents.component')}</Th>
                                <Th>{t('intelligence.incidents.endpoint')}</Th>
                                <Th align="right">{t('intelligence.incidents.occurrences')}</Th>
                                <Th>{t('intelligence.incidents.lastSeen')}</Th>
                                <Th>{t('intelligence.incidents.owner')}</Th>
                            </Tr>
                        </THead>
                        <TBody>
                            {incidents.data.map((incident) => (
                                <Tr key={incident.id}>
                                    <Td><Link href={incident.href} className="whitespace-nowrap font-medium text-primary hover:underline">{incident.reference}</Link></Td>
                                    <Td><Link href={incident.href} className="font-medium text-(--app-foreground) hover:text-primary hover:underline">{sr(incident.title, incident.params as Record<string, string | number>)}</Link></Td>
                                    <Td><SeverityBadge severity={incident.severity} /></Td>
                                    <Td><IncidentStatusBadge status={incident.status} /></Td>
                                    <Td>{sr(`intelligence.components.${incident.component}`)}</Td>
                                    <Td muted>{incident.endpoint ?? '—'}</Td>
                                    <Td numeric>{incident.occurrences}</Td>
                                    <Td muted><LocalizedDateDisplay value={incident.last_seen_at} withTime /></Td>
                                    <Td muted>{incident.owner ?? '—'}</Td>
                                </Tr>
                            ))}
                        </TBody>
                    </Table></TableTools>
                )}
            </TableCard>
        </IntelligenceLayout>
    );
}
