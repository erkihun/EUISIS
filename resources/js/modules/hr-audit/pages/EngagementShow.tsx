import EmptyState from '@/Components/EmptyState';
import { EyeIcon, PencilIcon, Plus, PrinterIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, Table, TableCard, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, CheckBadge, EngagementBadge, Fact, FindingBadges, Notice, SampleBadge, SeverityBadge, cardCls, inputCls, linkCls, mutedCls, primaryBtn, secondaryBtn,
    sectionTitleCls, useHrAudit, type Check, type Engagement, type FindingRow, type Powers, type Sample,
} from '@/modules/hr-audit/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    hrAuditCan: Powers;
    hrAuditEngagement: Engagement;
    hrAuditChecks: Check[];
    hrAuditSamples: Sample[];
    hrAuditFindings: FindingRow[];
    hrAuditSampleLimits: { draw_max: number; total_max: number };
}

export default function EngagementShow({ hrAuditEngagement: engagement, hrAuditChecks: checks, hrAuditSamples: samples, hrAuditFindings: findings, hrAuditSampleLimits: limits }: Props): JSX.Element {
    const { ha, name, text, date, dateTime } = useHrAudit();
    const can = engagement.can;
    const draw = useForm({ size: '10' });
    const step = (action: string): string => route('hr-audit.engagements.action', [engagement.id, action]);
    const pendingChecks = checks.filter((check) => check.result === 'pending').length;
    const pendingSamples = samples.filter((sample) => sample.outcome === 'pending').length;
    const started = engagement.status !== 'planned' && engagement.status !== 'cancelled';

    const drawSample = (event: FormEvent) => {
        event.preventDefault();
        draw.post(route('hr-audit.samples.draw', engagement.id), { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={`${engagement.number} — ${engagement.title}`} backHref={route('hr-audit.engagements.index')} actions={
                <div className="flex flex-wrap gap-2">
                    {engagement.reported_at && (
                        <Link href={route('hr-audit.engagements.report', engagement.id)} className={cx(secondaryBtn, 'gap-2')}><PrinterIcon className="h-4 w-4" aria-hidden />{ha('show.printReport')}</Link>
                    )}
                    {can.edit && <Link href={route('hr-audit.engagements.edit', engagement.id)} className={cx(secondaryBtn, 'gap-2')}><PencilIcon className="h-4 w-4" aria-hidden />{ha('common.edit')}</Link>}
                    {can.team && <Link href={step('team')} className={secondaryBtn}>{ha('show.team')}</Link>}
                    {can.cancel && <Link href={step('cancel')} className={secondaryBtn}>{ha('show.cancel')}</Link>}
                    {can.start && <Link href={step('start')} className={primaryBtn}>{ha('show.start')}</Link>}
                    {can.report && <Link href={step('report')} className={primaryBtn}>{ha('show.report')}</Link>}
                    {can.close && <Link href={step('close')} className={primaryBtn}>{ha('show.close')}</Link>}
                </div>
            } />
        }>
            <Head title={engagement.number} />
            <div className="space-y-5 pb-6">
                <ActionErrors except={['size']} />
                {engagement.status === 'planned' && engagement.members.length === 0 && <Notice tone="warning">{ha('show.needsTeam')}</Notice>}
                {engagement.status === 'cancelled' && <Notice tone="warning">{ha('show.cancelledNotice', { reason: engagement.cancel_reason ?? '—' })}</Notice>}

                <section className={cardCls}>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className={sectionTitleCls}>{ha('show.aboutTitle')}</h2>
                        <EngagementBadge status={engagement.status} />
                    </div>
                    <dl className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Fact label={ha('common.institution')}>{name(engagement.organization)}</Fact>
                        <Fact label={ha('engagements.type')}>{ha(`engagementType.${engagement.type}`)}</Fact>
                        <Fact label={ha('engagements.plan')}>{engagement.plan ? `${engagement.plan.fiscal_year} — ${engagement.plan.title}` : '—'}</Fact>
                        <Fact label={ha('engagements.period')}>{date(engagement.period_from)} – {date(engagement.period_to)}</Fact>
                        <Fact label={ha('engagements.plannedDates')}>{date(engagement.planned_start)} – {date(engagement.planned_end)}</Fact>
                        <Fact label={ha('show.noticeReference')}>{engagement.notice_reference ?? '—'}</Fact>
                        <Fact label={ha('show.notifiedOn')}>{date(engagement.notified_on)}</Fact>
                        <Fact label={ha('show.startedAt')}>{dateTime(engagement.started_at)}</Fact>
                        <Fact label={ha('show.reportedAt')}>{dateTime(engagement.reported_at)}</Fact>
                        <Fact label={ha('show.responseDueOn')}>{date(engagement.response_due_on)}</Fact>
                        <Fact label={ha('show.closedAt')}>{dateTime(engagement.closed_at)}</Fact>
                        <Fact label={ha('engagements.areasTitle')} className="sm:col-span-2 lg:col-span-4">{engagement.areas.map((area) => ha(`areas.${area}`)).join('፣ ')}</Fact>
                        {engagement.special_reason && <Fact label={ha('engagements.specialReason')} className="sm:col-span-2 lg:col-span-4">{engagement.special_reason}</Fact>}
                        {engagement.summary && <Fact label={ha('show.summary')} className="sm:col-span-2 lg:col-span-4">{engagement.summary}</Fact>}
                        {engagement.closure_note && <Fact label={ha('show.closureNote')} className="sm:col-span-2 lg:col-span-4">{engagement.closure_note}</Fact>}
                    </dl>
                </section>

                <section className={cardCls}>
                    <h2 className={sectionTitleCls}>{ha('show.teamTitle')}</h2>
                    {engagement.members.length === 0 ? <p className={cx(mutedCls, 'mt-2')}>{ha('show.noTeam')}</p> : (
                        <ul className="mt-3 flex flex-wrap gap-2">
                            {engagement.members.map((member) => (
                                <li key={member.user_id} className="inline-flex items-center gap-2 rounded-full border border-(--app-border) px-3 py-1 text-sm">
                                    {member.name}{member.is_lead && <span className={badgeClassName('info')}>{ha('show.lead')}</span>}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {started && (
                    <TableCard>
                        <div className="border-b border-(--app-border) px-4 py-3">
                            <h2 className="text-sm font-semibold text-(--app-foreground)">{ha('show.checklistTitle')}</h2>
                            <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{ha('show.checklistHelp', { pending: pendingChecks, total: checks.length })}</p>
                        </div>
                        {checks.length === 0 ? <EmptyState title={ha('show.noChecks')} /> : (
                            <Table>
                                <THead><Tr><Th>{ha('show.code')}</Th><Th>{ha('show.requirement')}</Th><Th>{ha('show.result')}</Th><Th>{ha('show.looked')}</Th><Th>{ha('show.recordedBy')}</Th><Th className="text-end">{ha('common.actions')}</Th></Tr></THead>
                                <TBody>
                                    {checks.map((check) => (
                                        <Tr key={check.id}>
                                            <Td className="whitespace-nowrap font-mono text-xs">{check.code}</Td>
                                            <Td>
                                                <div className="text-(--app-foreground)">{text(check)}</div>
                                                <div className={cx(mutedCls, 'text-xs')}>{ha(`areas.${check.area}`)}{check.legal_reference ? ` · ${check.legal_reference}` : ''}</div>
                                                {check.note && <div className="mt-1 whitespace-pre-line text-xs text-(--app-foreground)">{check.note}</div>}
                                            </Td>
                                            <Td><CheckBadge result={check.result} /></Td>
                                            <Td className="whitespace-nowrap">{check.sample_size === null ? '—' : ha('show.exceptionsOfLooked', { exceptions: check.exceptions_count ?? 0, looked: check.sample_size })}</Td>
                                            <Td>{check.checked_by ?? '—'}</Td>
                                            <Td className="whitespace-nowrap text-end">
                                                {can.work || (can.draft_finding && check.result === 'non_compliant') ? (
                                                    <div className="flex justify-end">
                                                        <AppActionMenu items={[
                                                            ...(can.work ? [{ label: ha('show.recordResult'), href: route('hr-audit.checks.edit', check.id), icon: <PencilIcon className="h-4 w-4" /> }] : []),
                                                            ...(can.draft_finding && check.result === 'non_compliant'
                                                                ? [{ label: ha('show.writeFinding'), href: route('hr-audit.findings.create', { engagement: engagement.id, check: check.id }), icon: <Plus className="h-4 w-4" /> }] : []),
                                                        ]} />
                                                    </div>
                                                ) : <span aria-hidden>—</span>}
                                            </Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </TableCard>
                )}

                {started && (
                    <TableCard>
                        <div className="flex flex-wrap items-end justify-between gap-3 border-b border-(--app-border) px-4 py-3">
                            <div>
                                <h2 className="text-sm font-semibold text-(--app-foreground)">{ha('show.sampleTitle')}</h2>
                                <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{ha('show.sampleHelp', { pending: pendingSamples, total: samples.length })}</p>
                            </div>
                            {can.work && (
                                <form onSubmit={drawSample} className="flex items-end gap-2" noValidate>
                                    <div>
                                        <label htmlFor="ha-sample-size" className="mb-1 block text-xs font-medium text-(--app-muted-foreground)">{ha('show.sampleSize')}</label>
                                        <input id="ha-sample-size" type="number" min={1} max={limits.draw_max} className={cx(inputCls, 'w-28')} value={draw.data.size} onChange={(e) => draw.setData('size', e.target.value)} />
                                        {draw.errors.size && <p className="mt-1 text-xs text-red-700 dark:text-red-400">{draw.errors.size}</p>}
                                    </div>
                                    <button type="submit" className={secondaryBtn} disabled={draw.processing}>{ha('show.drawSample')}</button>
                                </form>
                            )}
                        </div>
                        {samples.length === 0 ? <EmptyState title={ha('show.noSamples')} description={ha('show.noSamplesHelp', { max: limits.total_max })} /> : (
                            <Table>
                                <THead><Tr><Th>{ha('show.employeeNumber')}</Th><Th>{ha('show.employee')}</Th><Th>{ha('show.outcome')}</Th><Th>{ha('show.noteColumn')}</Th><Th>{ha('show.reviewedBy')}</Th><Th className="text-end">{ha('common.actions')}</Th></Tr></THead>
                                <TBody>
                                    {samples.map((sample) => (
                                        <Tr key={sample.id}>
                                            <Td className="whitespace-nowrap font-mono text-xs">{sample.employee_number ?? '—'}</Td>
                                            <Td className="font-medium text-(--app-foreground)">{sample.employee_name ?? '—'}</Td>
                                            <Td><SampleBadge outcome={sample.outcome} /></Td>
                                            <Td className="whitespace-pre-line">{sample.note ?? '—'}</Td>
                                            <Td>{sample.reviewed_by ?? '—'}</Td>
                                            <Td className="whitespace-nowrap text-end">
                                                {can.work || can.draft_finding ? (
                                                    <div className="flex justify-end">
                                                        <AppActionMenu items={[{ label: ha(can.work ? 'show.reviewRecord' : 'show.openRecord'), href: route('hr-audit.samples.edit', sample.id), icon: <EyeIcon className="h-4 w-4" /> }]} />
                                                    </div>
                                                ) : <span aria-hidden>—</span>}
                                            </Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </TableCard>
                )}

                {started && (
                    <TableCard>
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-(--app-border) px-4 py-3">
                            <div>
                                <h2 className="text-sm font-semibold text-(--app-foreground)">{ha('show.findingsTitle')}</h2>
                                <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{ha(engagement.status === 'fieldwork' ? 'show.findingsHelpFieldwork' : 'show.findingsHelp')}</p>
                            </div>
                            {can.draft_finding && (
                                <Link href={route('hr-audit.findings.create', engagement.id)} className={cx(primaryBtn, 'gap-2')}><Plus className="h-4 w-4" aria-hidden />{ha('show.writeFinding')}</Link>
                            )}
                        </div>
                        {findings.length === 0 ? <EmptyState title={ha('show.noFindings')} /> : (
                            <Table>
                                <THead><Tr><Th>{ha('findings.number')}</Th><Th>{ha('findings.finding')}</Th><Th>{ha('findings.area')}</Th><Th>{ha('findings.severity')}</Th><Th>{ha('common.state')}</Th></Tr></THead>
                                <TBody>
                                    {findings.map((finding) => (
                                        <Tr key={finding.id}>
                                            <Td className="whitespace-nowrap font-mono text-xs"><Link href={route('hr-audit.findings.show', finding.id)} className={linkCls}>{finding.number}</Link></Td>
                                            <Td className="font-medium text-(--app-foreground)">{finding.title}</Td>
                                            <Td>{ha(`areas.${finding.area}`)}</Td>
                                            <Td><SeverityBadge severity={finding.severity} /></Td>
                                            <Td><FindingBadges finding={finding} /></Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </TableCard>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
