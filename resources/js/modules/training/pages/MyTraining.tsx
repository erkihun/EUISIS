import EmptyState from '@/Components/EmptyState';
import PageHeader from '@/Components/PageHeader';
import { Table, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import ProfileTabs from '@/Components/employees/portal/ProfileTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, Field, ParticipantStatusBadge, RATINGS, TitledTable,
    cardCls, inputCls, linkCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, useTraining,
    type TrainingEvaluation, type TrainingParticipant, type TrainingSession,
} from '@/modules/training/lib';
import { Head, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type JSX } from 'react';

type Row = TrainingParticipant & { session: TrainingSession; evaluation: TrainingEvaluation | null };

interface Props {
    trainingUpcoming: Row[];
    trainingHistory: Row[];
}

/** My Portal > My trainings: the trainings the employee is invited to, and those already taken. */
export default function MyTraining({ trainingUpcoming: upcoming, trainingHistory: history }: Props): JSX.Element {
    const { tt, period } = useTraining();
    const [rating, setRating] = useState<Row | null>(null);
    const form = useForm({ content_rating: '', trainer_rating: '', organization_rating: '', usefulness_rating: '', comment: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!rating) return;
        form.post(route('employee.training.evaluate', rating.id), { preserveScroll: true, onSuccess: () => { setRating(null); form.reset(); } });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={tt('my.title')} description={tt('my.description')} />}>
            <Head title={tt('my.title')} />
            <div className="space-y-4 pb-4">
                <ProfileTabs />
                <ActionErrors except={rating ? [...RATINGS, 'comment'] : []} />

                <TitledTable title={tt('my.upcomingTitle')}>
                    {upcoming.length === 0 ? <EmptyState title={tt('my.upcomingEmptyTitle')} description={tt('my.upcomingEmpty')} /> : (
                        <TableTools id="my-training-upcoming"><Table>
                            <THead><Tr><Th>{tt('programs.training')}</Th><Th>{tt('sessions.dates')}</Th><Th className="text-end">{tt('sessionShow.days')}</Th><Th>{tt('sessions.venue')}</Th><Th>{tt('sessions.trainer')}</Th></Tr></THead>
                            <TBody>
                                {upcoming.map((row) => (
                                    <Tr key={row.id}>
                                        <Td className="font-medium text-(--app-foreground)">{row.session.program?.title ?? '—'}</Td>
                                        <Td className="whitespace-nowrap">{period(row.session.starts_on, row.session.ends_on)}</Td>
                                        <Td className="text-end tabular-nums">{row.session.days}</Td>
                                        <Td>{row.session.venue}</Td>
                                        <Td>{row.session.trainer ?? '—'}</Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TitledTable>

                {rating && (
                    <form onSubmit={submit} className={cx(cardCls, 'space-y-4')} noValidate aria-labelledby="my-training-rate-title">
                        <div>
                            <h2 id="my-training-rate-title" className={sectionTitleCls}>{tt('my.evaluateTitle', { title: rating.session.program?.title ?? '' })}</h2>
                            <p className={mutedCls}>{tt('my.evaluateHelp')}</p>
                        </div>
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                            {RATINGS.map((field) => (
                                <Field key={field} label={tt(`rating.${field}`)} htmlFor={`rate-${field}`} error={form.errors[field]}>
                                    <select id={`rate-${field}`} className={inputCls} required value={form.data[field]} onChange={(e) => form.setData(field, e.target.value)}>
                                        <option value="">{tt('common.choose')}</option>
                                        {[5, 4, 3, 2, 1].map((value) => <option key={value} value={value}>{tt(`score.${value}`)}</option>)}
                                    </select>
                                </Field>
                            ))}
                            <Field label={tt('my.comment')} htmlFor="rate-comment" error={form.errors.comment} className="md:col-span-2 xl:col-span-4">
                                <textarea id="rate-comment" className={textareaCls} rows={3} maxLength={2000} value={form.data.comment} onChange={(e) => form.setData('comment', e.target.value)} />
                            </Field>
                        </div>
                        <div className="flex flex-wrap justify-end gap-2">
                            <button type="button" className={secondaryBtn} onClick={() => setRating(null)}>{tt('common.cancel')}</button>
                            <button type="submit" className={primaryBtn} disabled={form.processing}>{tt('my.send')}</button>
                        </div>
                    </form>
                )}

                <TitledTable title={tt('my.historyTitle')}>
                    {history.length === 0 ? <EmptyState title={tt('my.historyEmptyTitle')} description={tt('my.historyEmpty')} /> : (
                        <TableTools id="my-training-history"><Table>
                            <THead>
                                <Tr>
                                    <Th>{tt('programs.training')}</Th><Th>{tt('common.category')}</Th><Th>{tt('sessions.dates')}</Th><Th>{tt('my.result')}</Th>
                                    <Th className="text-end">{tt('sessionShow.daysAttendedShort')}</Th><Th>{tt('sessionShow.certificate')}</Th><Th>{tt('my.opinion')}</Th>
                                </Tr>
                            </THead>
                            <TBody>
                                {history.map((row) => (
                                    <Tr key={row.id}>
                                        <Td className="font-medium text-(--app-foreground)">{row.session.program?.title ?? '—'}</Td>
                                        <Td>{row.session.program ? tt(`category.${row.session.program.category}`) : '—'}</Td>
                                        <Td className="whitespace-nowrap">{period(row.session.starts_on, row.session.ends_on)}</Td>
                                        <Td><ParticipantStatusBadge status={row.status} /></Td>
                                        <Td className="text-end tabular-nums">{row.days_attended ?? '—'}</Td>
                                        <Td className="whitespace-nowrap font-mono text-xs">{row.certificate_number ?? '—'}</Td>
                                        <Td>
                                            {row.evaluation ? <span className={mutedCls}>{tt('my.evaluated')}</span>
                                                : row.status === 'completed'
                                                    ? <button type="button" className={linkCls} onClick={() => { form.reset(); form.clearErrors(); setRating(row); }}>{tt('my.evaluate')}</button>
                                                    : '—'}
                                        </Td>
                                    </Tr>
                                ))}
                            </TBody>
                        </Table></TableTools>
                    )}
                </TitledTable>
            </div>
        </AuthenticatedLayout>
    );
}
