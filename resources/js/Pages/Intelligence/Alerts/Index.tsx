import { Link, router } from '@inertiajs/react';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { SeverityBadge } from '@/Components/intelligence/Badges';
import { FilterChips, FilterPanel } from '@/Components/intelligence/Filters';
import IntelligenceLayout from '@/Components/intelligence/IntelligenceLayout';
import { Callout, EmptyNote, EvidenceValue, RecordCard, type TileTone } from '@/Components/intelligence/Section';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { Button, Card, ListPagination, badgeClassName, buttonClassName, type Tone } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { SrLabel, SrLabels } from '@/types/situationRoom';
import type { InsightSeverity } from '@/types/intelligence';
import type { Paginated } from '@/types/intelligenceSystem';

type AlertRow = {
    id: string; type: string; domain: 'business' | 'technical'; severity: InsightSeverity; status: 'open' | 'acknowledged' | 'resolved';
    title: string; params: Record<string, string | number | null>; evidence: Array<{ label: SrLabel | string; value: string | number | null }>;
    recommendation: string | null; href: string | null; area: string | null; occurrences: number; first_detected_at: string; last_detected_at: string;
    acknowledged_by: string | null; acknowledged_at: string | null; resolved_by: string | null; resolved_at: string | null; can_manage: boolean;
};

type Props = {
    labels: SrLabels;
    filters: { status: string; domain: string };
    options: { statuses: string[]; domains: string[] };
    counts: { business: number; technical: number };
    alerts: Paginated<AlertRow>;
};

const STATUS_TONE: Record<AlertRow['status'], Tone> = { open: 'danger', acknowledged: 'warning', resolved: 'success' };
const SEVERITY_TONE: Record<InsightSeverity, TileTone> = { critical: 'danger', high: 'danger', medium: 'warning', low: 'info', info: 'neutral' };

/** Deduplicated alerts from both domains; people acknowledge and resolve, the engine only opens and re-resolves. */
export default function AlertsIndex({ filters, options, counts, alerts }: PageProps<Props>) {
    const { t } = useLocale();
    const { sr, label } = useSituationLabels();
    const build = (patch: Partial<typeof filters>) => route('intelligence.alerts.index', Object.fromEntries(Object.entries({ ...filters, ...patch }).filter(([, v]) => v !== '')));
    const act = (alert: AlertRow, action: 'acknowledge' | 'resolve' | 'reopen') => router.patch(route('intelligence.alerts.update', alert.id), { action }, { preserveScroll: true });

    return (
        <IntelligenceLayout current="alerts" title={t('intelligence.areas.alerts.title')} description={t('intelligence.areas.alerts.description')}>
            <FilterPanel label={t('intelligence.filters.label')}>
                <FilterChips
                    label={t('intelligence.incidents.status')}
                    value={filters.status}
                    options={['active', ...options.statuses].map((key) => ({ key, label: key === 'active' ? t('intelligence.incidents.active') : sr(`intelligence.alert_status.${key}`) }))}
                    build={(key) => build({ status: key })}
                />
                {options.domains.length > 1 && (
                    <FilterChips
                        label={t('intelligence.alertsPage.domain')}
                        value={filters.domain}
                        options={[
                            { key: '', label: t('intelligence.incidents.all') },
                            ...options.domains.map((key) => ({ key, label: sr(`intelligence.domain.${key}`), count: counts[key as 'business' | 'technical'] })),
                        ]}
                        build={(key) => build({ domain: key })}
                    />
                )}
            </FilterPanel>

            {alerts.data.length === 0 ? (
                <Card className="p-0"><EmptyNote>{t('intelligence.alertsPage.none')}</EmptyNote></Card>
            ) : (
                <ul className="space-y-3">
                    {alerts.data.map((alert) => {
                        const params = alert.params as Record<string, string | number>;

                        return (
                            <li key={alert.id}>
                                <RecordCard
                                    tone={alert.status === 'resolved' ? 'success' : SEVERITY_TONE[alert.severity]}
                                    meta={
                                        <>
                                            <span>{sr(`intelligence.domain.${alert.domain}`)}</span>
                                            <span aria-hidden="true">·</span>
                                            <span>{sr(`intelligence.alert_type.${alert.type}`)}</span>
                                            <span aria-hidden="true">·</span>
                                            <span>{t('intelligence.alertsPage.detectedTimes').replace('{count}', String(alert.occurrences))}</span>
                                            <span aria-hidden="true">·</span>
                                            <span>{t('intelligence.alertsPage.lastDetected')}: <LocalizedDateDisplay value={alert.last_detected_at} withTime /></span>
                                        </>
                                    }
                                    title={sr(alert.title, params)}
                                    badges={<><SeverityBadge severity={alert.severity} /><span className={badgeClassName(STATUS_TONE[alert.status])}>{sr(`intelligence.alert_status.${alert.status}`)}</span></>}
                                    footer={
                                        <>
                                            <span className="flex min-w-0 flex-wrap gap-x-3 gap-y-1">
                                                {alert.acknowledged_by && (
                                                    <span>{t('intelligence.alertsPage.acknowledgedBy').replace('{name}', alert.acknowledged_by)}{alert.acknowledged_at && <> · <LocalizedDateDisplay value={alert.acknowledged_at} withTime /></>}</span>
                                                )}
                                                {alert.resolved_by && (
                                                    <span>{t('intelligence.alertsPage.resolvedBy').replace('{name}', alert.resolved_by)}{alert.resolved_at && <> · <LocalizedDateDisplay value={alert.resolved_at} withTime /></>}</span>
                                                )}
                                                {!alert.acknowledged_by && !alert.resolved_by && <span>{t('intelligence.alertsPage.untouched')}</span>}
                                            </span>
                                            <span className="flex flex-wrap items-center gap-2">
                                                {alert.href && <Link href={alert.href} className={buttonClassName({ variant: 'ghost', size: 'sm' })}>{sr('intelligence.ui.open_detail')}</Link>}
                                                {alert.can_manage && alert.status === 'open' && <Button size="sm" variant="outline" onClick={() => act(alert, 'acknowledge')}>{t('intelligence.alertsPage.acknowledge')}</Button>}
                                                {alert.can_manage && alert.status !== 'resolved' && <Button size="sm" onClick={() => act(alert, 'resolve')}>{t('intelligence.alertsPage.resolve')}</Button>}
                                                {alert.can_manage && alert.status === 'resolved' && <Button size="sm" variant="outline" onClick={() => act(alert, 'reopen')}>{t('intelligence.alertsPage.reopen')}</Button>}
                                            </span>
                                        </>
                                    }
                                >
                                    {alert.recommendation && <Callout label={sr('intelligence.ui.recommendation')}>{sr(alert.recommendation, params)}</Callout>}
                                    {alert.evidence.length > 0 && (
                                        <dl className="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                                            {alert.evidence.slice(0, 6).map((row, i) => (
                                                <div key={i} className="min-w-0">
                                                    <dt className="text-xs text-(--app-muted-foreground)">{typeof row.label === 'string' ? sr(`intelligence.evidence.${row.label}`) : label(row.label)}</dt>
                                                    <dd className="font-medium tabular-nums text-(--app-foreground)"><EvidenceValue value={row.value} /></dd>
                                                </div>
                                            ))}
                                        </dl>
                                    )}
                                </RecordCard>
                            </li>
                        );
                    })}
                </ul>
            )}
            <ListPagination meta={alerts} bare />
        </IntelligenceLayout>
    );
}
