import ConfirmationDialog from '@/Components/ConfirmationDialog';
import { newScanNonce, useQrCamera, useRestartCountdown } from '@/Components/Cafeteria/scanTerminal';
import { cx } from '@/Components/ui';
import { Field, Notice, cardCls, inputCls, mutedCls, primaryBtn, secondaryBtn, useAttendance } from '@/modules/attendance/lib';
import { Head } from '@inertiajs/react';
import type { Html5QrcodeCameraScanConfig } from 'html5-qrcode';
import { useCallback, useEffect, useRef, useState, type FormEvent, type JSX } from 'react';

interface Props {
    attendanceKiosk: { device_url: string; punches_url: string; timezone: string };
}

interface DeviceInfo {
    name: string;
    location: string | null;
    organization: { name_am: string | null; name_en: string | null };
    methods: string[];
}

interface QueuedPunch {
    event_id: string;
    method: 'qr';
    qr: string;
    punched_at: string;
}

interface KioskEmployee {
    employee_number: string | null;
    name_am: string | null;
    name_en: string | null;
}

type Result =
    | { kind: 'accepted'; at: string; employee: KioskEmployee | null }
    | { kind: 'rejected'; reason: string }
    | { kind: 'saved' };

/** Kept in this tablet's browser only: the tablet is the registered device. */
const KEY_STORE = 'attendance.kiosk.key';
const QUEUE_STORE = 'attendance.kiosk.queue';
const RETRY_MS = 30_000;
const REASONS = ['card_not_found', 'card_not_valid', 'employee_not_found', 'employee_not_active', 'method_not_allowed', 'clock_ahead', 'too_old', 'invalid_time'];

const cameraScanConfig: Html5QrcodeCameraScanConfig = {
    fps: 15,
    qrbox: (width: number, height: number) => {
        const edge = Math.floor(Math.min(width, height) * 0.78);
        return { width: edge, height: edge };
    },
    aspectRatio: 1,
    disableFlip: false,
};

function readQueue(): QueuedPunch[] {
    try {
        const parsed: unknown = JSON.parse(window.localStorage.getItem(QUEUE_STORE) ?? '[]');
        return Array.isArray(parsed) ? (parsed as QueuedPunch[]) : [];
    } catch {
        return [];
    }
}

function writeQueue(queue: QueuedPunch[]): void {
    window.localStorage.setItem(QUEUE_STORE, JSON.stringify(queue));
}

