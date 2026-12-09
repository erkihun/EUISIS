import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import { FilterField, FilterPanel, ListPagination, Table, TableTools, TBody, Td, Th, THead, Tr } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, SessionStatusBadge, TitledTable, inputCls, linkCls, useTraining, type Paginated, type TrainingSession } from '@/modules/training/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    trainingSessions: Paginated<TrainingSession>;
    trainingFilters: { status: string; search: string };
    trainingCanManage: boolean;
}

/** Training > Trainings: every scheduled training. An institution's officer sees them to put employees forward. */
export default function Sessions({ trainingSessions: sessions, trainingFilters: filters, trainingCanManage: canManage }: Props): JSX.Element {
    const { tt, period } = useTraining();
    const [draft, setDraft] = useState(filters);

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(route('training.sessions.index'), Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveState: true });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={tt('sessions.title')} description={tt(canManage ? 'sessions.description' : 'sessions.descriptionOfficer')} />}>
            <Head title={tt('sessions.title')} />
            <div className="space-y-4 pb-4">
                <ActionErrors />
                <FilterPanel onSubmit={apply} onReset={() => router.get(route('training.sessions.index'))} hasActiveFilters={filters.status !== '' || filters.search !== ''}>
                    <FilterField label={tt('common.search')} wide>
                        <input type="search" className={inputCls} value={draft.search} onChange={(e) => setDraft({ ...draft, search: e.target.value })} />
                    </FilterField>
                    <FilterField label={tt('common.status')}>
                        <select className={inputCls} value={draft.status} onChange={(e) => setDraft({ ...draft, status: e.target.value })}>
                            <option value="">{tt('common.all')}</option>
                            {(['scheduled', 'completed', 'cancelled'] as const).map((status) => <option key={status} value={status}>{tt(`sessionStatus.${status}`)}</option>)}
                        </select>
                    </FilterField>
                </FilterPanel>

                <TitledTable title={tt('sessions.tableTitle')}>
                    {sessions.data.length === 0 ? <EmptyState title={tt('sessions.emptyTitle')} description={tt(canManage ? 'sessions.emptyDescription' : 'sessions.emptyOfficer')} /> : (
                        <TableTools id="training-sessions"><Table>
                            <THead>
                                <Tr>
                                    <Th>{tt('programs.training')}</Th><Th>{tt('common.category')}</Th><Th>{tt('sessions.dates')}</Th><Th>{tt('sessions.venue')}</Th>
                                    <Th className="text-end">{tt('sessions.capacity')}</Th><Th className="text-end">{tt(canManage ? 'sessions.nominated' : 'sessions.ourNominated')}</Th>
                                    <Th className="text-end">{tt(canManage ? 'sessions.confirmed' : 'sessions.ourConfirmed')}</Th><Th className="text-end">{tt(canManage ? 'sessions.completed' : 'sessions.ourCompleted')}</Th>
                                    <Th>{tt('common.status')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {sessions.data.map((session) => (
                                    <Tr key={session.id}>
                                        <Td><Link href={route('training.sessions.show', session.id)} className={linkCls}>{session.program?.title ?? '—'}</Link></Td>
                                        <Td>{session.program ? tt(`category.${session.program.category}`) : '—'}</Td>
                                        <Td className="whitespace-nowrap">{period(session.starts_on, session.ends_on)}</Td>
                                        <Td>{session.venue}</Td>
                                        <Td className="text-end tabular-nums">{session.capacity}</Td>
                                        <Td className="text-end tabular-nums">{session.nominated_count ?? 0}</Td>
                                        <Td className="text-end tabular-nums">{session.confirmed_count ?? 0}</Td>
                                        <Td className="text-end tabular-nums">{session.completed_count ?? 0}</Td>
                                        <Td><SessionStatusBadge status={session.status} /></Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TitledTable>
                <ListPagination meta={sessions} />
            </div>
        </AuthenticatedLayout>
    );
}
