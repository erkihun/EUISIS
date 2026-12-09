import ConfirmationDialog from '@/Components/ConfirmationDialog';
import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import { Table, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Detail, Field, Figure, Notice, OUTCOMES, ParticipantStatusBadge, RATINGS, SessionStatusBadge, TitledTable,
    cardCls, dangerBtn, inputCls, linkCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, useTraining,
    type Outcome, type Rating, type TrainingParticipant, type TrainingSession,
} from '@/modules/training/lib';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type JSX } from 'react';

type Participant = TrainingParticipant & { can_remove: boolean };
interface Hit { id: string; employee_number: string | null; full_name: string | null; name_en: string | null; organization?: { name_en?: string | null; name_am?: string | null } | string | null }
interface Result { outcome: Outcome; days_attended: string }

interface Props {
    trainingSession: TrainingSession & { taken: number };
    trainingParticipants: Participant[];
    trainingEvaluations: { count: number; averages: Record<Rating, number>; comments: string[] } | null;
    trainingCanManage: boolean;
    trainingCanNominate: boolean;
}

/** One training: who is put forward, who is confirmed, and, once it is given, each participant's result. */
export default function SessionShow({ trainingSession: session, trainingParticipants: participants, trainingEvaluations: evaluations, trainingCanManage: canManage, trainingCanNominate: canNominate }: Props): JSX.Element {
    const { tt, name, person, period, am } = useTraining();
    const [term, setTerm] = useState('');
    const [hits, setHits] = useState<Hit[] | null>(null);
    const [busy, setBusy] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const [removing, setRemoving] = useState<Participant | null>(null);
    const [recording, setRecording] = useState(false);
    const confirmed = participants.filter((participant) => participant.status === 'confirmed');
    const [results, setResults] = useState<Record<string, Result>>({});
    const tracking = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setCancelling(false); setRemoving(null); } };

    // The platform's employee picker: already limited to the institutions the signed-in user may see.
    useEffect(() => {
        const query = term.trim();
        if (query.length < 2) { setHits(null); return; }
        const controller = new AbortController();
        const handle = window.setTimeout(() => {
            fetch(route('lookup.employees', { q: query }), { signal: controller.signal, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((response) => (response.ok ? response.json() : { data: [] }))
                .then((body: { data?: Hit[] }) => setHits(body.data ?? []))
                .catch(() => undefined);
        }, 300);

        return () => { window.clearTimeout(handle); controller.abort(); };
    }, [term]);

    const already = new Set(participants.map((participant) => participant.employee?.id));
    const hitName = (hit: Hit): string => (am ? hit.full_name || hit.name_en : hit.name_en || hit.full_name) ?? '—';
    const hitOrg = (hit: Hit): string => (typeof hit.organization === 'string' ? hit.organization : hit.organization ? name(hit.organization) : '');
    const nominate = (hit: Hit) => router.post(route('training.sessions.nominate', session.id), { employee_id: hit.id }, { ...tracking, onSuccess: () => { setTerm(''); setHits(null); } });

    const startRecording = () => {
        setResults(Object.fromEntries(confirmed.map((participant) => [participant.id, { outcome: 'completed' as Outcome, days_attended: String(session.days) }])));
        setRecording(true);
    };
    const setResult = (id: string, patch: Partial<Result>) => setResults((current) => ({ ...current, [id]: { ...current[id], ...patch } }));
    const complete = (event: FormEvent) => {
        event.preventDefault();
        const payload = Object.fromEntries(Object.entries(results).map(([id, result]) => [id, { outcome: result.outcome, days_attended: result.outcome === 'absent' ? 0 : Number(result.days_attended) || 0 }]));
        router.post(route('training.sessions.complete', session.id), { results: payload }, { ...tracking, onSuccess: () => setRecording(false) });
    };

    return (
        <AuthenticatedLayout header={
            <PageHeader title={session.program?.title ?? tt('sessions.title')} description={`${period(session.starts_on, session.ends_on)} · ${session.venue}`}
                backHref={route('training.sessions.index')} actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <SessionStatusBadge status={session.status} />
                        {canManage && session.status === 'scheduled' && <Link href={route('training.sessions.edit', session.id)} className={secondaryBtn}>{tt('common.edit')}</Link>}
                        {canManage && session.status === 'scheduled' && <button type="button" className={dangerBtn} onClick={() => setCancelling(true)}>{tt('sessionShow.cancel')}</button>}
                        {canManage && session.status === 'scheduled' && session.started && confirmed.length > 0 && !recording && (
                            <button type="button" className={primaryBtn} onClick={startRecording}>{tt('sessionShow.record')}</button>
                        )}
                    </div>
                } />
        }>
            <Head title={session.program?.title ?? tt('sessions.title')} />
            <div className="space-y-4 pb-4">
                <ActionErrors />
                {session.status === 'cancelled' && session.cancellation_reason && <Notice tone="warning">{tt('sessionShow.cancelledNotice', { reason: session.cancellation_reason })}</Notice>}

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Figure label={tt('sessionShow.seats')} value={tt('sessionShow.seatsValue', { taken: session.taken, capacity: session.capacity })} />
                    <Figure label={tt('sessionShow.days')} value={session.days} />
                    <Figure label={tt('sessions.trainer')} value={session.trainer ?? '—'} />
                    <Figure label={tt('common.category')} value={session.program ? tt(`category.${session.program.category}`) : '—'} />
                </div>
                {session.notes && <dl className={cardCls}><Detail label={tt('sessionForm.notes')}>{session.notes}</Detail></dl>}

                {canNominate && session.open && (
                    <section className={cx(cardCls, 'space-y-3')} aria-labelledby="training-nominate-title">
                        <div>
                            <h2 id="training-nominate-title" className={sectionTitleCls}>{tt(canManage ? 'sessionShow.addTitle' : 'sessionShow.nominateTitle')}</h2>
                            <p className={mutedCls}>{tt(canManage ? 'sessionShow.addHelp' : 'sessionShow.nominateHelp')}</p>
                        </div>
                        <Field label={tt('sessionShow.searchEmployee')} htmlFor="training-employee-search" help={tt('sessionShow.searchHelp')} className="max-w-xl">
                            <input id="training-employee-search" type="search" className={inputCls} autoComplete="off" value={term} onChange={(e) => setTerm(e.target.value)} />
                        </Field>
                        {hits !== null && (hits.length === 0 ? <p className={mutedCls}>{tt('sessionShow.noMatches')}</p> : (
                            <ul className="max-w-3xl divide-y divide-(--app-border) rounded-control border border-(--app-border)">
                                {hits.map((hit) => (
                                    <li key={hit.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm">
                                        <span>
                                            <span className="font-medium text-(--app-foreground)">{hitName(hit)}</span>
                                            <span className={cx(mutedCls, 'ms-2 text-xs')}>{[hit.employee_number, hitOrg(hit)].filter(Boolean).join(' · ')}</span>
                                        </span>
                                        {already.has(hit.id)
                                            ? <span className={cx(mutedCls, 'text-xs')}>{tt('sessionShow.alreadyListed')}</span>
                                            : <button type="button" className={secondaryBtn} disabled={busy} onClick={() => nominate(hit)}>{tt(canManage ? 'sessionShow.add' : 'sessionShow.nominate')}</button>}
                                    </li>
                                ))}
                            </ul>
                        ))}
                    </section>
                )}

                {recording ? (
                    <form onSubmit={complete} className="space-y-4" noValidate>
                        <TitledTable title={tt('sessionShow.recordTitle')} aside={<span className={mutedCls}>{tt('sessionShow.recordHelp')}</span>}>
                            <TableTools id="training-session-results"><Table>
                                <THead>
                                    <Tr><Th>{tt('common.employee')}</Th><Th>{tt('common.institution')}</Th><Th>{tt('sessionShow.outcome')}</Th><Th>{tt('sessionShow.daysAttended', { days: session.days })}</Th></Tr>
                                </THead>
                                <TBody>
                                    {confirmed.map((participant) => (
                                        <Tr key={participant.id}>
                                            <Td className="font-medium text-(--app-foreground)">{person(participant.employee)}</Td>
                                            <Td>{name(participant.organization)}</Td>
                                            <Td>
                                                <select aria-label={tt('sessionShow.outcome')} className={cx(inputCls, 'min-w-40')} value={results[participant.id]?.outcome ?? 'completed'}
                                                    onChange={(e) => setResult(participant.id, { outcome: e.target.value as Outcome })}>
                                                    {OUTCOMES.map((outcome) => <option key={outcome} value={outcome}>{tt(`participantStatus.${outcome}`)}</option>)}
                                                </select>
                                            </Td>
                                            <Td>
                                                <input type="number" inputMode="numeric" min={0} max={session.days} aria-label={tt('sessionShow.daysAttended', { days: session.days })} className={cx(inputCls, 'max-w-28')}
                                                    disabled={results[participant.id]?.outcome === 'absent'} value={results[participant.id]?.outcome === 'absent' ? '0' : results[participant.id]?.days_attended ?? ''}
                                                    onChange={(e) => setResult(participant.id, { days_attended: e.target.value })} />
                                            </Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table></TableTools>
                        </TitledTable>
                        <Notice tone="warning">{tt('sessionShow.recordWarning')}</Notice>
                        <div className="flex flex-wrap justify-end gap-2">
                            <button type="button" className={secondaryBtn} onClick={() => setRecording(false)}>{tt('common.cancel')}</button>
                            <button type="submit" className={primaryBtn} disabled={busy}>{tt('sessionShow.recordSave')}</button>
                        </div>
                    </form>
                ) : (
                    <TitledTable title={tt(canManage ? 'sessionShow.participantsTitle' : 'sessionShow.ourParticipantsTitle')}>
                        {participants.length === 0 ? <EmptyState title={tt('sessionShow.emptyTitle')} description={tt(session.open ? 'sessionShow.emptyDescription' : 'sessionShow.emptyClosed')} /> : (
                            <TableTools id="training-session-participants"><Table>
                                <THead>
                                    <Tr>
                                        <Th>{tt('sessionShow.employeeNumber')}</Th><Th>{tt('common.employee')}</Th><Th>{tt('common.institution')}</Th><Th>{tt('common.status')}</Th>
                                        <Th className="text-end">{tt('sessionShow.daysAttendedShort')}</Th><Th>{tt('sessionShow.certificate')}</Th><Th className="text-end">{tt('common.actions')}</Th>
                                    </Tr>
                                </THead>
                                <TBody>
                                    {participants.map((participant) => (
                                        <Tr key={participant.id}>
                                            <Td className="whitespace-nowrap font-mono text-xs">{participant.employee?.employee_number ?? '—'}</Td>
                                            <Td className="font-medium text-(--app-foreground)">{person(participant.employee)}</Td>
                                            <Td>{name(participant.organization)}</Td>
                                            <Td><ParticipantStatusBadge status={participant.status} /></Td>
                                            <Td className="text-end tabular-nums">{participant.days_attended ?? '—'}</Td>
                                            <Td className="whitespace-nowrap font-mono text-xs">{participant.certificate_number ?? '—'}</Td>
                                            <Td className="whitespace-nowrap text-end">
                                                <div className="flex justify-end gap-2">
                                                    {canManage && session.status === 'scheduled' && participant.status === 'nominated' && (
                                                        <button type="button" className={linkCls} disabled={busy} onClick={() => router.post(route('training.participants.confirm', participant.id), {}, tracking)}>{tt('sessionShow.confirm')}</button>
                                                    )}
                                                    {participant.can_remove && (
                                                        <button type="button" className="font-medium text-red-700 hover:underline dark:text-red-400" disabled={busy} onClick={() => setRemoving(participant)}>{tt('common.remove')}</button>
                                                    )}
                                                </div>
                                            </Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table></TableTools>
                        )}
                    </TitledTable>
                )}

                {evaluations && session.status === 'completed' && (
                    <section className={cx(cardCls, 'space-y-3')} aria-labelledby="training-evaluations-title">
                        <div>
                            <h2 id="training-evaluations-title" className={sectionTitleCls}>{tt('sessionShow.evaluationsTitle')}</h2>
                            <p className={mutedCls}>{tt(evaluations.count === 0 ? 'sessionShow.evaluationsNone' : 'sessionShow.evaluationsCount', { count: evaluations.count })}</p>
                        </div>
                        {evaluations.count > 0 && (
                            <>
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                    {RATINGS.map((rating) => <Figure key={rating} label={tt(`rating.${rating}`)} value={tt('sessionShow.outOfFive', { value: evaluations.averages[rating] })} />)}
                                </div>
                                {evaluations.comments.length > 0 && (
                                    <div>
                                        <h3 className="text-sm font-semibold text-(--app-foreground)">{tt('sessionShow.comments')}</h3>
                                        <ul className={cx(mutedCls, 'mt-2 list-disc space-y-1 ps-5')}>{evaluations.comments.map((comment, index) => <li key={index} className="whitespace-pre-line">{comment}</li>)}</ul>
                                    </div>
                                )}
                            </>
                        )}
                    </section>
                )}
            </div>

            <ConfirmationDialog open={cancelling} onClose={() => setCancelling(false)} loading={busy} variant="danger" requireReason reasonLabel={tt('sessionShow.cancelReason')}
                title={tt('sessionShow.cancelConfirmTitle')} description={tt('sessionShow.cancelConfirmBody')} confirmLabel={tt('sessionShow.cancel')} cancelLabel={tt('common.back')}
                onConfirm={(reason) => router.post(route('training.sessions.cancel', session.id), { reason: reason ?? '' }, tracking)} />
            <ConfirmationDialog open={removing !== null} onClose={() => setRemoving(null)} loading={busy} variant="danger"
                title={tt('sessionShow.removeConfirmTitle')} description={removing ? tt('sessionShow.removeConfirmBody', { name: person(removing.employee) }) : ''}
                confirmLabel={tt('common.remove')} cancelLabel={tt('common.cancel')}
                onConfirm={() => removing && router.delete(route('training.participants.remove', removing.id), tracking)} />
        </AuthenticatedLayout>
    );
}
