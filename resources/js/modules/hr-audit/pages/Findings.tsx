import EmptyState from '@/Components/EmptyState';
import { EyeIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    FindingBadges, SectionNav, SeverityBadge, SEVERITIES, inputCls, linkCls, mutedCls, useHrAudit,
    type Bilingual, type FindingRow, type FindingStatus, type Paginated, type Powers,
} from '@/modules/hr-audit/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    hrAuditCan: Powers;
    hrAuditFilters: { q: string; status: string; severity: string; area: string; organization: string; overdue: boolean; repeat: boolean };
    hrAuditStatuses: FindingStatus[];
    hrAuditAreas: string[];
    hrAuditOrganizations: Array<Bilingual & { id: string }>;
    hrAuditFindings: Paginated<FindingRow>;
}

export default function Findings({ hrAuditCan: can, hrAuditFilters: filters, hrAuditStatuses: statuses, hrAuditAreas: areas, hrAuditOrganizations: organizations, hrAuditFindings: findings }: Props): JSX.Element {
    const { ha, name, date } = useHrAudit();
    const [draft, setDraft] = useState(filters);
    const urgency = draft.overdue ? 'overdue' : draft.repeat ? 'repeat' : '';

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        const query: Record<string, string | number> = {};
        if (draft.q) query.q = draft.q;
        if (draft.status) query.status = draft.status;
        if (draft.severity) query.severity = draft.severity;
        if (draft.area) query.area = draft.area;
        if (draft.organization) query.organization = draft.organization;
        if (draft.overdue) query.overdue = 1;
        if (draft.repeat) query.repeat = 1;
        router.get(route('hr-audit.findings.index'), query, { preserveState: true });
    };
    const hasFilters = Boolean(filters.q || filters.status || filters.severity || filters.area || filters.organization || filters.overdue || filters.repeat);
    const dueOn = (finding: FindingRow): string | null => (finding.status === 'issued' ? finding.response_due_on : finding.status === 'action' ? finding.action_due_on : null);

    return (
        <AuthenticatedLayout header={<PageHeader title={ha('findings.title')} description={ha(can.audit_side ? 'findings.descriptionAudit' : 'findings.descriptionInstitution')} />}>
            <Head title={ha('findings.title')} />
            <div className="space-y-4 pb-4">
                <SectionNav can={can} current="findings" />
                <FilterPanel onSubmit={apply} onReset={() => router.get(route('hr-audit.findings.index'))} hasActiveFilters={hasFilters}>
                    <FilterField label={ha('findings.search')} wide>
                        <input type="search" className={inputCls} value={draft.q} onChange={(e) => setDraft({ ...draft, q: e.target.value })} />
                    </FilterField>
                    <FilterField label={ha('common.state')}>
                        <select className={inputCls} value={draft.status} onChange={(e) => setDraft({ ...draft, status: e.target.value })}>
                            <option value="">{ha('common.all')}</option>
                            {statuses.map((status) => <option key={status} value={status}>{ha(`findingStatus.${status}`)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={ha('findings.severity')}>
                        <select className={inputCls} value={draft.severity} onChange={(e) => setDraft({ ...draft, severity: e.target.value })}>
                            <option value="">{ha('common.all')}</option>
                            {SEVERITIES.map((severity) => <option key={severity} value={severity}>{ha(`severity.${severity}`)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={ha('findings.area')}>
                        <select className={inputCls} value={draft.area} onChange={(e) => setDraft({ ...draft, area: e.target.value })}>
                            <option value="">{ha('common.all')}</option>
                            {areas.map((area) => <option key={area} value={area}>{ha(`areas.${area}`)}</option>)}
                        </select>
                    </FilterField>
                    {organizations.length > 1 && (
                        <FilterField label={ha('common.institution')}>
                            <select className={inputCls} value={draft.organization} onChange={(e) => setDraft({ ...draft, organization: e.target.value })}>
                                <option value="">{ha('common.all')}</option>
                                {organizations.map((org) => <option key={org.id} value={org.id}>{name(org)}</option>)}
                            </select>
                        </FilterField>
                    )}
                    <FilterField label={ha('findings.urgency')}>
                        <select className={inputCls} value={urgency} onChange={(e) => setDraft({ ...draft, overdue: e.target.value === 'overdue', repeat: e.target.value === 'repeat' })}>
                            <option value="">{ha('common.all')}</option>
                            <option value="overdue">{ha('findings.onlyOverdue')}</option>
                            <option value="repeat">{ha('findings.onlyRepeat')}</option>
                        </select>
                    </FilterField>
                </FilterPanel>

                <TableCard>
                    {findings.data.length === 0 ? <EmptyState title={ha('findings.emptyTitle')} description={ha(hasFilters ? 'findings.emptyFiltered' : 'findings.emptyDescription')} /> : (
                        <TableTools id="hr-audit-findings"><Table>
                            <THead>
                                <Tr>
                                    <Th>{ha('findings.number')}</Th><Th>{ha('findings.finding')}</Th><Th>{ha('common.institution')}</Th><Th>{ha('findings.area')}</Th>
                                    <Th>{ha('findings.severity')}</Th><Th>{ha('findings.dueOn')}</Th><Th>{ha('common.state')}</Th><Th className="text-end">{ha('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {findings.data.map((finding) => (
                                    <Tr key={finding.id}>
                                        <Td className="whitespace-nowrap font-mono text-xs"><Link href={route('hr-audit.findings.show', finding.id)} className={linkCls}>{finding.number}</Link></Td>
                                        <Td>
                                            <div className="font-medium text-(--app-foreground)">{finding.title}</div>
                                            {finding.engagement && <div className={cx(mutedCls, 'font-mono text-xs')}>{finding.engagement.number}</div>}
                                        </Td>
                                        <Td>{name(finding.organization)}</Td>
                                        <Td>{ha(`areas.${finding.area}`)}</Td>
                                        <Td><SeverityBadge severity={finding.severity} /></Td>
                                        <Td className="whitespace-nowrap">{date(dueOn(finding))}</Td>
                                        <Td><FindingBadges finding={finding} /></Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[{ label: ha('common.open'), href: route('hr-audit.findings.show', finding.id), icon: <EyeIcon className="h-4 w-4" /> }]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={findings} />
            </div>
        </AuthenticatedLayout>
    );
}
