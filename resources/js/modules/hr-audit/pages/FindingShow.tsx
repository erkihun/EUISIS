import ConfirmationDialog from '@/Components/ConfirmationDialog';
import { PencilIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { Table, TableCard, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Fact, FindingBadges, Notice, SeverityBadge, cardCls, linkCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, useHrAudit,
    type Finding, type Powers,
} from '@/modules/hr-audit/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type JSX } from 'react';

interface Props {
    hrAuditCan: Powers;
    hrAuditFinding: Finding;
}

export default function FindingShow({ hrAuditFinding: finding }: Props): JSX.Element {
    const { ha, name, date, dateTime, size } = useHrAudit();
    const can = finding.can;
    const [discarding, setDiscarding] = useState(false);
    const [busy, setBusy] = useState(false);
    const step = (action: string): string => route('hr-audit.findings.action', [finding.id, action]);
    const back = finding.audit_side && finding.engagement ? route('hr-audit.engagements.show', finding.engagement.id) : route('hr-audit.findings.index');
    // What the reader is expected to do next, said once at the top.
    const next = can.issue ? 'issue' : can.respond ? 'respond' : can.review ? 'review' : can.implement ? 'implement' : can.verify ? 'verify' : null;

    return (
        <AuthenticatedLayout header={
            <PageHeader title={`${finding.number} — ${finding.title}`} backHref={back} actions={
                <div className="flex flex-wrap gap-2">
                    {can.edit && <Link href={route('hr-audit.findings.edit', finding.id)} className={cx(secondaryBtn, 'gap-2')}><PencilIcon className="h-4 w-4" aria-hidden />{ha('common.edit')}</Link>}
                    {can.discard && <button type="button" className={secondaryBtn} onClick={() => setDiscarding(true)}>{ha('finding.discard')}</button>}
                    {can.withdraw && <Link href={step('withdraw')} className={secondaryBtn}>{ha('finding.withdraw')}</Link>}
                    {can.issue && <Link href={step('issue')} className={primaryBtn}>{ha('finding.issue')}</Link>}
                    {can.respond && <Link href={step('respond')} className={primaryBtn}>{ha('finding.respond')}</Link>}
                    {can.review && <Link href={step('review')} className={primaryBtn}>{ha('finding.review')}</Link>}
                    {can.implement && <Link href={step('implement')} className={primaryBtn}>{ha('finding.implement')}</Link>}
                    {can.verify && <Link href={step('verify')} className={primaryBtn}>{ha('finding.verify')}</Link>}
                </div>
            } />
        }>
            <Head title={finding.number} />
            <div className="space-y-5 pb-6">
                <ActionErrors />
                {next && <Notice>{ha(`finding.next.${next}`)}</Notice>}
                {finding.overdue_since && <Notice tone="danger" role="alert">{ha('findings.overdueSince', { date: date(finding.overdue_since) })}</Notice>}
                {finding.status === 'draft' && !can.issue && finding.audit_side && <Notice tone="warning">{ha('finding.draftNotice')}</Notice>}

                <section className={cardCls}>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className={sectionTitleCls}>{ha('finding.aboutTitle')}</h2>
                        <span className="inline-flex flex-wrap items-center gap-1"><SeverityBadge severity={finding.severity} /><FindingBadges finding={finding} /></span>
                    </div>
                    <dl className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Fact label={ha('common.institution')}>{name(finding.organization)}</Fact>
                        <Fact label={ha('findings.area')}>{ha(`areas.${finding.area}`)}</Fact>
                        <Fact label={ha('finding.audit')}>
                            {finding.engagement ? (finding.audit_side
                                ? <Link href={route('hr-audit.engagements.show', finding.engagement.id)} className={linkCls}>{finding.engagement.number}</Link>
                                : finding.engagement.number) : '—'}
                        </Fact>
                        <Fact label={ha('finding.issuedAt')}>{dateTime(finding.issued_at)}</Fact>
                        <Fact label={ha('finding.responseDueOn')}>{date(finding.response_due_on)}</Fact>
                        <Fact label={ha('finding.actionDueOn')}>{date(finding.action_due_on)}</Fact>
                        <Fact label={ha('finding.employee')}>{finding.employee_name ? `${finding.employee_number ?? ''} ${finding.employee_name}`.trim() : '—'}</Fact>
                        {finding.repeat_of && (
                            <Fact label={ha('finding.repeatOf')}><Link href={route('hr-audit.findings.show', finding.repeat_of.id)} className={linkCls}>{finding.repeat_of.number}</Link></Fact>
                        )}
                        {finding.source?.code && <Fact label={ha('finding.source')}>{finding.source.check_id ? finding.source.code : ha(`rules.${finding.source.code}.title`)}</Fact>}
                    </dl>
                </section>

                <section className={cardCls}>
                    <h2 className={sectionTitleCls}>{ha('finding.bodyTitle')}</h2>
                    <dl className="mt-4 space-y-4">
                        <Fact label={ha('findingForm.condition')}>{finding.condition}</Fact>
                        {finding.criteria && <Fact label={ha('findingForm.criteria')}>{finding.criteria}</Fact>}
                        {finding.cause && <Fact label={ha('findingForm.cause')}>{finding.cause}</Fact>}
                        {finding.effect && <Fact label={ha('findingForm.effect')}>{finding.effect}</Fact>}
                        <Fact label={ha('findingForm.recommendation')}>{finding.recommendation}</Fact>
                    </dl>
                </section>

                {finding.responded_at && (
                    <section className={cardCls}>
                        <h2 className={sectionTitleCls}>{ha('finding.responseTitle')}</h2>
                        <dl className="mt-4 grid gap-4 sm:grid-cols-2">
                            <Fact label={ha('finding.decision')}>{finding.response_decision ? ha(`responseDecision.${finding.response_decision}`) : '—'}</Fact>
                            <Fact label={ha('finding.respondedAt')}>{dateTime(finding.responded_at)}</Fact>
                            <Fact label={ha('finding.responseText')} className="sm:col-span-2">{finding.response_text ?? '—'}</Fact>
                            {finding.action_plan && <Fact label={ha('finding.actionPlan')} className="sm:col-span-2">{finding.action_plan}</Fact>}
                            {finding.action_owner && <Fact label={ha('finding.actionOwner')}>{finding.action_owner}</Fact>}
                            {finding.review_note && <Fact label={ha('finding.reviewNote')} className="sm:col-span-2">{finding.review_note}</Fact>}
                        </dl>
                    </section>
                )}

                {(finding.implemented_at || finding.closed_at) && (
                    <section className={cardCls}>
                        <h2 className={sectionTitleCls}>{ha('finding.correctionTitle')}</h2>
                        <dl className="mt-4 grid gap-4 sm:grid-cols-2">
                            <Fact label={ha('finding.implementedAt')}>{dateTime(finding.implemented_at)}</Fact>
                            <Fact label={ha('finding.closedAt')}>{dateTime(finding.closed_at)}</Fact>
                            {finding.implementation_note && <Fact label={ha('finding.implementationNote')} className="sm:col-span-2">{finding.implementation_note}</Fact>}
                            {finding.closure_note && <Fact label={ha('finding.closureNote')} className="sm:col-span-2">{finding.closure_note}</Fact>}
                        </dl>
                    </section>
                )}

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{ha('finding.filesTitle')}</h2>
                        <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{ha('finding.filesHelp')}</p>
                    </div>
                    {finding.attachments.length === 0 ? <p className={cx(mutedCls, 'px-4 py-6')}>{ha('finding.noFiles')}</p> : (
                        <Table>
                            <THead><Tr><Th>{ha('finding.file')}</Th><Th>{ha('finding.fromSide')}</Th><Th>{ha('finding.fileSize')}</Th><Th>{ha('finding.uploadedBy')}</Th><Th>{ha('finding.uploadedAt')}</Th></Tr></THead>
                            <TBody>
                                {finding.attachments.map((file) => (
                                    <Tr key={file.id}>
                                        <Td><a href={route('hr-audit.attachments.view', file.id)} target="_blank" rel="noopener noreferrer" className={linkCls}>{file.name}</a></Td>
                                        <Td>{ha(`side.${file.side}`)}</Td>
                                        <Td className="whitespace-nowrap">{size(file.size_bytes)}</Td>
                                        <Td>{file.uploaded_by ?? '—'}</Td>
                                        <Td className="whitespace-nowrap">{dateTime(file.uploaded_at)}</Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table>
                    )}
                </TableCard>

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{ha('finding.historyTitle')}</h2>
                    </div>
                    <Table>
                        <THead><Tr><Th>{ha('finding.when')}</Th><Th>{ha('finding.step')}</Th><Th>{ha('finding.fromSide')}</Th><Th>{ha('finding.by')}</Th><Th>{ha('finding.note')}</Th></Tr></THead>
                        <TBody>
                            {finding.events.map((event) => (
                                <Tr key={event.id}>
                                    <Td className="whitespace-nowrap">{dateTime(event.at)}</Td>
                                    <Td>{ha(`events.${event.event}`)}</Td>
                                    <Td>{ha(`side.${event.side}`)}</Td>
                                    <Td>{event.actor ?? ha('finding.system')}</Td>
                                    <Td className="whitespace-pre-line">{event.note ?? '—'}</Td>
                                </Tr>
                            ))}
                        </TBody>
                    </Table>
                </TableCard>
            </div>

            <ConfirmationDialog open={discarding} onClose={() => setDiscarding(false)} loading={busy}
                title={ha('finding.discardTitle')} description={ha('finding.discardDescription', { number: finding.number })}
                confirmLabel={ha('finding.discard')} cancelLabel={ha('common.cancel')}
                onConfirm={() => router.delete(route('hr-audit.findings.destroy', finding.id), {
                    onStart: () => setBusy(true),
                    onFinish: () => { setBusy(false); setDiscarding(false); },
                })} />
        </AuthenticatedLayout>
    );
}
