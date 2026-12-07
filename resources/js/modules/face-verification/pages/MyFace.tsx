import ConfirmationDialog from '@/Components/ConfirmationDialog';
import FaceCapture, { type FaceChallengeData } from '@/Components/FaceCapture';
import PageHeader from '@/Components/PageHeader';
import { cx } from '@/Components/ui';
import ProfileTabs from '@/Components/employees/portal/ProfileTabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    ActionErrors, ConsentNotice, Notice, ResultBadge, cardCls, dangerBtn, mutedCls, primaryBtn, sectionTitleCls, useFace,
    type FaceAttempt, type FaceConsent, type FaceEmployee, type FaceEnrollment,
} from '@/modules/face-verification/lib';
import { Head, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { useState, type FormEvent, type JSX } from 'react';

interface Props {
    faceEmployee: FaceEmployee;
    faceConsent: FaceConsent | null;
    faceEnrollment: FaceEnrollment | null;
    faceAvailable: boolean;
    faceNoticeVersion: string;
    faceRetentionDays: number;
    faceAttempts: FaceAttempt[];
}

type Answer = { tone: 'success' | 'danger'; text: string } | null;

/** Posts the frames; returns the server's reason when it refused. */
async function sendCapture(url: string, challenge: FaceChallengeData, frames: string[]): Promise<{ ok: boolean; reason: string | null }> {
    try {
        const response = await axios.post<{ ok: boolean; reason: string | null }>(url, { challenge: challenge.token, frames });
        return response.data;
    } catch (error) {
        const data = axios.isAxiosError(error) ? (error.response?.data as { reason?: string } | undefined) : undefined;
        return { ok: false, reason: data?.reason ?? 'other' };
    }
}

async function challengeFrom(url: string): Promise<FaceChallengeData> {
    return (await axios.post<FaceChallengeData>(url)).data;
}

/** My Portal > My face verification (ADR 0063 §4): consent, enrolment, a test and withdrawal, for the signed-in employee only. */
export default function MyFace({ faceConsent: consent, faceEnrollment: enrollment, faceAvailable: available, faceRetentionDays, faceAttempts }: Props): JSX.Element {
    const { ft, date, dateTime, reason } = useFace();
    const consentForm = useForm({ agree: false });
    const [withdrawing, setWithdrawing] = useState(false);
    const [enrollAnswer, setEnrollAnswer] = useState<Answer>(null);
    const [testAnswer, setTestAnswer] = useState<Answer>(null);

    const giveConsent = (event: FormEvent) => {
        event.preventDefault();
        consentForm.post(route('employee.face.consent'), { preserveScroll: true });
    };

    const enroll = async (challenge: FaceChallengeData, frames: string[]) => {
        const result = await sendCapture(route('employee.face.enroll'), challenge, frames);
        setEnrollAnswer(result.ok ? { tone: 'success', text: ft('my.enrolled') } : { tone: 'danger', text: reason(result.reason) });
        if (result.ok) router.reload({ only: ['faceEnrollment', 'faceAttempts'] });
    };

    const test = async (challenge: FaceChallengeData, frames: string[]) => {
        const result = await sendCapture(route('employee.face.test'), challenge, frames);
        setTestAnswer(result.ok ? { tone: 'success', text: ft('my.testPassed') } : { tone: 'danger', text: reason(result.reason) });
        router.reload({ only: ['faceEnrollment', 'faceAttempts'] });
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={ft('my.title')} description={ft('my.description')} />}>
            <Head title={ft('my.title')} />
            <div className="space-y-4 pb-4">
                <ProfileTabs />
                <ActionErrors />
                {!available && <Notice tone="warning">{ft('common.offNotice')}</Notice>}

                <div className="grid items-start gap-4 xl:grid-cols-2">
                    <section className={cx(cardCls, 'space-y-4')} aria-labelledby="face-consent-title">
                        <h2 id="face-consent-title" className={sectionTitleCls}>{ft('my.consentTitle')}</h2>
                        <ConsentNotice retentionDays={faceRetentionDays} />
                        {consent ? (
                            <div className="space-y-3">
                                <Notice tone="success">{ft('my.consentGiven', { date: date(consent.given_at) })}</Notice>
                                <button type="button" className={dangerBtn} onClick={() => setWithdrawing(true)}>{ft('my.withdraw')}</button>
                            </div>
                        ) : (
                            <form onSubmit={giveConsent} className="space-y-3" noValidate>
                                <label className="flex items-start gap-2 text-sm">
                                    <input type="checkbox" className="mt-1" checked={consentForm.data.agree} onChange={(e) => consentForm.setData('agree', e.target.checked)} />
                                    <span>{ft('my.agree')}</span>
                                </label>
                                {consentForm.errors.agree && <p className="text-xs text-red-700 dark:text-red-400">{consentForm.errors.agree}</p>}
                                <button type="submit" className={primaryBtn} disabled={!consentForm.data.agree || consentForm.processing || !available}>{ft('my.giveConsent')}</button>
                            </form>
                        )}
                    </section>

                    {consent && available && (
                        <section className={cx(cardCls, 'space-y-3')} aria-labelledby="face-enrol-title">
                            <h2 id="face-enrol-title" className={sectionTitleCls}>{enrollment ? ft('my.reenrollTitle') : ft('my.enrollTitle')}</h2>
                            {enrollment && (
                                <div className={mutedCls}>
                                    <p>{ft('my.enrolledOn', { date: date(enrollment.enrolled_at) })}</p>
                                    <p>{enrollment.last_verified_at ? ft('my.lastVerified', { date: dateTime(enrollment.last_verified_at) }) : ft('my.neverVerified')}</p>
                                    {!enrollment.current_model && <Notice tone="warning">{ft('reason.model_changed')}</Notice>}
                                </div>
                            )}
                            <p className={mutedCls}>{ft('my.enrollHelp')}</p>
                            {enrollAnswer && <Notice tone={enrollAnswer.tone} role={enrollAnswer.tone === 'danger' ? 'alert' : 'status'}>{enrollAnswer.text}</Notice>}
                            <FaceCapture getChallenge={() => challengeFrom(route('employee.face.challenge'))} submit={enroll} onBegin={() => setEnrollAnswer(null)}
                                startLabel={enrollment ? ft('my.reenrollTitle') : ft('my.enrollTitle')} />
                        </section>
                    )}
                </div>

                {enrollment && available && (
                    <section className={cx(cardCls, 'space-y-3')} aria-labelledby="face-test-title">
                        <h2 id="face-test-title" className={sectionTitleCls}>{ft('my.testTitle')}</h2>
                        <p className={mutedCls}>{ft('my.testHelp')}</p>
                        {testAnswer && <Notice tone={testAnswer.tone} role={testAnswer.tone === 'danger' ? 'alert' : 'status'}>{testAnswer.text}</Notice>}
                        <FaceCapture getChallenge={() => challengeFrom(route('employee.face.challenge'))} submit={test} onBegin={() => setTestAnswer(null)} startLabel={ft('my.testTitle')} />
                    </section>
                )}

                <section className={cx(cardCls, 'space-y-2')} aria-labelledby="face-recent-title">
                    <h2 id="face-recent-title" className={sectionTitleCls}>{ft('my.recentTitle')}</h2>
                    {faceAttempts.length === 0 ? <p className={mutedCls}>{ft('my.noRecent')}</p> : (
                        <ul className="divide-y divide-(--app-border) text-sm">
                            {faceAttempts.map((attempt) => (
                                <li key={attempt.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <span>{dateTime(attempt.attempted_at)} · {ft(`purpose.${attempt.purpose}`)}</span>
                                    <span className="flex items-center gap-2">
                                        {attempt.reason && <span className={mutedCls}>{reason(attempt.reason)}</span>}
                                        <ResultBadge result={attempt.result} />
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <ConfirmationDialog open={withdrawing} onClose={() => setWithdrawing(false)} variant="danger"
                title={ft('my.withdrawTitle')} description={ft('my.withdrawDescription')}
                confirmLabel={ft('my.withdraw')} cancelLabel={ft('common.cancel')}
                onConfirm={() => { setWithdrawing(false); router.post(route('employee.face.withdraw'), {}, { preserveScroll: true }); }} />
        </AuthenticatedLayout>
    );
}
