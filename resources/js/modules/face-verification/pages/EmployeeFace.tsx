import FaceCapture, { type FaceChallengeData } from '@/Components/FaceCapture';
import PageHeader from '@/Components/PageHeader';
import { Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, ConsentNotice, Field, Notice, ResultBadge, cardCls, dangerBtn, inputCls, mutedCls, primaryBtn, secondaryBtn, sectionTitleCls, useFace,
    type Bilingual, type FaceAttempt, type FaceConsent, type FaceEmployee, type FaceEnrollment,
} from '@/modules/face-verification/lib';
import { Head, Link, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    faceEmployee: FaceEmployee & { organization: Bilingual | null; active: boolean };
    faceConsent: FaceConsent | null;
    faceEnrollment: FaceEnrollment | null;
    faceAttempts: FaceAttempt[] | null;
    faceAvailable: boolean;
    faceCan: { enroll: boolean };
}

/** One employee's consent and enrolment, and enrolment at the HR officer's camera (ADR 0063 §4). */
export default function EmployeeFace({ faceEmployee: employee, faceConsent: consent, faceEnrollment: enrollment, faceAttempts: attempts, faceAvailable: available, faceCan: can }: Props): JSX.Element {
    const { ft, name, person, date, dateTime, reason } = useFace();
    const consentForm = useForm({ document_reference: '', confirm: false });
    const removeForm = useForm({ reason: '' });
    const [removing, setRemoving] = useState(false);
    const [answer, setAnswer] = useState<{ tone: 'success' | 'danger'; text: string } | null>(null);

    const recordConsent = (event: FormEvent) => {
        event.preventDefault();
        consentForm.post(route('face-verification.employees.consent', employee.id), { preserveScroll: true });
    };

    const remove = (event: FormEvent) => {
        event.preventDefault();
        removeForm.delete(route('face-verification.employees.enrollment.destroy', employee.id), { preserveScroll: true, onSuccess: () => { setRemoving(false); removeForm.reset(); } });
    };

    const getChallenge = async (): Promise<FaceChallengeData> => (await axios.post<FaceChallengeData>(route('face-verification.employees.challenge', employee.id))).data;

    const enroll = async (challenge: FaceChallengeData, frames: string[]) => {
        try {
            await axios.post(route('face-verification.employees.enroll', employee.id), { challenge: challenge.token, frames });
            setAnswer({ tone: 'success', text: ft('employee.enrolledNow') });
            router.reload({ only: ['faceEnrollment', 'faceAttempts'] });
        } catch (error) {
            const code = axios.isAxiosError(error) ? (error.response?.data as { reason?: string } | undefined)?.reason : undefined;
            setAnswer({ tone: 'danger', text: reason(code ?? 'other') });
            router.reload({ only: ['faceAttempts'] });
        }
    };

    const title = `${person(employee)}${employee.employee_number ? ` · ${employee.employee_number}` : ''}`;

    return (
        <AuthenticatedLayout header={
            <PageHeader title={title} description={name(employee.organization)} actions={
                <Link href={route('face-verification.index')} className={secondaryBtn}>{ft('common.back')}</Link>
            } />
        }>
            <Head title={title} />
            <div className="space-y-4 pb-4">
                <ActionErrors except={['document_reference', 'confirm', 'reason']} />
                {!available && <Notice tone="warning">{ft('common.offNotice')}</Notice>}
                {!employee.active && <Notice tone="warning">{ft('employee.notActive')}</Notice>}

                <div className="grid items-start gap-4 xl:grid-cols-2">
                    <section className={cx(cardCls, 'space-y-4')} aria-labelledby="face-consent-title">
                        <h2 id="face-consent-title" className={sectionTitleCls}>{ft('employee.consentTitle')}</h2>
                        {consent ? (
                            <div className="space-y-1 text-sm">
                                <p>{ft('employee.consentOn', { date: date(consent.given_at) })}</p>
                                <p className={mutedCls}>{ft(`consentStatus.${consent.channel}`)}{consent.document_reference ? ` · ${consent.document_reference}` : ''}</p>
                            </div>
                        ) : (
                            <>
                                <Notice tone="warning">{ft('employee.noConsent')}</Notice>
                                {can.enroll && employee.active && (
                                    <form onSubmit={recordConsent} className="space-y-3" noValidate>
                                        <details className="rounded-control border border-(--app-border) p-3"><summary className="cursor-pointer text-sm font-medium">{ft('notice.title')}</summary><div className="mt-2"><ConsentNotice retentionDays={90} /></div></details>
                                        <Field label={ft('employee.documentReference')} htmlFor="face-document-reference" help={ft('employee.documentReferenceHelp')} error={consentForm.errors.document_reference}>
                                            <input id="face-document-reference" className={inputCls} maxLength={120} value={consentForm.data.document_reference} onChange={(e) => consentForm.setData('document_reference', e.target.value)} />
                                        </Field>
                                        <label className="flex items-start gap-2 text-sm">
                                            <input type="checkbox" className="mt-1" checked={consentForm.data.confirm} onChange={(e) => consentForm.setData('confirm', e.target.checked)} />
                                            <span>{ft('employee.confirm')}</span>
                                        </label>
                                        {consentForm.errors.confirm && <p className="text-xs text-red-700 dark:text-red-400">{consentForm.errors.confirm}</p>}
                                        <button type="submit" className={primaryBtn} disabled={consentForm.processing || !consentForm.data.confirm}>{ft('employee.recordConsent')}</button>
                                    </form>
                                )}
                            </>
                        )}

                        <div className="space-y-2 border-t border-(--app-border) pt-3 text-sm">
                            <p className="font-medium">{enrollment ? ft('employee.enrolled') : ft('employee.notEnrolled')}</p>
                            {enrollment && (
                                <>
                                    <p className={mutedCls}>{ft('employee.enrolledBy', { channel: ft(`enrollmentChannel.${enrollment.channel}`), date: date(enrollment.enrolled_at) })}</p>
                                    <p className={mutedCls}>{enrollment.last_verified_at ? ft('my.lastVerified', { date: dateTime(enrollment.last_verified_at) }) : ft('my.neverVerified')}</p>
                                    {!enrollment.current_model && <Notice tone="warning">{ft('employee.outdated')}</Notice>}
                                    {can.enroll && !removing && <button type="button" className={dangerBtn} onClick={() => setRemoving(true)}>{ft('employee.remove')}</button>}
                                    {removing && (
                                        <form onSubmit={remove} className="space-y-2" noValidate>
                                            <p className={mutedCls}>{ft('employee.removeDescription')}</p>
                                            <Field label={ft('employee.removeReason')} htmlFor="face-remove-reason" error={removeForm.errors.reason}>
                                                <textarea id="face-remove-reason" className={inputCls} rows={2} maxLength={500} value={removeForm.data.reason} onChange={(e) => removeForm.setData('reason', e.target.value)} />
                                            </Field>
                                            <div className="flex gap-2">
                                                <button type="submit" className={dangerBtn} disabled={removeForm.processing}>{ft('employee.remove')}</button>
                                                <button type="button" className={secondaryBtn} onClick={() => setRemoving(false)}>{ft('common.cancel')}</button>
                                            </div>
                                        </form>
                                    )}
                                </>
                            )}
                        </div>
                    </section>

                    {can.enroll && consent && available && employee.active && (
                        <section className={cx(cardCls, 'space-y-3')} aria-labelledby="face-enrol-title">
                            <h2 id="face-enrol-title" className={sectionTitleCls}>{ft('employee.enrollTitle')}</h2>
                            <p className={mutedCls}>{ft('employee.enrollHelp')}</p>
                            {answer && <Notice tone={answer.tone} role={answer.tone === 'danger' ? 'alert' : 'status'}>{answer.text}</Notice>}
                            <FaceCapture getChallenge={getChallenge} submit={enroll} onBegin={() => setAnswer(null)} startLabel={ft('employee.enrollTitle')} />
                        </section>
                    )}
                    {!can.enroll && consent && <Notice>{ft('employee.selfNote')}</Notice>}
                </div>

                {attempts !== null && (
                    <TableCard>
                        <div className="border-b border-(--app-border) px-4 py-3"><h2 className="text-sm font-semibold text-(--app-foreground)">{ft('employee.attemptsTitle')}</h2></div>
                        {attempts.length === 0 ? <p className={cx(mutedCls, 'p-4')}>{ft('my.noRecent')}</p> : (
                            <TableTools id="face-employee-attempts"><Table>
                                <THead><Tr><Th>{ft('attempts.when')}</Th><Th>{ft('attempts.purpose')}</Th><Th>{ft('attempts.result')}</Th><Th>{ft('attempts.reason')}</Th><Th className="text-end">{ft('attempts.score')}</Th></Tr></THead>
                                <TBody>
                                    {attempts.map((attempt) => (
                                        <Tr key={attempt.id}>
                                            <Td className="whitespace-nowrap">{dateTime(attempt.attempted_at)}</Td>
                                            <Td>{ft(`purpose.${attempt.purpose}`)}</Td>
                                            <Td><ResultBadge result={attempt.result} /></Td>
                                            <Td>{attempt.reason ? reason(attempt.reason) : '—'}</Td>
                                            <Td className="text-end tabular-nums">{attempt.score ?? '—'}</Td>
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table></TableTools>
                        )}
                    </TableCard>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
