import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import { PencilIcon, Plus, TrashIcon } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { AppActionMenu, Table, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, InstitutionPicker, NeedStatusBadge, Notice, PriorityBadge, RoundStatusBadge, TitledTable,
    cardCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, useTraining, type Institution, type TrainingNeed, type TrainingRound,
} from '@/modules/training/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type JSX } from 'react';

interface Props {
    trainingRound: TrainingRound;
    trainingNeeds: TrainingNeed[];
    trainingOrganizations: Institution[];
    trainingOrganization: Institution | null;
}

/** The needs one institution has in one round: entered one by one, then sent together to the training unit. */
export default function NeedsRound({ trainingRound: round, trainingNeeds: needs, trainingOrganizations: organizations, trainingOrganization: organization }: Props): JSX.Element {
    const { tt, name, date, quarter, people } = useTraining();
    const [sending, setSending] = useState(false);
    const [removing, setRemoving] = useState<TrainingNeed | null>(null);
    const [busy, setBusy] = useState(false);

    const several = organizations.length > 1;
    const query = organization && several ? { organization: organization.id } : {};
    const unsent = needs.filter((need) => need.status === 'draft' || need.status === 'returned');
    const canWrite = organization !== null && round.accepting;
    const tracking = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setSending(false); setRemoving(null); } };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={round.title} description={tt('needsRound.description', { year: round.budget_year, date: date(round.closes_on) })}
                backHref={route('training.needs.index', query)} actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <RoundStatusBadge round={round} />
                        {canWrite && <Link href={route('training.needs.create', { round: round.id, ...query })} className={cx(secondaryBtn, 'gap-2')}><Plus className="h-4 w-4" aria-hidden />{tt('needsRound.add')}</Link>}
                        {canWrite && unsent.length > 0 && <button type="button" className={primaryBtn} onClick={() => setSending(true)}>{tt('needsRound.send', { count: unsent.length })}</button>}
                    </div>
                } />
        }>
            <Head title={round.title} />
            <div className="space-y-4 pb-4">
                <ActionErrors />
                <InstitutionPicker routeName="training.needs.round" routeParams={round.id} organizations={organizations} current={organization} />
                {!round.accepting && <Notice tone="warning">{tt('needsRound.notAccepting')}</Notice>}
                {canWrite && unsent.length > 0 && <Notice>{tt('needsRound.unsentNotice', { count: unsent.length })}</Notice>}
                {round.instructions && (
                    <section className={cardCls} aria-labelledby="training-round-instructions">
                        <h2 id="training-round-instructions" className={sectionTitleCls}>{tt('needsRound.instructions')}</h2>
                        <p className={cx(mutedCls, 'mt-2 whitespace-pre-line')}>{round.instructions}</p>
                    </section>
                )}

                {organization && (
                    <TitledTable title={tt('needsRound.tableTitle')} aside={<span className={mutedCls}>{name(organization)}</span>}>
                        {needs.length === 0 ? <EmptyState title={tt('needsRound.emptyTitle')} description={tt(round.accepting ? 'needsRound.emptyDescription' : 'needsRound.emptyClosed')} /> : (
                            <TableTools id="training-needs-list"><Table>
                                <THead>
                                    <Tr>
                                        <Th>{tt('needForm.title')}</Th><Th>{tt('common.category')}</Th><Th>{tt('needForm.targetGroup')}</Th><Th>{tt('needsRound.people')}</Th>
                                        <Th>{tt('common.priority')}</Th><Th>{tt('needForm.preferredQuarter')}</Th><Th>{tt('common.status')}</Th><Th>{tt('needsRound.decision')}</Th>
                                        <Th className="text-end">{tt('common.actions')}</Th>
                                    </Tr>
                                </THead>
                                <TBody>
                                    {needs.map((need) => (
                                        <Tr key={need.id}>
                                            <Td className="font-medium text-(--app-foreground)">{need.title}</Td>
                                            <Td>{tt(`category.${need.category}`)}</Td>
                                            <Td>{need.target_group}</Td>
                                            <Td className="whitespace-nowrap">{people(need)}</Td>
                                            <Td><PriorityBadge priority={need.priority} /></Td>
                                            <Td className="whitespace-nowrap">{quarter(need.preferred_quarter)}</Td>
                                            <Td><NeedStatusBadge status={need.status} /></Td>
                                            <Td className="max-w-xs">{need.status === 'accepted' && need.program ? tt('needsRound.inProgram', { title: need.program.title }) : need.decision_note ?? '—'}</Td>
                                            <Td className="whitespace-nowrap text-end">
                                                <div className="flex justify-end">
                                                    <AppActionMenu items={[
                                                        { label: tt('common.edit'), href: route('training.needs.edit', need.id), icon: <PencilIcon className="h-4 w-4" />, show: need.editable && round.accepting },
                                                        { label: tt('common.remove'), variant: 'danger', icon: <TrashIcon className="h-4 w-4" />, onClick: () => setRemoving(need), show: need.editable },
                                                    ]} />
                                                </div>
                                            </Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table></TableTools>
                        )}
                    </TitledTable>
                )}
            </div>

            <ConfirmationDialog open={sending} onClose={() => setSending(false)} loading={busy}
                title={tt('needsRound.sendConfirmTitle')} description={tt('needsRound.sendConfirmBody', { count: unsent.length })}
                confirmLabel={tt('needsRound.sendConfirm')} cancelLabel={tt('common.cancel')}
                onConfirm={() => organization && router.post(route('training.needs.submit', round.id), { organization_id: organization.id }, tracking)} />
            <ConfirmationDialog open={removing !== null} onClose={() => setRemoving(null)} loading={busy} variant="danger"
                title={tt('needsRound.removeConfirmTitle')} description={removing ? tt('needsRound.removeConfirmBody', { title: removing.title }) : ''}
                confirmLabel={tt('common.remove')} cancelLabel={tt('common.cancel')}
                onConfirm={() => removing && router.delete(route('training.needs.destroy', removing.id), tracking)} />
        </AuthenticatedLayout>
    );
}
