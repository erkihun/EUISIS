import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import { CheckCircle, PencilIcon, Plus } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, ListPagination, Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, SectionNav, primaryBtn, useHrAudit, type Paginated, type Powers } from '@/modules/hr-audit/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type JSX } from 'react';

interface Plan {
    id: string;
    fiscal_year: number;
    title: string;
    note: string | null;
    status: 'draft' | 'approved';
    approved_at: string | null;
    approved_by: string | null;
    engagements_count: number;
}

interface Props {
    hrAuditCan: Powers;
    hrAuditPlans: Paginated<Plan>;
}

export default function Plans({ hrAuditCan: can, hrAuditPlans: plans }: Props): JSX.Element {
    const { ha, dateTime } = useHrAudit();
    const [approving, setApproving] = useState<Plan | null>(null);
    const [busy, setBusy] = useState(false);

    return (
        <AuthenticatedLayout header={
            <PageHeader title={ha('plans.title')} description={ha('plans.description')} actions={can.manage && (
                <Link href={route('hr-audit.plans.create')} className={cx(primaryBtn, 'gap-2')}><Plus className="h-4 w-4" aria-hidden />{ha('plans.add')}</Link>
            )} />
        }>
            <Head title={ha('plans.title')} />
            <div className="space-y-4 pb-4">
                <SectionNav can={can} current="plans" />
                <ActionErrors />
                <TableCard>
                    {plans.data.length === 0 ? <EmptyState title={ha('plans.emptyTitle')} description={ha('plans.emptyDescription')} /> : (
                        <TableTools id="hr-audit-plans"><Table>
                            <THead>
                                <Tr>
                                    <Th>{ha('plans.year')}</Th><Th>{ha('plans.planTitle')}</Th><Th>{ha('plans.audits')}</Th><Th>{ha('common.state')}</Th>
                                    <Th>{ha('plans.approvedBy')}</Th><Th>{ha('plans.approvedAt')}</Th><Th className="text-end">{ha('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {plans.data.map((plan) => (
                                    <Tr key={plan.id}>
                                        <Td className="whitespace-nowrap font-medium">{plan.fiscal_year}</Td>
                                        <Td>{plan.title}</Td>
                                        <Td>{plan.engagements_count}</Td>
                                        <Td><span className={badgeClassName(plan.status === 'approved' ? 'success' : 'neutral')}>{ha(`planStatus.${plan.status}`)}</span></Td>
                                        <Td>{plan.approved_by ?? '—'}</Td>
                                        <Td className="whitespace-nowrap">{dateTime(plan.approved_at)}</Td>
                                        <Td className="whitespace-nowrap text-end">
                                            {can.manage && plan.status === 'draft' ? (
                                                <div className="flex justify-end">
                                                    <AppActionMenu items={[
                                                        { label: ha('common.edit'), href: route('hr-audit.plans.edit', plan.id), icon: <PencilIcon className="h-4 w-4" /> },
                                                        { label: ha('plans.approve'), onClick: () => setApproving(plan), icon: <CheckCircle className="h-4 w-4" /> },
                                                    ]} />
                                                </div>
                                            ) : <span aria-hidden>—</span>}
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TableCard>
                <ListPagination meta={plans} />
            </div>

            <ConfirmationDialog open={approving !== null} onClose={() => setApproving(null)} loading={busy}
                title={ha('plans.approveTitle')} description={ha('plans.approveDescription', { year: approving?.fiscal_year ?? '' })}
                confirmLabel={ha('plans.approve')} cancelLabel={ha('common.cancel')}
                onConfirm={() => approving && router.post(route('hr-audit.plans.approve', approving.id), {}, {
                    preserveScroll: true,
                    onStart: () => setBusy(true),
                    onFinish: () => { setBusy(false); setApproving(null); },
                })} />
        </AuthenticatedLayout>
    );
}
