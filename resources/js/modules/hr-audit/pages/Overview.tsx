import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import { Table, TableCard, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    FindingBadges, Notice, SectionNav, SeverityBadge, SEVERITIES, cardCls, linkCls, mutedCls, sectionTitleCls, useHrAudit,
    type Bilingual, type EngagementStatus, type FindingRow, type FindingStatus, type Powers, type Severity,
} from '@/modules/hr-audit/lib';
import { Head, Link } from '@inertiajs/react';
import type { JSX } from 'react';

interface Props {
    hrAuditCan: Powers;
    hrAuditState: { unit_chosen: boolean; role_idle: boolean; checks_run_at: string | null };
    hrAuditFigures: {
        findings_by_status: Partial<Record<FindingStatus, number>>;
        open_by_severity: Partial<Record<Severity, number>>;
        overdue: number;
        escalated: number;
        repeat_open: number;
        engagements_by_status: Partial<Record<EngagementStatus, number>> | null;
        observations_open: number | null;
        open_by_institution: Array<Bilingual & { id: string; open: number }>;
    };
    hrAuditOverdue: FindingRow[];
}

const OPEN: FindingStatus[] = ['issued', 'responded', 'action', 'implemented'];

function Tile({ label, value, href, alert = false }: { label: string; value: number; href?: string; alert?: boolean }): JSX.Element {
    const body = (
        <>
            <div className={cx(mutedCls, 'text-xs')}>{label}</div>
            <div className={cx('mt-1 text-2xl font-semibold', alert && value > 0 ? 'text-red-700 dark:text-red-300' : 'text-(--app-foreground)')}>{value}</div>
        </>
    );
    const cls = 'rounded-panel border border-(--app-border) bg-(--app-surface) p-4 text-start';

    return href ? <Link href={href} className={cx(cls, 'transition hover:border-primary')}>{body}</Link> : <div className={cls}>{body}</div>;
}

export default function Overview({ hrAuditCan: can, hrAuditState: state, hrAuditFigures: figures, hrAuditOverdue: overdue }: Props): JSX.Element {
    const { ha, name, date, dateTime } = useHrAudit();
    const count = (status: FindingStatus): number => figures.findings_by_status[status] ?? 0;
    const open = OPEN.reduce((sum, status) => sum + count(status), 0);
    const findings = (query: Record<string, string | number>): string => route('hr-audit.findings.index', query);

    return (
        <AuthenticatedLayout header={<PageHeader title={ha('overview.title')} description={ha(can.audit_side ? 'overview.descriptionAudit' : 'overview.descriptionInstitution')} />}>
            <Head title={ha('overview.title')} />
            <div className="space-y-5 pb-6">
                <SectionNav can={can} current="overview" />
                {!state.unit_chosen && <Notice tone="warning">{ha(can.settings ? 'overview.noUnitSettings' : 'overview.noUnit')}</Notice>}
                {state.unit_chosen && state.role_idle && <Notice tone="warning">{ha('overview.roleIdle')}</Notice>}

                {can.findings && (
                    <section className="space-y-3">
                        <h2 className={sectionTitleCls}>{ha('overview.findingsTitle')}</h2>
                        <div className="grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
                            <Tile label={ha('overview.open')} value={open} href={findings({})} />
                            <Tile label={ha('overview.awaitingAnswer')} value={count('issued')} href={findings({ status: 'issued' })} />
                            <Tile label={ha('overview.awaitingReview')} value={count('responded') + count('implemented')} />
                            <Tile label={ha('overview.beingCorrected')} value={count('action')} href={findings({ status: 'action' })} />
                            <Tile label={ha('overview.overdue')} value={figures.overdue} href={findings({ overdue: 1 })} alert />
                            <Tile label={ha('overview.closed')} value={count('closed')} href={findings({ status: 'closed' })} />
                        </div>
                        <div className="grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
                            {SEVERITIES.map((severity) => (
                                <Tile key={severity} label={ha('overview.openOf', { severity: ha(`severity.${severity}`) })} value={figures.open_by_severity[severity] ?? 0}
                                    href={findings({ severity })} alert={severity === 'critical'} />
                            ))}
                            <Tile label={ha('overview.escalated')} value={figures.escalated} alert />
                            <Tile label={ha('overview.repeat')} value={figures.repeat_open} href={findings({ repeat: 1 })} />
                        </div>
                    </section>
                )}

                {can.audit_side && figures.engagements_by_status && (
                    <section className="space-y-3">
                        <h2 className={sectionTitleCls}>{ha('overview.auditsTitle')}</h2>
                        <div className="grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
                            {(['planned', 'fieldwork', 'reported', 'closed'] as EngagementStatus[]).map((status) => (
                                <Tile key={status} label={ha(`engagementStatus.${status}`)} value={figures.engagements_by_status?.[status] ?? 0}
                                    href={route('hr-audit.engagements.index', { status })} />
                            ))}
                            <Tile label={ha('overview.observationsOpen')} value={figures.observations_open ?? 0} href={route('hr-audit.observations.index')} />
                        </div>
                        <p className={cx(mutedCls, 'text-xs')}>
                            {state.checks_run_at ? ha('overview.checksRunAt', { at: dateTime(state.checks_run_at) }) : ha('overview.checksNeverRan')}
                        </p>
                    </section>
                )}

                {can.findings && (
                    <div className="grid gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                        <TableCard>
                            <div className="border-b border-(--app-border) px-4 py-3">
                                <h2 className="text-sm font-semibold text-(--app-foreground)">{ha('overview.overdueTitle')}</h2>
                                <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{ha('overview.overdueHelp')}</p>
                            </div>
                            {overdue.length === 0 ? <EmptyState title={ha('overview.noOverdue')} /> : (
                                <Table>
                                    <THead><Tr><Th>{ha('findings.number')}</Th><Th>{ha('findings.finding')}</Th><Th>{ha('common.institution')}</Th><Th>{ha('findings.dueOn')}</Th><Th>{ha('common.state')}</Th></Tr></THead>
                                    <TBody>
                                        {overdue.map((finding) => (
                                            <Tr key={finding.id}>
                                                <Td className="whitespace-nowrap font-mono text-xs"><Link href={route('hr-audit.findings.show', finding.id)} className={linkCls}>{finding.number}</Link></Td>
                                                <Td><div className="font-medium text-(--app-foreground)">{finding.title}</div><div className="mt-1"><SeverityBadge severity={finding.severity} /></div></Td>
                                                <Td>{name(finding.organization)}</Td>
                                                <Td className="whitespace-nowrap">{date(finding.overdue_since)}</Td>
                                                <Td><FindingBadges finding={finding} /></Td>
                                            </Tr>
                                        ))}
                                    </TBody>
                                </Table>
                            )}
                        </TableCard>
                        <section className={cardCls}>
                            <h2 className="text-sm font-semibold text-(--app-foreground)">{ha('overview.byInstitution')}</h2>
                            {figures.open_by_institution.length === 0 ? <p className={cx(mutedCls, 'mt-3')}>{ha('overview.noOpen')}</p> : (
                                <ul className="mt-3 divide-y divide-(--app-border)">
                                    {figures.open_by_institution.map((row) => (
                                        <li key={row.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                                            <Link href={findings({ organization: row.id })} className={linkCls}>{name(row)}</Link>
                                            <span className="font-semibold text-(--app-foreground)">{row.open}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
