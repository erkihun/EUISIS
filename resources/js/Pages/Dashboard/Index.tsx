import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { BackupHealthCard } from '@/Components/backup/BackupHealthOverview';
import type { BackupHealth } from '@/Components/backup/backupUi';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useSystemSettings } from '@/hooks/useSystemSettings';
import DashboardHeader, { type DashboardHeaderData } from '@/Components/dashboard/DashboardHeader';
import StatTileGroup, { type Stat } from '@/Components/dashboard/StatTile';
import { useLocale } from '@/hooks/useLocale';
import MetricGrid from '@/Components/dashboard/MetricGrid';
import KpiCard from '@/Components/dashboard/KpiCard';
import DateRangeFilter from '@/Components/dashboard/DateRangeFilter';
import ChartCard from '@/Components/dashboard/ChartCard';
import StatusDistribution from '@/Components/dashboard/StatusDistribution';
import EmptyDashboardState from '@/Components/dashboard/EmptyDashboardState';
import { type AlertItem, type QueueItem } from '@/Components/dashboard/AttentionPanel';
import DashboardTabs, { useDashboardTab, type DashboardTab } from '@/Components/dashboard/DashboardTabs';
import ProviderRanking from '@/Components/dashboard/ProviderRanking';
import CardLifecycleFunnel from '@/Components/dashboard/CardLifecycleFunnel';
import { MultiSeriesLineChart, SimpleBarChart, SimpleLineChart } from '@/Components/dashboard/charts/SimpleCharts';
import { statusLabelKey } from '@/Components/ServiceFeedback/feedbackUi';
import DashboardOverview from '@/Components/dashboard/DashboardOverview';
import DashboardBriefing from '@/Components/dashboard/DashboardBriefing';
import type { PageProps } from '@/types';

export interface KpiItem {
    key: string;
    labelKey: string;
    value: string | number;
    valueFormatted: string;
    trend?: number | null;
    trendDirection?: 'up' | 'down' | 'flat' | null;
    comparisonLabelKey?: string | null;
    href?: string | null;
    icon?: 'users' | 'card' | 'building' | 'layers' | 'shield' | 'queue' | 'alert' | 'transfer' | 'coverage' | 'activity' | 'primary';
    tone?: 'primary' | 'success' | 'warning' | 'critical' | 'neutral';
    /**
     * `headline` is the top strip; `overflow` is a headline card demoted
     * because the strip was full; anything else names the tab that renders it.
     * Assigned by DashboardMetricService.
     */
    group?: string;
}

interface KeyValueDatum {
    key: string;
    value: number;
}

interface LabelValueDatum {
    label: string;
    value: number;
}

export interface DashboardProps {
    backupHealth?: BackupHealth | null;
    header: DashboardHeaderData;
    filters: {
        dateRange: string;
        dateFrom: string;
        dateTo: string;
        organizationId: string | null;
        organizationOptions: { id: string; name: string; code: string }[];
    };
    can: Record<string, boolean>;
    kpis: KpiItem[];
    cards: Record<string, Record<string, string | number | null>>;
    charts: Record<string, KeyValueDatum[] | LabelValueDatum[]>;
    workflowQueues: QueueItem[];
    alerts: AlertItem[];
    recentActivity: Array<{
        id: string;
        event: string;
        actor: string;
        subject: string;
        timestamp: string | null;
        severity: 'info' | 'warning' | 'critical';
    }>;
    meta: {
        scope: {
            providerOnly: boolean;
            globalAccess: boolean;
        };
        /** Set while no structure version is approved and institution totals come from the latest draft. */
        unpublishedStructureVersion?: { id: string; version_name: string; canView: boolean } | null;
    };
}

const REFRESHED_PROPS = ['kpis', 'cards', 'charts', 'alerts', 'workflowQueues', 'recentActivity', 'header', 'backupHealth'] as const;

function keyLabel(t: (key: string) => string, prefix: string) {
    return (key: string): string => {
        const translated = t(`${prefix}.${key}`);
        return translated === `${prefix}.${key}` ? key.replace(/_/g, ' ') : translated;
    };
}

