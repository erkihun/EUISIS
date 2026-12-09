import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import { Plus } from '@/Components/Icons';
import PageHeader from '@/Components/PageHeader';
import { Table, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Detail, PriorityBadge, SessionStatusBadge, TitledTable,
    cardCls, dangerBtn, linkCls, primaryBtn, secondaryBtn, useTraining, type TrainingNeed, type TrainingProgram, type TrainingSession,
} from '@/modules/training/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type JSX } from 'react';

interface Props {
    trainingProgram: TrainingProgram;
    trainingNeeds: TrainingNeed[];
    trainingSessions: TrainingSession[];
}

/** One training of the plan: what it is, the needs it answers, and the times it is given. */
export default function ProgramShow({ trainingProgram: program, trainingNeeds: needs, trainingSessions: sessions }: Props): JSX.Element {
    const { tt, name, period, quarter, people } = useTraining();
    const [cancelling, setCancelling] = useState(false);
    const [busy, setBusy] = useState(false);
    const planned = program.status === 'planned';
    const money = program.budget_amount ? Number(program.budget_amount).toLocaleString(undefined, { minimumFractionDigits: 2 }) : '—';

    return (
        <AuthenticatedLayout header={
            <PageHeader title={program.title} description={tt('programShow.description', { year: program.budget_year, category: tt(`category.${program.category}`) })}
                backHref={route('training.programs.index', { year: program.budget_year })} actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <span className={badgeClassName(planned ? 'success' : 'neutral')}>{tt(`programStatus.${program.status}`)}</span>
                        {planned && <Link href={route('training.programs.edit', program.id)} className={secondaryBtn}>{tt('common.edit')}</Link>}
                        {planned && <button type="button" className={dangerBtn} onClick={() => setCancelling(true)}>{tt('programShow.cancel')}</button>}
                        {planned && <Link href={route('training.sessions.create', program.id)} className={cx(primaryBtn, 'gap-2')}><Plus className="h-4 w-4" aria-hidden />{tt('programShow.addSession')}</Link>}
                    </div>
                } />
        }>
            <Head title={program.title} />
            <div className="space-y-4 pb-4">
                <ActionErrors />
                <dl className={cx(cardCls, 'grid gap-4 sm:grid-cols-2 xl:grid-cols-4')}>
                    <Detail label={tt('programForm.plannedParticipants')}>{program.planned_participants}</Detail>
                    <Detail label={tt('programForm.plannedQuarter')}>{quarter(program.planned_quarter)}</Detail>
                    <Detail label={tt('programForm.durationDays')}>{program.duration_days ?? '—'}</Detail>
                    <Detail label={tt('programForm.budgetAmount')}>{money}</Detail>
                    {program.objective && <div className="sm:col-span-2 xl:col-span-4"><Detail label={tt('programForm.objective')}>{program.objective}</Detail></div>}
                </dl>

                <TitledTable title={tt('programShow.sessionsTitle')}>
                    {sessions.length === 0 ? <EmptyState title={tt('programShow.noSessionsTitle')} description={tt('programShow.noSessions')} /> : (
                        <TableTools id="training-program-sessions"><Table>
                            <THead>
                                <Tr>
                                    <Th>{tt('sessions.dates')}</Th><Th>{tt('sessions.venue')}</Th><Th>{tt('sessions.trainer')}</Th><Th className="text-end">{tt('sessions.capacity')}</Th>
                                    <Th className="text-end">{tt('sessions.nominated')}</Th><Th className="text-end">{tt('sessions.confirmed')}</Th><Th className="text-end">{tt('sessions.completed')}</Th><Th>{tt('common.status')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {sessions.map((session) => (
                                    <Tr key={session.id}>
                                        <Td className="whitespace-nowrap"><Link href={route('training.sessions.show', session.id)} className={linkCls}>{period(session.starts_on, session.ends_on)}</Link></Td>
                                        <Td>{session.venue}</Td>
                                        <Td>{session.trainer ?? '—'}</Td>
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

                <TitledTable title={tt('programShow.needsTitle')}>
                    {needs.length === 0 ? <EmptyState title={tt('programShow.noNeedsTitle')} description={tt('programShow.noNeeds')} /> : (
                        <TableTools id="training-program-needs"><Table>
                            <THead>
                                <Tr><Th>{tt('common.institution')}</Th><Th>{tt('needForm.title')}</Th><Th>{tt('needForm.targetGroup')}</Th><Th>{tt('needsRound.people')}</Th><Th>{tt('common.priority')}</Th><Th>{tt('needForm.preferredQuarter')}</Th></Tr>
                            </THead>
                            <TBody>
                                {needs.map((need) => (
                                    <Tr key={need.id}>
                                        <Td>{name(need.organization)}</Td>
                                        <Td className="font-medium text-(--app-foreground)">{need.title}</Td>
                                        <Td>{need.target_group}</Td>
                                        <Td className="whitespace-nowrap">{people(need)}</Td>
                                        <Td><PriorityBadge priority={need.priority} /></Td>
                                        <Td className="whitespace-nowrap">{quarter(need.preferred_quarter)}</Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TitledTable>
            </div>

            <ConfirmationDialog open={cancelling} onClose={() => setCancelling(false)} loading={busy} variant="danger"
                title={tt('programShow.cancelConfirmTitle')} description={tt('programShow.cancelConfirmBody', { title: program.title })}
                confirmLabel={tt('programShow.cancel')} cancelLabel={tt('common.cancel')}
                onConfirm={() => router.post(route('training.programs.cancel', program.id), {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setCancelling(false); } })} />
        </AuthenticatedLayout>
    );
}
