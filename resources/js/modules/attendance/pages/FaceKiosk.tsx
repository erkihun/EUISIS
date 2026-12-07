import ConfirmationDialog from '@/Components/ConfirmationDialog';
import FaceCapture, { type FaceChallengeData } from '@/Components/FaceCapture';
import { cx } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import { Field, Notice, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, useAttendance } from '@/modules/attendance/lib';
import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState, type FormEvent, type JSX } from 'react';

interface Props {
    attendanceFaceKiosk: { device_url: string; challenge_url: string; check_in_url: string; timezone: string };
}

interface DeviceInfo {
    name: string;
    location: string | null;
    organization: { name_am: string | null; name_en: string | null };
    methods: string[];
}

interface KioskEmployee {
    employee_number: string | null;
    name_am: string | null;
    name_en: string | null;
}

type Result =
    | { kind: 'accepted'; at: string; employee: KioskEmployee | null }
    | { kind: 'rejected'; reason: string };

/** Kept in this tablet's browser only: the tablet is the registered device. */
const KEY_STORE = 'attendance.face-kiosk.key';
const RESET_MS = 8000;
const EMPLOYEE_REASONS = ['employee_not_found', 'employee_not_active'];

function wallClock(at: Date, timeZone: string): { hhmm: string; ymd: string } {
    const hhmm = new Intl.DateTimeFormat('en-GB', { timeZone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(at);
    const ymd = new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(at);

    return { hhmm, ymd };
}

/**
 * The face kiosk (ADR 0063 §8). The employee types their number, then looks at
 * the tablet and turns their head as asked; the server compares the face with
 * the employee's enrolled face and records the check-in at the server's time.
 * Nothing is kept on the tablet: a check-in needs the server to answer, because
 * the face can only be compared there.
 */
export default function FaceKiosk({ attendanceFaceKiosk: kiosk }: Props): JSX.Element {
    const { at, name, am, date, time } = useAttendance();
    const { t } = useLocale();
    const [key, setKey] = useState<string | null>(() => window.localStorage.getItem(KEY_STORE));
    const [device, setDevice] = useState<DeviceInfo | null>(null);
    const [setupError, setSetupError] = useState<string | null>(null);
    const [checking, setChecking] = useState(false);
    const [draftKey, setDraftKey] = useState('');
    const [number, setNumber] = useState('');
    const [result, setResult] = useState<Result | null>(null);
    const [now, setNow] = useState(() => new Date());
    const [leaving, setLeaving] = useState(false);
    const numberInput = useRef<HTMLInputElement>(null);

    const forget = useCallback((message: string | null) => {
        window.localStorage.removeItem(KEY_STORE);
        setKey(null);
        setDevice(null);
        setSetupError(message);
    }, []);

    const connect = useCallback(async (candidate: string): Promise<boolean> => {
        setChecking(true);
        try {
            const response = await fetch(kiosk.device_url, { headers: { Accept: 'application/json', Authorization: `Bearer ${candidate}` } });
            if (response.status === 401) {
                forget(at('kiosk.keyRefused'));
                return false;
            }
            if (!response.ok) {
                setSetupError(at('kiosk.offline'));
                return false;
            }
            const info = (await response.json()) as DeviceInfo;
            if (!info.methods.includes('face_check')) {
                forget(at('faceKiosk.notFace'));
                return false;
            }
            window.localStorage.setItem(KEY_STORE, candidate);
            setKey(candidate);
            setDevice(info);
            setSetupError(null);
            return true;
        } catch {
            setSetupError(at('kiosk.offline'));
            return false;
        } finally {
            setChecking(false);
        }
    }, [at, forget, kiosk.device_url]);

    useEffect(() => {
        if (key && !device) void connect(key);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key]);

    useEffect(() => {
        const tick = window.setInterval(() => setNow(new Date()), 1000);
        return () => window.clearInterval(tick);
    }, []);

    // The answer stays on screen for a few seconds, then the kiosk is ready for the next person.
    useEffect(() => {
        if (!result) return;
        const timer = window.setTimeout(() => {
            setResult(null);
            setNumber('');
            numberInput.current?.focus();
        }, RESET_MS);
        return () => window.clearTimeout(timer);
    }, [result]);

    const post = async (url: string, body: unknown): Promise<Response> => fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${key ?? ''}` },
        body: JSON.stringify(body),
    });

    const getChallenge = async (): Promise<FaceChallengeData> => {
        setResult(null);
        const response = await post(kiosk.challenge_url, {});
        if (response.status === 401) {
            forget(at('kiosk.keyRefused'));
            throw new Error('key');
        }
        if (!response.ok) {
            const body = (await response.json().catch(() => ({}))) as { reason?: string };
            setResult({ kind: 'rejected', reason: body.reason ?? 'face_unavailable' });
            throw new Error('challenge');
        }
        return (await response.json()) as FaceChallengeData;
    };

    const submit = async (challenge: FaceChallengeData, frames: string[]): Promise<void> => {
        try {
            const response = await post(kiosk.check_in_url, { employee_number: number.trim(), challenge: challenge.token, frames });
            if (response.status === 401) {
                forget(at('kiosk.keyRefused'));
                return;
            }
            const body = (await response.json().catch(() => ({}))) as { result?: string; reason?: string; employee?: KioskEmployee };
            if (response.ok && (body.result === 'accepted' || body.result === 'duplicate')) {
                setResult({ kind: 'accepted', at: new Date().toISOString(), employee: body.employee ?? null });
                return;
            }
            setResult({ kind: 'rejected', reason: body.reason ?? 'other' });
        } catch {
            setResult({ kind: 'rejected', reason: 'offline' });
        }
    };

    const submitKey = (event: FormEvent) => {
        event.preventDefault();
        const candidate = draftKey.trim();
        if (candidate === '') return;
        void connect(candidate).then((ok) => ok && setDraftKey(''));
    };

    const reasonText = (reason: string): string => {
        if (reason === 'offline') return at('kiosk.offline');
        if (reason === 'face_unavailable') return at('faceKiosk.unavailable');
        if (EMPLOYEE_REASONS.includes(reason)) return at(`kiosk.reason.${reason}`);
        if (reason.startsWith('face_')) {
            const text = t(`faceVerification.reason.${reason.slice(5)}`);
            if (!text.startsWith('faceVerification.')) return text;
        }
        return at('kiosk.reason.other');
    };

    const clock = wallClock(now, kiosk.timezone);
    const resultTime = result?.kind === 'accepted' ? wallClock(new Date(result.at), kiosk.timezone).hhmm : null;
    const personName = (employee: KioskEmployee | null): string => (employee ? (am ? employee.name_am || employee.name_en : employee.name_en || employee.name_am) ?? '—' : '—');

    return (
        <div className="min-h-dvh bg-(--app-background) text-(--app-foreground)">
            <Head title={at('faceKiosk.title')} />
            <div className="mx-auto flex min-h-dvh w-full flex-col gap-4 p-4 sm:p-6">
                <header className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">{device ? name(device.organization) : at('faceKiosk.title')}</h1>
                        <p className={mutedCls}>{device ? [device.name, device.location].filter(Boolean).join(' · ') : at('faceKiosk.subtitle')}</p>
                    </div>
                    <div className="text-end">
                        <p className="text-4xl font-semibold tabular-nums">{time(clock.hhmm)}</p>
                        <p className={mutedCls}>{date(clock.ymd)}</p>
                    </div>
                </header>

                {!key || !device ? (
                    <form onSubmit={submitKey} className={cx(cardCls, 'mx-auto w-full max-w-xl space-y-4')} noValidate>
                        <h2 className="text-base font-semibold">{at('kiosk.setupTitle')}</h2>
                        <p className={mutedCls}>{at('faceKiosk.setupHelp')}</p>
                        {setupError && <Notice tone="danger" role="alert">{setupError}</Notice>}
                        {key && !device && !setupError && <Notice>{at('kiosk.connecting')}</Notice>}
                        <Field label={at('kiosk.key')} htmlFor="face-kiosk-key">
                            <input id="face-kiosk-key" type="password" autoComplete="off" spellCheck={false} className={inputCls} value={draftKey} onChange={(e) => setDraftKey(e.target.value)} />
                        </Field>
                        <div className="flex justify-end">
                            <button type="submit" className={primaryBtn} disabled={checking || draftKey.trim() === ''}>{at('kiosk.connect')}</button>
                        </div>
                    </form>
                ) : (
                    <div className="grid flex-1 items-start gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                        <section className={cx(cardCls, 'space-y-4')} aria-label={at('faceKiosk.title')}>
                            <Field label={at('faceKiosk.number')} htmlFor="face-kiosk-number">
                                <input id="face-kiosk-number" ref={numberInput} autoComplete="off" spellCheck={false} inputMode="text" maxLength={64}
                                    className={cx(inputCls, 'text-lg')} value={number} onChange={(e) => { setNumber(e.target.value); setResult(null); }} />
                            </Field>
                            <p className={mutedCls}>{at('faceKiosk.numberHelp')}</p>
                            <FaceCapture getChallenge={getChallenge} submit={submit} keepCameraOn disabled={number.trim() === ''}
                                onBegin={() => setResult(null)} startLabel={at('faceKiosk.start')} />
                        </section>

                        <section className="space-y-4" aria-live="polite">
                            {result?.kind === 'accepted' && (
                                <div className="rounded-panel border border-emerald-300 bg-emerald-50 p-6 text-emerald-900 dark:border-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-100">
                                    <p className="text-sm font-medium">{at('kiosk.accepted')}</p>
                                    <p className="mt-2 text-2xl font-semibold">{personName(result.employee)}</p>
                                    {result.employee?.employee_number && <p className="text-sm">{result.employee.employee_number}</p>}
                                    {resultTime && <p className="mt-2 text-3xl font-semibold tabular-nums">{time(resultTime)}</p>}
                                </div>
                            )}
                            {result?.kind === 'rejected' && (
                                <div role="alert" className="rounded-panel border border-red-300 bg-red-50 p-6 text-red-900 dark:border-red-800 dark:bg-red-950/40 dark:text-red-100">
                                    <p className="text-lg font-semibold">{at('kiosk.rejected')}</p>
                                    <p className="mt-1">{reasonText(result.reason)}</p>
                                </div>
                            )}
                            {!result && <div className={cx(cardCls, mutedCls)}>{at('faceKiosk.ready')}</div>}
                            <Notice>{at('faceKiosk.privacy')}</Notice>
                            <div className="flex justify-end">
                                <button type="button" className={secondaryBtn} onClick={() => setLeaving(true)}>{at('kiosk.forget')}</button>
                            </div>
                        </section>
                    </div>
                )}
            </div>

            <ConfirmationDialog open={leaving} onClose={() => setLeaving(false)} variant="danger"
                title={at('kiosk.forgetTitle')} description={at('kiosk.forgetDescription')}
                confirmLabel={at('kiosk.forget')} cancelLabel={at('common.cancel')}
                onConfirm={() => { setLeaving(false); forget(null); }} />
        </div>
    );
}
