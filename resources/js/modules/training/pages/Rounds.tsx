import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import { EyeIcon, PencilIcon, Plus } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, ListPagination, Table, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ActionErrors, RoundStatusBadge, TitledTable, linkCls, primaryBtn, useTraining, type Paginated, type TrainingRound } from '@/modules/training/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type JSX } from 'react';

type Row = TrainingRound & { waiting_count: number; accepted_count: number; sent_count: number };

interface Props {
    trainingRounds: Paginated<Row>;
}

/** Training > Needs rounds: the training unit opens a round and follows what the institutions send. */
export default function Rounds({ trainingRounds: rounds }: Props): JSX.Element {
    const { tt, period } = useTraining();
    const [pending, setPending] = useState<{ round: Row; action: 'open' | 'close' } | null>(null);
    const [busy, setBusy] = useState(false);

    const run = () => {
        if (!pending) return;
        router.post(route(`training.rounds.${pending.action}`, pending.round.id), {}, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => { setBusy(false); setPending(null); },
        });
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={tt('rounds.title')} description={tt('rounds.description')} actions={
                <Link href={route('training.rounds.create')} className={cx(primaryBtn, 'gap-2')}><Plus className="h-4 w-4" aria-hidden />{tt('rounds.add')}</Link>
            } />
        }>
            <Head title={tt('rounds.title')} />
            <div className="space-y-4 pb-4">
                <ActionErrors />
                <TitledTable title={tt('rounds.tableTitle')}>
                    {rounds.data.length === 0 ? <EmptyState title={tt('rounds.emptyTitle')} description={tt('rounds.emptyDescription')} /> : (
                        <TableTools id="training-rounds"><Table>
                            <THead>
                                <Tr>
                                    <Th>{tt('rounds.round')}</Th><Th>{tt('common.budgetYear')}</Th><Th>{tt('rounds.period')}</Th>
                                    <Th className="text-end">{tt('rounds.sent')}</Th><Th className="text-end">{tt('rounds.waiting')}</Th><Th className="text-end">{tt('rounds.accepted')}</Th>
                                    <Th>{tt('common.status')}</Th><Th className="text-end">{tt('common.actions')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {rounds.data.map((round) => (
                                    <Tr key={round.id}>
                                        <Td><Link href={route('training.rounds.show', round.id)} className={linkCls}>{round.title}</Link></Td>
                                        <Td>{round.budget_year}</Td>
                                        <Td className="whitespace-nowrap">{period(round.opens_on, round.closes_on)}</Td>
                                        <Td className="text-end tabular-nums">{round.sent_count}</Td>
                                        <Td className="text-end tabular-nums">{round.waiting_count}</Td>
                                        <Td className="text-end tabular-nums">{round.accepted_count}</Td>
                                        <Td><RoundStatusBadge round={round} /></Td>
                                        <Td className="whitespace-nowrap text-end">
                                            <div className="flex justify-end">
                                                <AppActionMenu items={[
                                                    { label: tt('common.open'), href: route('training.rounds.show', round.id), icon: <EyeIcon className="h-4 w-4" /> },
                                                    { label: tt('common.edit'), href: route('training.rounds.edit', round.id), icon: <PencilIcon className="h-4 w-4" /> },
                                                    { label: tt('rounds.openRound'), onClick: () => setPending({ round, action: 'open' }), show: round.status !== 'open' },
                                                    { label: tt('rounds.closeRound'), variant: 'warning', onClick: () => setPending({ round, action: 'close' }), show: round.status === 'open' },
                                                ]} />
                                            </div>
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TitledTable>
                <ListPagination meta={rounds} />
            </div>

            <ConfirmationDialog open={pending !== null} onClose={() => setPending(null)} loading={busy} onConfirm={run}
                variant={pending?.action === 'close' ? 'warning' : 'default'}
                title={pending ? tt(`rounds.${pending.action}ConfirmTitle`) : ''}
                description={pending ? tt(`rounds.${pending.action}ConfirmBody`, { title: pending.round.title }) : ''}
                confirmLabel={pending ? tt(`rounds.${pending.action}Round`) : undefined} cancelLabel={tt('common.cancel')} />
        </AuthenticatedLayout>
    );
}