export default function Dashboard({
    backupHealth,
    header,
    filters,
    can,
    kpis,
    cards,
    charts,
    workflowQueues,
    alerts,
    recentActivity,
    meta,
}: DashboardProps) {
    const { t } = useLocale();
    const { getString, getNumber } = useSystemSettings();
    const permissions = usePage<PageProps>().props.auth?.permissions ?? [];
    const [refreshing, setRefreshing] = useState(false);
    const refreshingRef = useRef(false);

    /*
     * `appearance.dashboard_layout`.
     *
     * `compact` keeps the operational readout — what needs attention, the
     * headline figures, the stat tiles — and drops the charts. It is for a
     * duty desk that wants numbers on a wall display, not analysis.
     */
    const showCharts = getString('appearance.dashboard_layout', 'executive') !== 'compact';

    /*
     * `appearance.dashboard_refresh_seconds`.
     *
     * A partial reload: only the data props are refetched. `router.reload`
     * already preserves scroll position and component state, so a dashboard
     * left open on a wall display stays current without yanking the page out
     * from under anyone reading it, and the open tab does not reset.
     *
     * The registry clamps the value to 15–3600.
     */
    const refreshSeconds = getNumber('appearance.dashboard_refresh_seconds', 60);

    const refreshDashboard = useCallback(() => {
        if (refreshingRef.current) return;

        refreshingRef.current = true;
        setRefreshing(true);
        router.reload({
            only: [...REFRESHED_PROPS],
            // Background refresh: must not keep an idle session alive.
            headers: { 'X-Activity': 'passive' },
            onFinish: () => {
                refreshingRef.current = false;
                setRefreshing(false);
            },
        });
    }, []);

    useEffect(() => {
        if (!Number.isFinite(refreshSeconds) || refreshSeconds < 15) return;

        const id = window.setInterval(() => {
            /* Skip while the tab is hidden — no point polling a screen nobody
               is looking at, and it keeps idle sessions off the database. */
            if (document.hidden) return;

            refreshDashboard();
        }, refreshSeconds * 1000);

        return () => window.clearInterval(id);
    }, [refreshDashboard, refreshSeconds]);

    /**
     * Two charts side by side on wide screens, stacked below — and nothing at
     * all under the `compact` layout, which is how that setting takes effect.
     *
     * `items-start` matters: without it the grid stretches every card to the
     * tallest in the row, so a card whose only content is "no data" rendered
     * as a 340px empty rectangle purely to match the chart beside it.
     */
    const ChartRow = ({ children, full = false }: { children: React.ReactNode; full?: boolean }) =>
        showCharts ? (
            <div className={`grid items-start gap-4 ${full ? '' : 'xl:grid-cols-2'}`}>{children}</div>
        ) : null;

    // A figure that was never loaded is null, not 0: the StatTile renders an
    // em dash for it so a real zero stays distinguishable from missing data.
    const cardStatusSeries = charts.cardsByStatus as KeyValueDatum[] | undefined;
    const cardStatusCount = (key: string): number | null => {
        if (!cardStatusSeries) return null;

        return cardStatusSeries.find((row) => row.key === key)?.value ?? 0;
    };
    const numberOrNull = (value: string | number | null | undefined): number | null =>
        value === null || value === undefined ? null : Number(value);

    const employeeStatusLabel = keyLabel(t, 'status');
    const occupancyLabel = keyLabel(t, 'common');
    const verificationLabel = keyLabel(t, 'dashboard.verificationResults');

    const priorityKeys = ['activeEmployees', 'totalPositions', 'activeIdCards', 'pendingCardRequests'];
    const prioritized = priorityKeys.flatMap((key) => kpis.filter((kpi) => kpi.key === key));
    const headlineKpis = [...prioritized, ...kpis.filter((kpi) => !priorityKeys.includes(kpi.key))].slice(0, 4);
    const employeeKpis = kpis.filter((kpi) => ['activeEmployees', 'registeredEmployees', 'dataQualityWarnings'].includes(kpi.key));
    const structureKpis = kpis.filter((kpi) => kpi.group === 'organizations' || kpi.group === 'positions');
    const kpisForGroup = (group: string) => kpis.filter((kpi) => kpi.group === group);

    const registrations = (charts.employeeRegistrationsTrend as LabelValueDatum[] | undefined)?.map((row) => row.value) ?? null;
    const sparkFor = (key: string): number[] | null => (['activeEmployees', 'registeredEmployees'].includes(key) ? registrations : null);

    const renderKpi = (kpi: KpiItem, featured = false) => (
        <KpiCard
            key={kpi.key}
            title={t(kpi.labelKey)}
            value={kpi.valueFormatted}
            icon={kpi.icon}
            tone={kpi.tone}
            trend={kpi.trend}
            trendDirection={kpi.trendDirection}
            comparisonLabel={kpi.comparisonLabelKey ? t(kpi.comparisonLabelKey) : null}
            href={kpi.href ?? null}
            featured={featured}
            spark={sparkFor(kpi.key)}
        />
    );

    /** A group's own KPI tiles, above its charts. Renders nothing when empty. */
    const GroupMetrics = ({ group }: { group: string }) => {
        const items = kpisForGroup(group);
        if (items.length === 0) return null;

        return <MetricGrid count={items.length}>{items.map((kpi) => renderKpi(kpi))}</MetricGrid>;
    };

    /*
     * Tabs are built from permissions, so a viewer never sees an empty panel
     * and never sees a tab they cannot use. Order follows how often each area
     * is opened, not the order the tables happen to be defined in.
     */
    const canStructure = can.organizations || can.positions;
    const canIdentity = can.cards || can.verification || can.nfc;
    const canServices = can.entitlements || can.transactions || can.providers || can.serviceFeedback || can.tipOffs || can.complaints;
    const canSystem = can.integration;
    const canWorkDays = can.leave || can.attendance;

    // A viewer who holds only the report grant is sent to the report, not to
    // a register that would refuse them.
    const leaveHref = permissions.includes('leave.reports.view') && !permissions.includes('leave.view_org')
        ? route('leave.reports') : route('leave.requests.index');
    const attendanceHref = permissions.includes('attendance.reports.view') && !permissions.includes('attendance.view_org')
        ? route('attendance.report') : route('attendance.index');

    const tabs: DashboardTab[] = [
        ...(can.employees || can.positions || can.cards || can.verification || can.nfc || can.audit || can.organizations || kpis.length > 0
            ? [{ id: 'overview', label: t('dashboard.navigationOverview') }] : []),
        ...(can.employees || can.transfers ? [{ id: 'workforce', label: t('dashboard.tabs.workforce') }] : []),
        ...(canWorkDays ? [{ id: 'workdays', label: t('dashboard.tabs.workdays') }] : []),
        ...(canStructure ? [{ id: 'structure', label: t('dashboard.tabs.structure') }] : []),
        ...(canIdentity ? [{ id: 'identity', label: t('dashboard.tabs.identity') }] : []),
        ...(canServices ? [{ id: 'services', label: t('dashboard.tabs.services') }] : []),
        ...(canSystem ? [{ id: 'system', label: t('dashboard.tabs.system') }] : []),
    ];

    const [activeTab, setActiveTab] = useDashboardTab(tabs);

    const panelProps = (id: string) => ({
        role: 'tabpanel' as const,
        id: `dashboard-panel-${id}`,
        'aria-labelledby': `dashboard-tab-${id}`,
        className: 'space-y-5',
    });

    const backupUrgent = backupHealth?.enforced === true && backupHealth.overall_status === 'CRITICAL';

    return (
        <AuthenticatedLayout header={<DashboardHeader header={header} refreshing={refreshing} onRefresh={refreshDashboard} filters={<DateRangeFilter filters={filters} t={t} />} />}>
            <Head title={t('dashboard.title')} />

            <div className="min-w-0 space-y-5">
                {meta.unpublishedStructureVersion && (
                    <div role="status" className="flex flex-col gap-2 rounded-card border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200">
                        <p>{t('dashboard.draftStructureWarning').replace('{name}', meta.unpublishedStructureVersion.version_name)}</p>
                        {meta.unpublishedStructureVersion.canView && (
                            <Link href={route('hierarchy-versions.show', meta.unpublishedStructureVersion.id)} className="shrink-0 font-semibold underline underline-offset-2">
                                {t('dashboard.openStructureVersion')}
                            </Link>
                        )}
                    </div>
                )}
                {/* A production backup incident outranks the headline figures; otherwise backups follow them. */}
                {backupUrgent && <BackupHealthCard status={backupHealth} />}
                {kpis.length > 0 && <DashboardBriefing alerts={alerts} queues={workflowQueues} kpis={kpis} />}
                <section aria-labelledby="dashboard-overview-title" className="space-y-3">
                    <h2
                        id="dashboard-overview-title"
                        className="sr-only"
                    >
                        {t('dashboard.overview')}
                    </h2>

                    <div className="space-y-5">
                        {kpis.length > 0 ? (
                            <>
                                {headlineKpis.length > 0 && (
                                    <MetricGrid count={headlineKpis.length} variant="featured">
                                        {headlineKpis.map((kpi, index) => renderKpi(kpi, index === 0))}
                                    </MetricGrid>
                                )}
                            </>
                        ) : !Object.values(can).some(Boolean) ? (
                            <EmptyDashboardState title={t('dashboard.noDashboardData')} />
                        ) : null}
                    </div>
                </section>

                <DashboardTabs tabs={tabs} activeId={activeTab} onChange={setActiveTab} label={t('dashboard.title')} variant="pill" />

                {activeTab === 'overview' && (
                    <div {...panelProps('overview')}>
                        <DashboardOverview
                            can={can} cards={cards} charts={charts} kpis={kpis}
                            alerts={alerts} workflowQueues={workflowQueues}
                            recentActivity={recentActivity} header={header} filters={filters}
                            showCharts={showCharts} onNavigate={setActiveTab}
                            backupHealth={backupUrgent ? null : backupHealth} permissions={permissions}
                        />
                    </div>
                )}

                {/* ── Workforce ──────────────────────────────────────────── */}
                {activeTab === 'workforce' && (
                    <div {...panelProps('workforce')}>
                        {can.employees && (
                            <MetricGrid count={employeeKpis.length}>
                                {employeeKpis.map((kpi) => renderKpi(kpi))}
                            </MetricGrid>
                        )}

                        {can.employees && (
                            <>
                                <ChartRow>
                                    <ChartCard title={t('dashboard.employeesByAge')}>
                                        <SimpleBarChart
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.employeesByAge as KeyValueDatum[]) ?? []}
                                            labelFor={keyLabel(t, 'dashboard.ageGroups')}
                                        />
                                    </ChartCard>
                                    <ChartCard title={t('dashboard.employeesBySex')}>
                                        <StatusDistribution
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.employeesBySex as KeyValueDatum[]) ?? []}
                                            labelFor={keyLabel(t, 'dashboard.sexGroups')}
                                        />
                                    </ChartCard>
                                </ChartRow>
                                <ChartRow full>
                                    <ChartCard title={t('dashboard.employeesByEmploymentType')}>
                                        <StatusDistribution
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.employeesByEmploymentType as KeyValueDatum[]) ?? []}
                                            labelFor={(key) => key === 'unknown' ? t('dashboard.unknown') : t(`employees.employmentType_${key}`)}
                                        />
                                    </ChartCard>
                                </ChartRow>
                                <ChartRow>
                                    <ChartCard title={t('dashboard.employeesByStatus')}>
                                        <StatusDistribution
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.employeesByStatus as KeyValueDatum[]) ?? []}
                                            labelFor={employeeStatusLabel}
                                        />
                                    </ChartCard>
                                    <ChartCard title={t('dashboard.kpis.registeredEmployees')}>
                                        <SimpleLineChart
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.employeeRegistrationsTrend as LabelValueDatum[]) ?? []}
                                        />
                                    </ChartCard>
                                </ChartRow>

                                <ChartRow>
                                    <ChartCard title={t('dashboard.employeesByOrganizationType')}>
                                        <SimpleBarChart
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.employeesByOrganizationType as KeyValueDatum[]) ?? []}
                                            labelFor={(value) => value}
                                        />
                                    </ChartCard>
                                    <ChartCard title={t('dashboard.dataQualityTitle')}>
                                        {/* Exact counts, not proportions — a progress
                                            bar would misrepresent them. */}
                                        <StatTileGroup
                                            columns={3}
                                            stats={[
                                                { key: 'dupes', label: t('dashboard.kpis.dataQualityWarnings'), value: numberOrNull(cards.employees?.duplicateWarnings), tone: 'warning' },
                                                { key: 'photos', label: t('dashboard.missingPhotos'), value: numberOrNull(cards.employees?.missingPhotoCount), tone: 'warning' },
                                                { key: 'docs', label: t('dashboard.missingDocuments'), value: numberOrNull(cards.employees?.missingDocumentCount), tone: 'warning' },
                                                { key: 'score', label: t('dashboard.averageDataQualityScore'), value: numberOrNull(cards.employees?.averageDataQualityScore), tone: 'neutral' },
                                            ] satisfies Stat[]}
                                        />
                                    </ChartCard>
                                </ChartRow>
                            </>
                        )}

                        {can.transfers && (
                            <ChartRow>
                                <ChartCard title={t('dashboard.transfersByStatus')}>
                                    <SimpleBarChart
                                        emptyTitle={t('dashboard.noData')}
                                        data={(charts.transfersByStatus as KeyValueDatum[]) ?? []}
                                        labelFor={employeeStatusLabel}
                                    />
                                </ChartCard>
                                <ChartCard title={t('dashboard.transferAgingTitle')}>
                                    <SimpleBarChart
                                        emptyTitle={t('dashboard.noData')}
                                        data={(charts.transferAging as KeyValueDatum[]) ?? []}
                                        labelFor={(value) => t(`dashboard.transferAging.${value}`)}
                                    />
                                </ChartCard>
                            </ChartRow>
                        )}
                    </div>
                )}

                {/* ── Working days: leave and attendance ─────────────────── */}
                {activeTab === 'workdays' && (
                    <div {...panelProps('workdays')}>
                        {can.leave && cards.leave && (<>
                            <ServiceGroupHeading title={t('dashboard.workDays.leave')} href={leaveHref} linkLabel={t('dashboard.workDays.openLeave')} />
                            <StatTileGroup
                                stats={[
                                    { key: 'onLeaveToday', label: t('dashboard.workDays.onLeaveToday'), value: numberOrNull(cards.leave.onLeaveToday), tone: 'neutral', href: leaveHref },
                                    { key: 'leaveAwaiting', label: t('dashboard.workDays.awaitingDecision'), value: numberOrNull(cards.leave.awaitingDecision), tone: Number(cards.leave.awaitingDecision ?? 0) > 0 ? 'warning' : 'neutral', href: leaveHref },
                                    { key: 'leaveWaitingLong', label: t('dashboard.workDays.waitingLong'), value: numberOrNull(cards.leave.waitingLong), tone: Number(cards.leave.waitingLong ?? 0) > 0 ? 'critical' : 'neutral', href: leaveHref },
                                    { key: 'leaveRequests', label: t('dashboard.workDays.requestsInPeriod'), value: numberOrNull(cards.leave.requestsInPeriod), tone: 'neutral', href: leaveHref },
                                ] satisfies Stat[]}
                            />
                            <ChartRow>
                                <ChartCard title={t('dashboard.workDays.leaveRequestsByStatus')}>
                                    <StatusDistribution
                                        emptyTitle={t('dashboard.noData')}
                                        data={(charts.leaveRequestsByStatus as KeyValueDatum[]) ?? []}
                                        labelFor={keyLabel(t, 'dashboard.workDays.leaveStatus')}
                                    />
                                </ChartCard>
                                <ChartCard title={t('dashboard.workDays.leaveRequestsByType')}>
                                    <SimpleBarChart
                                        emptyTitle={t('dashboard.noData')}
                                        data={(charts.leaveRequestsByType as KeyValueDatum[]) ?? []}
                                        labelFor={(value) => value}
                                    />
                                </ChartCard>
                            </ChartRow>
                        </>)}

                        {can.attendance && cards.attendance && (<>
                            <ServiceGroupHeading title={t('dashboard.workDays.attendance')} href={attendanceHref} linkLabel={t('dashboard.workDays.openAttendance')} />
                            <StatTileGroup
                                stats={[
                                    { key: 'attendedToday', label: t('dashboard.workDays.attendedToday'), value: numberOrNull(cards.attendance.attendedToday), tone: 'success', href: attendanceHref },
                                    { key: 'lateToday', label: t('dashboard.workDays.lateToday'), value: numberOrNull(cards.attendance.lateToday), tone: Number(cards.attendance.lateToday ?? 0) > 0 ? 'warning' : 'neutral', href: attendanceHref },
                                    { key: 'absentDays', label: t('dashboard.workDays.absentDays'), value: numberOrNull(cards.attendance.absentDays), tone: Number(cards.attendance.absentDays ?? 0) > 0 ? 'critical' : 'neutral', href: attendanceHref },
                                    { key: 'incompleteDays', label: t('dashboard.workDays.incompleteDays'), value: numberOrNull(cards.attendance.incompleteDays), tone: Number(cards.attendance.incompleteDays ?? 0) > 0 ? 'warning' : 'neutral', href: attendanceHref },
                                ] satisfies Stat[]}
                            />
                            <ChartRow full>
                                <ChartCard title={t('dashboard.workDays.attendanceByStatus')}>
                                    <StatusDistribution
                                        emptyTitle={t('dashboard.noData')}
                                        data={(charts.attendanceByStatus as KeyValueDatum[]) ?? []}
                                        labelFor={keyLabel(t, 'dashboard.workDays.attendanceStatus')}
                                    />
                                </ChartCard>
                            </ChartRow>
                        </>)}
                    </div>
                )}

                {/* ── Structure ──────────────────────────────────────────── */}
                {activeTab === 'structure' && (
                    <div {...panelProps('structure')}>
                        {structureKpis.length > 0 && (
                            <MetricGrid count={structureKpis.length} variant="featured">
                                {structureKpis.map((kpi) => renderKpi(kpi))}
                            </MetricGrid>
                        )}

                        {can.organizations && (
                            <ChartRow>
                                <ChartCard title={t('dashboard.organizationsByType')}>
                                    <SimpleBarChart
                                        emptyTitle={t('dashboard.noData')}
                                        data={(charts.organizationsByType as KeyValueDatum[]) ?? []}
                                        labelFor={(value) => value}
                                    />
                                </ChartCard>
                                <ChartCard title={t('dashboard.organizationsByStatus')}>
                                    <StatusDistribution
                                        emptyTitle={t('dashboard.noData')}
                                        data={(charts.organizationsByStatus as KeyValueDatum[]) ?? []}
                                        labelFor={employeeStatusLabel}
                                    />
                                </ChartCard>
                            </ChartRow>
                        )}

                        {can.positions && (
                            <>
                                <ChartRow>
                                    <ChartCard title={t('dashboard.positionsByGradeLevel')}>
                                        <SimpleBarChart
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.positionsByGradeLevel as KeyValueDatum[]) ?? []}
                                            labelFor={(value) => value}
                                        />
                                    </ChartCard>
                                    <ChartCard title={t('dashboard.positionOccupancy')}>
                                        <StatusDistribution
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.positionsByOccupancy as KeyValueDatum[]) ?? []}
                                            labelFor={occupancyLabel}
                                        />
                                    </ChartCard>
                                </ChartRow>
                                <ChartRow full>
                                    <ChartCard title={t('dashboard.positionsByJobFamily')}>
                                        <SimpleBarChart
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.positionsByJobFamily as KeyValueDatum[]) ?? []}
                                            labelFor={(value) => value}
                                        />
                                    </ChartCard>
                                </ChartRow>
                            </>
                        )}
                    </div>
                )}

                {/* ── Identity & Access ──────────────────────────────────── */}
                {activeTab === 'identity' && (
                    <div {...panelProps('identity')}>
                        <GroupMetrics group="cards" />
                        <GroupMetrics group="verification" />

                        {can.cards && (
                            <>
                                <StatTileGroup
                                    stats={[
                                        { key: 'active', label: t('dashboard.cardStates.active'), value: cardStatusCount('active'), tone: 'success', href: route('id-cards.index', { status: 'active' }) },
                                        { key: 'expiringSoon', label: t('dashboard.cardStates.expiringSoon'), value: numberOrNull(cards.cards?.expiringSoonCount), tone: 'warning' },
                                        { key: 'expired', label: t('dashboard.cardStates.expired'), value: cardStatusCount('expired'), tone: 'critical' },
                                        { key: 'lost', label: t('dashboard.cardStates.lost'), value: cardStatusCount('lost'), tone: 'critical' },
                                        { key: 'revoked', label: t('dashboard.cardStates.revoked'), value: cardStatusCount('revoked'), tone: 'critical' },
                                        { key: 'replaced', label: t('dashboard.cardStates.replaced'), value: cardStatusCount('replaced'), tone: 'neutral' },
                                        { key: 'printBatches', label: t('dashboard.cardStates.pendingPrintBatches'), value: numberOrNull(cards.cards?.pendingPrintBatches), tone: 'neutral' },
                                    ] satisfies Stat[]}
                                />
                                <ChartRow>
                                    <ChartCard title={t('dashboard.cardsByStatus')}>
                                        <StatusDistribution
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.cardsByStatus as KeyValueDatum[]) ?? []}
                                            labelFor={employeeStatusLabel}
                                        />
                                    </ChartCard>
                                    <ChartCard title={t('dashboard.lifecycleFunnel')}>
                                        <CardLifecycleFunnel data={(charts.cardLifecycleFunnel as KeyValueDatum[]) ?? []} t={t} />
                                    </ChartCard>
                                </ChartRow>
                            </>
                        )}

                        {can.verification && (
                            <>
                                <ChartRow>
                                    <ChartCard title={t('dashboard.verificationResultsTitle')}>
                                        <StatusDistribution
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.verificationAllowedDenied as KeyValueDatum[]) ?? []}
                                            labelFor={verificationLabel}
                                        />
                                    </ChartCard>
                                    <ChartCard title={t('dashboard.topDenialReasons')}>
                                        <SimpleBarChart
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.denialReasons as KeyValueDatum[]) ?? []}
                                            labelFor={(value) => value}
                                        />
                                    </ChartCard>
                                </ChartRow>
                                <ChartRow full>
                                    <ChartCard title={t('dashboard.verificationTrend')}>
                                        <SimpleLineChart
                                            emptyTitle={t('dashboard.noData')}
                                            data={(charts.verificationTrend as LabelValueDatum[]) ?? []}
                                        />
                                    </ChartCard>
                                </ChartRow>
                            </>
                        )}

                        {/* NFC is a separate credential from the QR code: its counts
                            are reported on their own and never merged with card
                            verification figures. */}
                        {can.nfc && cards.nfc && (
                            <StatTileGroup
                                stats={[
                                    { key: 'nfcActive', label: t('dashboard.nfc.active'), value: numberOrNull(cards.nfc.active), tone: 'success', href: route('nfc-management.credentials.index', { status: 'active' }) },
                                    { key: 'nfcPending', label: t('dashboard.nfc.pending'), value: numberOrNull(cards.nfc.pending), tone: 'warning', href: route('nfc-management.credentials.index', { status: 'pending' }) },
                                    { key: 'nfcSuspended', label: t('dashboard.nfc.suspended'), value: numberOrNull(cards.nfc.suspended), tone: 'warning', href: route('nfc-management.credentials.index', { status: 'suspended' }) },
                                    { key: 'nfcRevoked', label: t('dashboard.nfc.revoked'), value: numberOrNull(cards.nfc.revoked), tone: 'critical', href: route('nfc-management.credentials.index', { status: 'revoked' }) },
                                    { key: 'nfcLost', label: t('dashboard.nfc.lost'), value: numberOrNull(cards.nfc.lost), tone: 'critical' },
                                    { key: 'nfcTerminals', label: t('dashboard.nfc.activeTerminals'), value: numberOrNull(cards.nfc.activeTerminals), tone: 'neutral', href: route('nfc-management.terminals.index') },
                                    { key: 'nfcTerminalsOffline', label: t('dashboard.nfc.inactiveTerminals'), value: numberOrNull(cards.nfc.inactiveTerminals), tone: 'warning' },
                                    { key: 'nfcToday', label: t('dashboard.nfc.verificationsToday'), value: numberOrNull(cards.nfc.verificationsToday), tone: 'neutral', href: route('nfc-management.logs.index') },
                                ] satisfies Stat[]}
                            />
                        )}
                    </div>
                )}

                {/* ── Services ───────────────────────────────────────────── */}
                {activeTab === 'services' && (
                    <div {...panelProps('services')}>
                        <GroupMetrics group="entitlements" />
                        <GroupMetrics group="transactions" />

                        {can.serviceFeedback && cards.feedback && (<>
                            <ServiceGroupHeading title={t('dashboard.serviceGroups.feedback')} href={route('service-feedback.admin.dashboard')} linkLabel={t('dashboard.serviceGroups.open')} />
                            <StatTileGroup
                                stats={[
                                    { key: 'feedbackTotal', label: t('dashboard.feedback.total'), value: numberOrNull(cards.feedback.total), tone: 'neutral', href: route('service-feedback.admin.dashboard') },
                                    { key: 'feedbackAverage', label: t('dashboard.feedback.averageSatisfaction'), value: numberOrNull(cards.feedback.averageSatisfaction), tone: 'success', href: route('service-feedback.admin.reports') },
                                    { key: 'feedbackLow', label: t('dashboard.feedback.lowRatingPending'), value: numberOrNull(cards.feedback.lowRatingPending), tone: Number(cards.feedback.lowRatingPending ?? 0) > 0 ? 'warning' : 'neutral', href: route('service-feedback.admin.index') },
                                    { key: 'feedbackPending', label: t('dashboard.feedback.pendingReview'), value: numberOrNull(cards.feedback.pendingReview), tone: Number(cards.feedback.pendingReview ?? 0) > 0 ? 'warning' : 'neutral', href: route('service-feedback.admin.index') },
                                ] satisfies Stat[]}
                            />
                        </>)}

                        {/* Tip-offs are reports received, not findings: counts only, safe on a wall display. */}
                        {can.tipOffs && cards.tipOffs && (<>
                            <ServiceGroupHeading title={t('dashboard.serviceGroups.tipOffs')} href={route('tip-offs.dashboard')} linkLabel={t('dashboard.serviceGroups.open')} />
                            <StatTileGroup
                                stats={[
                                    { key: 'tipOffTotal', label: t('dashboard.tipOffs.total'), value: numberOrNull(cards.tipOffs.total), tone: 'neutral', href: route('tip-offs.cases.index') },
                                    { key: 'tipOffCorruption', label: t('dashboard.tipOffs.corruption'), value: numberOrNull(cards.tipOffs.corruption), tone: 'neutral', href: route('tip-offs.cases.index', { tip_type: 'CORRUPTION' }) },
                                    { key: 'tipOffImproper', label: t('dashboard.tipOffs.improperPractice'), value: numberOrNull(cards.tipOffs.improperPractice), tone: 'neutral', href: route('tip-offs.cases.index', { tip_type: 'IMPROPER_PRACTICE' }) },
                                    { key: 'tipOffUnrouted', label: t('dashboard.tipOffs.awaitingRouting'), value: numberOrNull(cards.tipOffs.awaitingRouting), tone: Number(cards.tipOffs.awaitingRouting ?? 0) > 0 ? 'warning' : 'neutral', href: route('tip-offs.cases.index', { status: 'unrouted' }) },
                                ] satisfies Stat[]}
                            />
                        </>)}

                        {/* Public complaints, likewise counts only. */}
                        {can.complaints && cards.complaints && (<>
                            <ServiceGroupHeading title={t('dashboard.serviceGroups.complaints')} href={route('public-complaints.dashboard')} linkLabel={t('dashboard.serviceGroups.open')} />
                            <StatTileGroup
                                stats={[
                                    { key: 'complaintTotal', label: t('dashboard.complaints.total'), value: numberOrNull(cards.complaints.total), tone: 'neutral', href: route('public-complaints.cases.index') },
                                    { key: 'complaintOpen', label: t('dashboard.complaints.open'), value: numberOrNull(cards.complaints.open), tone: 'neutral', href: route('public-complaints.cases.index') },
                                    { key: 'complaintUnrouted', label: t('dashboard.complaints.awaitingRouting'), value: numberOrNull(cards.complaints.awaitingRouting), tone: Number(cards.complaints.awaitingRouting ?? 0) > 0 ? 'warning' : 'neutral', href: route('public-complaints.unrouted') },
                                    { key: 'complaintClosed', label: t('dashboard.complaints.closed'), value: numberOrNull(cards.complaints.closed), tone: 'success', href: route('public-complaints.cases.index', { status: 'closed' }) },
                                ] satisfies Stat[]}
                            />
                        </>)}

                        {(can.serviceFeedback || can.tipOffs || can.complaints) && (<>
                            <ChartRow full>
                                <ChartCard title={t('dashboard.sections.publicVoiceTrend')}>
                                    <MultiSeriesLineChart
                                        emptyTitle={t('dashboard.noData')}
                                        data={(charts.publicVoiceTrend as unknown as Array<Record<string, string | number>> | undefined) ?? []}
                                        xKey="label"
                                        series={[
                                            ...(can.serviceFeedback ? [{ key: 'feedback', label: t('dashboard.serviceGroups.feedback') }] : []),
                                            ...(can.tipOffs ? [{ key: 'suggestion', label: t('dashboard.serviceGroups.tipOffs') }] : []),
                                            ...(can.complaints ? [{ key: 'complaint', label: t('dashboard.serviceGroups.complaints') }] : []),
                                        ]}
                                    />
                                </ChartCard>
                            </ChartRow>
                            <ChartRow>
                                {can.serviceFeedback && (
                                    <ChartCard title={t('dashboard.sections.feedbackByRating')}>
                                        <SimpleBarChart
                                            emptyTitle={t('dashboard.noData')}
                                            data={((charts.feedbackByRating as KeyValueDatum[]) ?? []).some((bar) => bar.value > 0) ? (charts.feedbackByRating as KeyValueDatum[]) : []}
                                            labelFor={(value) => `${value} ★`}
                                        />
                                    </ChartCard>
                                )}
                                {can.tipOffs && (
                                    <ChartCard title={t('dashboard.sections.tipOffsByStatus')}>
                                        <StatusDistribution emptyTitle={t('dashboard.noData')} data={(charts.tipOffsByStatus as KeyValueDatum[]) ?? []} labelFor={(status) => t(statusLabelKey(status))} />
                                    </ChartCard>
                                )}
                                {can.complaints && (
                                    <ChartCard title={t('dashboard.sections.complaintsByStatus')}>
                                        <StatusDistribution emptyTitle={t('dashboard.noData')} data={(charts.complaintsByStatus as KeyValueDatum[]) ?? []} labelFor={(status) => t(statusLabelKey(status))} />
                                    </ChartCard>
                                )}
                            </ChartRow>
                        </>)}

                        <ChartRow>
                            {can.entitlements && (
                                <ChartCard title={t('dashboard.sections.serviceEntitlements')}>
                                    <SimpleBarChart
                                        emptyTitle={t('dashboard.noData')}
                                        data={(charts.entitlementsByServiceType as KeyValueDatum[]) ?? []}
                                        labelFor={(value) => value}
                                    />
                                </ChartCard>
                            )}
                            {can.transactions && (
                                <ChartCard title={t('dashboard.sections.serviceTransactions')}>
                                    <SimpleLineChart
                                        emptyTitle={t('dashboard.noData')}
                                        data={(charts.serviceTransactionsTrend as LabelValueDatum[]) ?? []}
                                    />
                                </ChartCard>
                            )}
                        </ChartRow>

                        <ChartRow>
                            {(can.providers || can.transactions) && (
                                <ChartCard title={t('dashboard.sections.providerOverview')}>
                                    <ProviderRanking data={(charts.providersTopUsage as KeyValueDatum[]) ?? []} emptyTitle={t('dashboard.noData')} />
                                </ChartCard>
                            )}
                            {can.transactions && (
                                <ChartCard title={t('dashboard.transactionsByStatus')}>
                                    <StatusDistribution
                                            emptyTitle={t('dashboard.noData')}
                                        data={(charts.transactionsByStatus as KeyValueDatum[]) ?? []}
                                        labelFor={employeeStatusLabel}
                                    />
                                </ChartCard>
                            )}
                        </ChartRow>
                    </div>
                )}

                {/* ── System ─────────────────────────────────────────────── */}
                {activeTab === 'system' && (
                    <div {...panelProps('system')}>
                        {can.integration && cards.integration && (
                            <StatTileGroup
                                columns={3}
                                stats={[
                                    { key: 'apps', label: t('dashboard.integration.activeApplications'), value: numberOrNull(cards.integration.activeApplications), tone: 'neutral' },
                                    { key: 'tokens', label: t('dashboard.integration.activeTokens'), value: numberOrNull(cards.integration.activeTokens), tone: 'neutral' },
                                    { key: 'endpoints', label: t('dashboard.integration.activeEndpoints'), value: numberOrNull(cards.integration.activeEndpoints), tone: 'neutral' },
                                    { key: 'requests', label: t('dashboard.integration.requestsToday'), value: numberOrNull(cards.integration.requestsToday), tone: 'neutral' },
                                    { key: 'failed', label: t('dashboard.integration.failedToday'), value: numberOrNull(cards.integration.failedToday), tone: Number(cards.integration.failedToday ?? 0) > 0 ? 'critical' : 'neutral' },
                                ] satisfies Stat[]}
                            />
                        )}

                    </div>
                )}

                {meta.scope.providerOnly && (
                    <p className="rounded-panel border border-(--app-border) bg-(--app-surface) px-4 py-3 text-sm text-(--app-muted-foreground)">
                        {t('dashboard.providerScopeNotice')}
                    </p>
                )}
            </div>
        </AuthenticatedLayout>
    );
}

/** Names one module's tiles on the Services tab and links to that module's own dashboard. */
function ServiceGroupHeading({ title, href, linkLabel }: { title: string; href: string; linkLabel: string }) {
    return (
        <div className="flex flex-wrap items-baseline justify-between gap-2">
            <h3 className="text-[15px] font-semibold text-(--app-foreground)">{title}</h3>
            <Link href={href} className="text-[13px] font-semibold text-primary hover:underline">{linkLabel} →</Link>
        </div>
    );
}
