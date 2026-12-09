import PageHeader from '@/Components/PageHeader';
import { Table, TableCard, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, EngagementBadge, Fact, Field, Notice, SeverityBadge, cardCls, linkCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, useHrAudit,
    type EngagementStatus, type Observation,
} from '@/modules/hr-audit/lib';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, JSX } from 'react';

interface Props {
    hrAuditObservation: Observation;
    hrAuditCanDecide: boolean;
    hrAuditEngagements: Array<{ id: string; number: string; title: string; status: EngagementStatus }>;
}

const DATE_KEYS = ['ended_on', 'reached_on', 'started_on'];

export default function ObservationAction({ hrAuditObservation: observation, hrAuditCanDecide: canDecide, hrAuditEngagements: engagements }: Props): JSX.Element {
    const { ha, name, person, date, dateTime } = useHrAudit();
    const form = useForm({ reason: '' });
    const title = ha(`rules.${observation.rule_code}.title`);
    const back = route('hr-audit.observations.index');
    // What the check recorded about this case, in words.
    const detail = Object.entries(observation.detail).filter(([key, value]) => key !== 'employee_number' && value !== null && value !== '').map(([key, value]): [string, string] => {
        if (key === 'missing' && Array.isArray(value)) return [key, value.map((field) => ha(`detailFields.${String(field)}`)).join('፣ ')];
        if (DATE_KEYS.includes(key)) return [key, date(String(value))];

        return [key, String(value)];
    });

    const dismiss = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('hr-audit.observations.dismiss', observation.id));
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={ha(`rules.${observation.rule_code}.help`)} backHref={back} />}>
            <Head title={title} />
            <div className="mx-auto max-w-4xl space-y-4 pb-4">
                <ActionErrors except={['reason']} />
                <section className={cardCls}>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className={sectionTitleCls}>{ha('observation.aboutTitle')}</h2>
                        <span className="inline-flex flex-wrap items-center gap-1">
                            <SeverityBadge severity={observation.severity} />
                            <span className={badgeClassName(observation.status === 'open' ? 'warning' : 'neutral')}>{ha(`observationStatus.${observation.status}`)}</span>
                        </span>
                    </div>
                    <dl className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <Fact label={ha('common.institution')}>{name(observation.organization)}</Fact>
                        <Fact label={ha('findings.area')}>{ha(`areas.${observation.area}`)}</Fact>
                        <Fact label={ha('show.employee')}>{observation.employee ? `${observation.employee.employee_number ?? ''} ${person(observation.employee)}`.trim() : '—'}</Fact>
                        {detail.map(([key, value]) => <Fact key={key} label={ha(`detail.${key}`)}>{value}</Fact>)}
                        <Fact label={ha('observations.firstSeen')}>{dateTime(observation.first_seen_at)}</Fact>
                        <Fact label={ha('observation.lastSeen')}>{dateTime(observation.last_seen_at)}</Fact>
                        {observation.resolved_at && <Fact label={ha('observation.resolvedAt')}>{dateTime(observation.resolved_at)}</Fact>}
                        {observation.decided_by && <Fact label={ha('observation.decidedBy')}>{observation.decided_by} · {dateTime(observation.decided_at)}</Fact>}
                        {observation.dismiss_reason && <Fact label={ha('observation.dismissReason')} className="sm:col-span-2 lg:col-span-3">{observation.dismiss_reason}</Fact>}
                        {observation.finding && (
                            <Fact label={ha('observation.finding')}><Link href={route('hr-audit.findings.show', observation.finding.id)} className={linkCls}>{observation.finding.number}</Link></Fact>
                        )}
                    </dl>
                </section>

                {observation.status === 'open' && !canDecide && <Notice tone="warning">{ha('observation.cannotDecide')}</Notice>}

                {canDecide && (
                    <TableCard>
                        <div className="border-b border-(--app-border) px-4 py-3">
                            <h2 className="text-sm font-semibold text-(--app-foreground)">{ha('observation.toFindingTitle')}</h2>
                            <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{ha('observation.toFindingHelp')}</p>
                        </div>
                        {engagements.length === 0 ? <p className={cx(mutedCls, 'px-4 py-6')}>{ha(observation.organization ? 'observation.noEngagement' : 'observation.noInstitution')}</p> : (
                            <Table>
                                <THead><Tr><Th>{ha('engagements.number')}</Th><Th>{ha('engagements.audit')}</Th><Th>{ha('common.state')}</Th><Th className="text-end">{ha('common.actions')}</Th></Tr></THead>
                                <TBody>
                                    {engagements.map((engagement) => (
                                        <Tr key={engagement.id}>
                                            <Td className="whitespace-nowrap font-mono text-xs">{engagement.number}</Td>
                                            <Td>{engagement.title}</Td>
                                            <Td><EngagementBadge status={engagement.status} /></Td>
                                            <Td className="text-end">
                                                <Link href={route('hr-audit.findings.create', { engagement: engagement.id, observation: observation.id })} className={linkCls}>{ha('show.writeFinding')}</Link>
                                            </Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </TableCard>
                )}

                {canDecide && (
                    <form onSubmit={dismiss} className={cx(cardCls, 'space-y-4')} noValidate>
                        <h2 className={sectionTitleCls}>{ha('observation.dismissTitle')}</h2>
                        <p className={mutedCls}>{ha('observation.dismissHelp')}</p>
                        <Field label={ha('observation.dismissReason')} htmlFor="ha-dismiss-reason" error={form.errors.reason}>
                            <textarea id="ha-dismiss-reason" className={textareaCls} rows={3} maxLength={2000} required value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                        </Field>
                        <div className="flex justify-end gap-2">
                            <Link href={back} className={secondaryBtn}>{ha('common.back')}</Link>
                            <button type="submit" className={primaryBtn} disabled={form.processing}>{ha('observation.dismiss')}</button>
                        </div>
                    </form>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
