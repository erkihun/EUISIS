import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import { ListPagination, Table, TableTools, TBody, Td, Th, THead, Tr } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, InstitutionPicker, RoundStatusBadge, TitledTable, linkCls, mutedCls, useTraining, type Institution, type NeedStatus, type Paginated, type TrainingRound } from '@/modules/training/lib';
import { Head, Link } from '@inertiajs/react';
import type { JSX } from 'react';

type Row = TrainingRound & { counts: Partial<Record<NeedStatus, number>> };

interface Props {
    trainingRounds: Paginated<Row>;
    trainingOrganizations: Institution[];
    trainingOrganization: Institution | null;
}

/** Training > Our training needs: the rounds the training unit opened, and what this institution has in each. */
export default function Needs({ trainingRounds: rounds, trainingOrganizations: organizations, trainingOrganization: organization }: Props): JSX.Element {
    const { tt, name, date } = useTraining();
    const href = (round: Row) => route('training.needs.round', organization && organizations.length > 1 ? { round: round.id, organization: organization.id } : { round: round.id });

    return (
        <AuthenticatedLayout header={<PageHeader title={tt('needs.title')} description={tt('needs.description')} />}>
            <Head title={tt('needs.title')} />
            <div className="space-y-4 pb-4">
                <ActionErrors />
                <InstitutionPicker routeName="training.needs.index" organizations={organizations} current={organization} />
                <TitledTable title={tt('needs.tableTitle')} aside={organization ? <span className={mutedCls}>{name(organization)}</span> : undefined}>
                    {rounds.data.length === 0 ? <EmptyState title={tt('needs.emptyTitle')} description={tt('needs.emptyDescription')} /> : (
                        <TableTools id="training-needs-rounds"><Table>
                            <THead>
                                <Tr>
                                    <Th>{tt('rounds.round')}</Th><Th>{tt('common.budgetYear')}</Th><Th>{tt('needs.closesOn')}</Th><Th>{tt('common.status')}</Th>
                                    <Th className="text-end">{tt('needStatus.draft')}</Th><Th className="text-end">{tt('needStatus.submitted')}</Th>
                                    <Th className="text-end">{tt('needStatus.returned')}</Th><Th className="text-end">{tt('needStatus.accepted')}</Th><Th className="text-end">{tt('needStatus.declined')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {rounds.data.map((round) => (
                                    <Tr key={round.id}>
                                        <Td><Link href={href(round)} className={linkCls}>{round.title}</Link></Td>
                                        <Td>{round.budget_year}</Td>
                                        <Td className="whitespace-nowrap">{date(round.closes_on)}</Td>
                                        <Td><RoundStatusBadge round={round} /></Td>
                                        {(['draft', 'submitted', 'returned', 'accepted', 'declined'] as const).map((status) => (
                                            <Td key={status} className="text-end tabular-nums">{organization ? round.counts[status] ?? 0 : '—'}</Td>
                                        ))}
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TitledTable>
                <ListPagination meta={rounds} />
            </div>
        </AuthenticatedLayout>
    );
}
