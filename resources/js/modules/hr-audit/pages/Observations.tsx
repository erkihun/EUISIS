import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import { EyeIcon, RefreshIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import type { Tone } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Notice, SectionNav, SeverityBadge, SEVERITIES, inputCls, linkCls, mutedCls, primaryBtn, useHrAudit,
    type Observation, type ObservationStatus, type Paginated, type Powers,
} from '@/modules/hr-audit/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

type RuleState = 'ran' | 'failed' | 'off' | 'never';

interface Props {
    hrAuditCan: Powers;
    hrAuditFilters: { status: ObservationStatus; rule: string; severity: string; organization: string };
    hrAuditRules: Array<{ code: string; open: number; state: RuleState }>;
    hrAuditChecksRunAt: string | null;
    hrAuditObservations: Paginated<Observation>;
}

const STATUSES: ObservationStatus[] = ['open', 'converted', 'dismissed', 'resolved'];
const STATE_TONE: Record<RuleState, Tone> = { ran: 'success', failed: 'danger', off: 'neutral', never: 'warning' };

export default function Observations({ hrAuditCan: can, hrAuditFilters: filters, hrAuditRules: rules, hrAuditChecksRunAt: ranAt, hrAuditObservations: observations }: Props): JSX.Element {
    const { ha, name, person, dateTime } = useHrAudit();
    const [draft, setDraft] = useState(filters);
    const [confirmRun, setConfirmRun] = useState(false);
    const [running, setRunning] = useState(false);
    const failed = rules.filter((rule) => rule.state === 'failed').length;

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        const query: Record<string, string> = { status: draft.status };
        if (draft.rule) query.rule = draft.rule;
        if (draft.severity) query.severity = draft.severity;
        router.get(route('hr-audit.observations.index'), query, { preserveState: true });
    };
    const hasFilters = Boolean(filters.rule || filters.severity || filters.status !== 'open');

    return (
        <AuthenticatedLayout header={
            <PageHeader title={ha('observations.title')} description={ha('observations.description')} actions={can.manage && (
                <button type="button" className={cx(primaryBtn, 'gap-2')} onClick={() => setConfirmRun(true)}><RefreshIcon className="h-4 w-4" aria-hidden />{ha('observations.runNow')}</button>
            )} />
        }>
            <Head title={ha('observations.title')} />
            <div className="space-y-4 pb-4">
                <SectionNav can={can} current="observations" />
                <ActionErrors />
                {failed > 0 && <Notice tone="danger" role="alert">{ha('observations.someFailed', { count: failed })}</Notice>}
                <p className={cx(mutedCls, 'text-xs')}>{ranAt ? ha('overview.checksRunAt', { at: dateTime(ranAt) }) : ha('overview.checksNeverRan')}</p>

                <TableCard>
                    <div className="border-b border-(--app-border) px-4 py-3">
                        <h2 className="text-sm font-semibold text-(--app-foreground)">{ha('observations.rulesTitle')}</h2>
                        <p className={cx(mutedCls, 'mt-0.5 text-xs')}>{ha('observations.rulesHelp')}</p>
                    </div>
                    <Table>
                        <THead><Tr><Th>{ha('observations.rule')}</Th><Th>{ha('observations.whatItLooksFor')}</Th><Th>{ha('observations.lastRun')}</Th><Th>{ha('observations.openCount')}</Th></Tr></THead>
                        <TBody>
                            {rules.map((rule) => (
                                <Tr key={rule.code}>
                                    <Td className="font-medium text-(--app-foreground)">
                                        <Link href={route('hr-audit.observations.index', { rule: rule.code })} className={linkCls}>{ha(`rules.${rule.code}.title`)}</Link>
                                    </Td>
                                    <Td>{ha(`rules.${rule.code}.help`)}</Td>
                                    <Td><span className={badgeClassName(STATE_TONE[rule.state])}>{ha(`ruleState.${rule.state}`)}</span></Td>
                                    <Td>{rule.open}</Td>
                                </Tr>
                            ))}
                        </TBody>
                    </Table>
                </TableCard>

                <FilterPanel onSubmit={apply} onReset={() => router.get(route('hr-audit.observations.index'))} hasActiveFilters={hasFilters}>
                    <FilterField label={ha('common.state')}>
                        <select className={inputCls} value={draft.status} onChange={(e) => setDraft({ ...draft, status: e.target.value as ObservationStatus })}>
                            {STATUSES.map((status) => <option key={status} value={status}>{ha(`observationStatus.${status}`)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={ha('observations.rule')} wide>
                        <select className={inputCls} value={draft.rule} onChange={(e) => setDraft({ ...draft, rule: e.target.value })}>
                            <option value="">{ha('common.all')}</option>
                            {rules.map((rule) => <option key={rule.code} value={rule.code}>{ha(`rules.${rule.code}.title`)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={ha('findings.severity')}>
                        <select className={inputCls} value={draft.severity} onChange={(e) => setDraft({ ...draft, severity: e.target.value })}>
                            <option value="">{ha('common.all')}</option>
                            {SEVERITIES.map((severity) => <option key={severity} value={severity}>{ha(`severity.${severity}`)}</option>)}
                        </select>
                    </FilterField>
                </FilterPanel>

                <TableCard>
                    {observations.data.length === 0 ? <EmptyState title={ha('observations.emptyTitle')} description={ha('observations.emptyDescription')} /> : (
                        <TableTools id="hr-audit-observations"><Table>
                            <THead>
                                <Tr>
                                    <Th>{ha('observations.rule')}</Th><Th>{ha('common.institution')}</Th><Th>{ha('show.employeeNumber')}</Th><Th>{ha('show.employee')}</Th>
                                    <Th>{ha('findings.severity')}</Th><Th>{ha('observations.firstSeen')}</Th><Th>{ha('common.state')}</Th><Th className="text-end">{ha('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {observations.data.map((observation) => (
                                    <Tr key={observation.id}>
                                        <Td className="font-medium text-(--app-foreground)">{ha(`rules.${observation.rule_code}.title`)}</Td>
                                        <Td>{name(observation.organization)}</Td>
                                        <Td className="whitespace-nowrap font-mono text-xs">{observation.employee?.employee_number ?? '—'}</Td>
                                        <Td>{observation.employee ? person(observation.employee) : '—'}</Td>
                                        <Td><SeverityBadge severity={observation.severity} /></Td>
                                        <Td className="whitespace-nowrap">{dateTime(observation.first_seen_at)}</Td>
                                        <Td>
                                            {observation.finding
                                                ? <Link href={route('hr-audit.findings.show', observation.finding.id)} className={cx(linkCls, 'font-mono text-xs')}>{observation.finding.number}</Link>
                                                : ha(`observationStatus.${observation.status}`)}
                                        </Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[{ label: ha('common.open'), href: route('hr-audit.observations.show', observation.id), icon: <EyeIcon className="h-4 w-4" /> }]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={observations} />
            </div>

            <ConfirmationDialog open={confirmRun} onClose={() => setConfirmRun(false)} loading={running}
                title={ha('observations.runTitle')} description={ha('observations.runDescription')}
                confirmLabel={ha('observations.runNow')} cancelLabel={ha('common.cancel')}
                onConfirm={() => router.post(route('hr-audit.observations.run'), {}, {
                    preserveScroll: true,
                    onStart: () => setRunning(true),
                    onFinish: () => { setRunning(false); setConfirmRun(false); },
                })} />
        </AuthenticatedLayout>
    );
}