/** "HH:MM" and "YYYY-MM-DD" of a moment in the attendance timezone. */
function wallClock(at: Date, timeZone: string): { hhmm: string; ymd: string } {
    const hhmm = new Intl.DateTimeFormat('en-GB', { timeZone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(at);
    const ymd = new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(at);

    return { hhmm, ymd };
}

/**
 * The QR kiosk (ADR 0062). A tablet at the entrance reads the QR code printed
 * on the employee's ID card and posts the check-in to the device API with its
 * own device key. A check-in that cannot be sent waits on the tablet and is
 * sent again; the device's event id makes a second send harmless.
 */
export default function Kiosk({ attendanceKiosk: kiosk }: Props): JSX.Element {
    const { at, name, am, date, time } = useAttendance();
    const [key, setKey] = useState<string | null>(() => window.localStorage.getItem(KEY_STORE));
    const [device, setDevice] = useState<DeviceInfo | null>(null);
    const [setupError, setSetupError] = useState<string | null>(null);
    const [checking, setChecking] = useState(false);
    const [draftKey, setDraftKey] = useState('');
    const [result, setResult] = useState<Result | null>(null);
    const [waiting, setWaiting] = useState<number>(() => readQueue().length);
    const [now, setNow] = useState(() => new Date());
    const [leaving, setLeaving] = useState(false);
    const sending = useRef(false);

    const forget = useCallback((message: string | null) => {
        window.localStorage.removeItem(KEY_STORE);
        setKey(null);
        setDevice(null);
        setSetupError(message);
    }, []);

    /** Reads who this device is; a key that no longer works sends the tablet back to set-up. */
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
            if (!info.methods.includes('qr')) {
                forget(at('kiosk.notQr'));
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

    /** Sends every check-in waiting on the tablet; returns the server's answer for the given event. */
    const flush = useCallback(async (focus?: string): Promise<Result | null> => {
        const queue = readQueue();
        if (!key || queue.length === 0 || sending.current) return null;
        sending.current = true;
        try {
            const batch = queue.slice(0, 500);
            const response = await fetch(kiosk.punches_url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${key}` },
                body: JSON.stringify({ punches: batch }),
            });
            if (response.status === 401) {
                forget(at('kiosk.keyRefused'));
                return null;
            }
            if (!response.ok) return null;
            const body = (await response.json()) as { results: Array<{ event_id: string; result: string; reason?: string; employee?: KioskEmployee }> };
            const sent = new Set(batch.map((punch) => punch.event_id));
            writeQueue(readQueue().filter((punch) => !sent.has(punch.event_id)));
            setWaiting(readQueue().length);
            const mine = body.results.find((row) => row.event_id === focus);
            if (!mine) return null;
            const punch = batch.find((row) => row.event_id === focus);
            return mine.result === 'rejected'
                ? { kind: 'rejected', reason: mine.reason ?? '' }
                : { kind: 'accepted', at: punch?.punched_at ?? new Date().toISOString(), employee: mine.employee ?? null };
        } catch {
            return null;
        } finally {
            sending.current = false;
        }
    }, [at, forget, key, kiosk.punches_url]);

    const camera = useQrCamera(cameraScanConfig, (text) => {
        const punch: QueuedPunch = { event_id: newScanNonce(), method: 'qr', qr: text.trim(), punched_at: new Date().toISOString() };
        writeQueue([...readQueue(), punch]);
        setWaiting(readQueue().length);
        void flush(punch.event_id).then((answer) => setResult(answer ?? { kind: 'saved' }));
    });

    const countdown = useRestartCountdown(result, !camera.active && !camera.starting, () => {
        setResult(null);
        void camera.start();
    });

    // Who this device is, once a stored key is found.
    useEffect(() => {
        if (key && !device) void connect(key);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key]);

    // The clock, and check-ins left on the tablet sent again when the connection returns.
    useEffect(() => {
        const tick = window.setInterval(() => setNow(new Date()), 1000);
        const retry = window.setInterval(() => void flush(), RETRY_MS);
        const online = () => void flush();
        window.addEventListener('online', online);
        return () => {
            window.clearInterval(tick);
            window.clearInterval(retry);
            window.removeEventListener('online', online);
        };
    }, [flush]);

    const submitKey = (event: FormEvent) => {
        event.preventDefault();
        const candidate = draftKey.trim();
        if (candidate === '') return;
        void connect(candidate).then((ok) => ok && setDraftKey(''));
    };

    const clock = wallClock(now, kiosk.timezone);
    const resultTime = result?.kind === 'accepted' ? wallClock(new Date(result.at), kiosk.timezone).hhmm : null;
    const reasonText = (reason: string): string => at(REASONS.includes(reason) ? `kiosk.reason.${reason}` : 'kiosk.reason.other');

    return (
        <div className="min-h-dvh bg-(--app-background) text-(--app-foreground)">
            <Head title={at('kiosk.title')} />
            <div className="mx-auto flex min-h-dvh w-full flex-col gap-4 p-4 sm:p-6">
                <header className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">{device ? name(device.organization) : at('kiosk.title')}</h1>
                        <p className={mutedCls}>{device ? [device.name, device.location].filter(Boolean).join(' · ') : at('kiosk.subtitle')}</p>
                    </div>
                    <div className="text-end">
                        <p className="text-4xl font-semibold tabular-nums">{time(clock.hhmm)}</p>
                        <p className={mutedCls}>{date(clock.ymd)}</p>
                    </div>
                </header>

                {!key || !device ? (
                    <form onSubmit={submitKey} className={cx(cardCls, 'mx-auto w-full max-w-xl space-y-4')} noValidate>
                        <h2 className="text-base font-semibold">{at('kiosk.setupTitle')}</h2>
                        <p className={mutedCls}>{at('kiosk.setupHelp')}</p>
                        {setupError && <Notice tone="danger" role="alert">{setupError}</Notice>}
                        {key && !device && !setupError && <Notice>{at('kiosk.connecting')}</Notice>}
                        <Field label={at('kiosk.key')} htmlFor="kiosk-key">
                            <input id="kiosk-key" type="password" autoComplete="off" spellCheck={false} className={inputCls} value={draftKey} onChange={(e) => setDraftKey(e.target.value)} />
                        </Field>
                        <div className="flex justify-end">
                            <button type="submit" className={primaryBtn} disabled={checking || draftKey.trim() === ''}>{at('kiosk.connect')}</button>
                        </div>
                    </form>
                ) : (
                    <div className="grid flex-1 items-start gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                        <section className={cx(cardCls, 'space-y-3')} aria-label={at('kiosk.cameraLabel')}>
                            <div className="relative mx-auto aspect-square w-full max-w-[min(100%,70dvh)] overflow-hidden rounded-panel bg-black">
                                <div id={camera.regionId} className="h-full w-full [&_video]:block [&_video]:h-full [&_video]:w-full [&_video]:object-cover" />
                                {!camera.active && !result && (
                                    <div className="absolute inset-0 flex flex-col items-center justify-center gap-3 p-6 text-center text-white">
                                        {camera.error && <p role="alert" className="max-w-sm text-sm">{camera.error}</p>}
                                        <button type="button" className={primaryBtn} disabled={camera.starting} onClick={() => void camera.start()}>
                                            {camera.error ? at('kiosk.tryAgain') : at('kiosk.startCamera')}
                                        </button>
                                    </div>
                                )}
                            </div>
                            <p className={cx(mutedCls, 'text-center')}>{at('kiosk.hold')}</p>
                        </section>

                        <section className="space-y-4" aria-live="polite">
                            {result?.kind === 'accepted' && (
                                <div className="rounded-panel border border-emerald-300 bg-emerald-50 p-6 text-emerald-900 dark:border-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-100">
                                    <p className="text-sm font-medium">{at('kiosk.accepted')}</p>
                                    <p className="mt-2 text-2xl font-semibold">{result.employee ? (am ? result.employee.name_am || result.employee.name_en : result.employee.name_en || result.employee.name_am) ?? '—' : '—'}</p>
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
                            {result?.kind === 'saved' && <Notice tone="warning">{at('kiosk.saved')}</Notice>}
                            {countdown !== null && <p className={mutedCls}>{at('kiosk.next', { count: countdown })}</p>}
                            {!result && <div className={cx(cardCls, mutedCls)}>{at('kiosk.ready')}</div>}
                            {waiting > 0 && <Notice tone="warning">{at('kiosk.waiting', { count: waiting })}</Notice>}
                            <div className="flex justify-end">
                                <button type="button" className={secondaryBtn} onClick={() => setLeaving(true)}>{at('kiosk.forget')}</button>
                            </div>
                        </section>
                    </div>
                )}
            </div>

            <ConfirmationDialog open={leaving} onClose={() => setLeaving(false)} variant="danger"
                title={at('kiosk.forgetTitle')} description={waiting > 0 ? at('kiosk.forgetWaiting', { count: waiting }) : at('kiosk.forgetDescription')}
                confirmLabel={at('kiosk.forget')} cancelLabel={at('common.cancel')}
                onConfirm={() => { setLeaving(false); void camera.stop(); forget(null); }} />
        </div>
    );
}
