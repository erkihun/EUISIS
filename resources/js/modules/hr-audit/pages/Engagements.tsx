import EmptyState from '@/Components/EmptyState';
import { EyeIcon, Plus } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, FilterField, FilterPanel, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    EngagementBadge, SectionNav, inputCls, linkCls, mutedCls, primaryBtn, useHrAudit,
    type Bilingual, type EngagementRow, type EngagementStatus, type EngagementType, type Paginated, type Powers,
} from '@/modules/hr-audit/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    hrAuditCan: Powers;
    hrAuditFilters: { q: string; status: string; type: string; organization: string; mine: boolean };
    hrAuditOrganizations: Array<Bilingual & { id: string }>;
    hrAuditEngagements: Paginated<EngagementRow>;
}

const STATUSES: EngagementStatus[] = ['planned', 'fieldwork', 'reported', 'closed', 'cancelled'];
const TYPES: EngagementType[] = ['regular', 'special', 'follow_up'];

export default function Engagements({ hrAuditCan: can, hrAuditFilters: filters, hrAuditOrganizations: organizations, hrAuditEngagements: engagements }: Props): JSX.Element {
    const { ha, name, date } = useHrAudit();
    const [draft, setDraft] = useState(filters);

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        const query: Record<string, string | number> = {};
        if (draft.q) query.q = draft.q;
        if (draft.status) query.status = draft.status;
        if (draft.type) query.type = draft.type;
        if (draft.organization) query.organization = draft.organization;
        if (draft.mine) query.mine = 1;
        router.get(route('hr-audit.engagements.index'), query, { preserveState: true });
    };
    const hasFilters = Boolean(filters.q || filters.status || filters.type || filters.organization || filters.mine);

    return (
        <AuthenticatedLayout header={
            <PageHeader title={ha('engagements.title')} description={ha('engagements.description')} actions={can.manage && (
                <Link href={route('hr-audit.engagements.create')} className={cx(primaryBtn, 'gap-2')}><Plus className="h-4 w-4" aria-hidden />{ha('engagements.add')}</Link>
            )} />
        }>
            <Head title={ha('engagements.title')} />
            <div className="space-y-4 pb-4">
                <SectionNav can={can} current="engagements" />
                <FilterPanel onSubmit={apply} onReset={() => router.get(route('hr-audit.engagements.index'))} hasActiveFilters={hasFilters}>
                    <FilterField label={ha('engagements.search')} wide>
                        <input type="search" className={inputCls} value={draft.q} onChange={(e) => setDraft({ ...draft, q: e.target.value })} />
                    </FilterField>
                    <FilterField label={ha('common.state')}>
                        <select className={inputCls} value={draft.status} onChange={(e) => setDraft({ ...draft, status: e.target.value })}>
                            <option value="">{ha('common.all')}</option>
                            {STATUSES.map((status) => <option key={status} value={status}>{ha(`engagementStatus.${status}`)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={ha('engagements.type')}>
                        <select className={inputCls} value={draft.type} onChange={(e) => setDraft({ ...draft, type: e.target.value })}>
                            <option value="">{ha('common.all')}</option>
                            {TYPES.map((type) => <option key={type} value={type}>{ha(`engagementType.${type}`)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={ha('common.institution')}>
                        <select className={inputCls} value={draft.organization} onChange={(e) => setDraft({ ...draft, organization: e.target.value })}>
                            <option value="">{ha('common.all')}</option>
                            {organizations.map((org) => <option key={org.id} value={org.id}>{name(org)}</option>)}
                        </select>
                    </FilterField>
                    <FilterField label={ha('engagements.team')}>
                        <select className={inputCls} value={draft.mine ? '1' : ''} onChange={(e) => setDraft({ ...draft, mine: e.target.value === '1' })}>
                            <option value="">{ha('common.all')}</option>
                            <option value="1">{ha('engagements.mine')}</option>
                        </select>
                    </FilterField>
                </FilterPanel>

                <TableCard>
                    {engagements.data.length === 0 ? <EmptyState title={ha('engagements.emptyTitle')} description={ha('engagements.emptyDescription')} /> : (
                        <TableTools id="hr-audit-engagements"><Table>
                            <THead>
                                <Tr>
                                    <Th>{ha('engagements.number')}</Th><Th>{ha('engagements.audit')}</Th><Th>{ha('common.institution')}</Th><Th>{ha('engagements.type')}</Th>
                                    <Th>{ha('engagements.planned')}</Th><Th>{ha('engagements.lead')}</Th><Th>{ha('engagements.findings')}</Th><Th>{ha('common.state')}</Th>
                                    <Th className="text-end">{ha('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {engagements.data.map((engagement) => (
                                    <Tr key={engagement.id}>
                                        <Td className="whitespace-nowrap font-mono text-xs"><Link href={route('hr-audit.engagements.show', engagement.id)} className={linkCls}>{engagement.number}</Link></Td>
                                        <Td className="font-medium text-(--app-foreground)">{engagement.title}</Td>
                                        <Td>{name(engagement.organization)}</Td>
                                        <Td>{ha(`engagementType.${engagement.type}`)}</Td>
                                        <Td className="whitespace-nowrap">{date(engagement.planned_start)} – {date(engagement.planned_end)}</Td>
                                        <Td>{engagement.lead ?? <span className={mutedCls}>{ha('engagements.noTeam')}</span>}</Td>
                                        <Td className="whitespace-nowrap">{ha('engagements.openOfTotal', { open: engagement.findings_open, total: engagement.findings_total })}</Td>
                                        <Td><EngagementBadge status={engagement.status} /></Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[{ label: ha('common.open'), href: route('hr-audit.engagements.show', engagement.id), icon: <EyeIcon className="h-4 w-4" /> }]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={engagements} />
            </div>
        </AuthenticatedLayout>
    );
}
