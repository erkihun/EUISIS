import { buttonClassName, cx } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import { useCallback, useEffect, useRef, useState, type JSX } from 'react';

/*
 * The head-turn capture of face verification (ADR 0063 §5), shared by My
 * Portal, the HR officer's enrolment page and the attendance face kiosk.
 *
 * It asks the server for a challenge, shows each step (look straight, turn
 * left, turn right, look straight) with a short countdown, takes one frame
 * per step from the camera and hands the frames to `submit`. The preview is
 * mirrored like a mirror; the frames are not. Nothing is stored in the
 * browser: the frames exist only in memory until they are sent.
 */

export interface FaceChallengeData {
    token: string;
    steps: string[];
}

export interface FaceCaptureProps {
    /** Fetches a new challenge; throw to show "could not start". */
    getChallenge: () => Promise<FaceChallengeData>;
    /** Sends the frames (base64 JPEG without the data: prefix); resolves when the caller has shown the answer. */
    submit: (challenge: FaceChallengeData, frames: string[]) => Promise<void>;
    disabled?: boolean;
    /** The kiosk keeps the camera open between people. */
    keepCameraOn?: boolean;
    /** Text of the start button once the camera is open. */
    startLabel?: string;
    /** Called when a capture begins, so the caller can clear its last answer. */
    onBegin?: () => void;
    className?: string;
}

const FIRST_STEP_MS = 2200;
const STEP_MS = 1800;
const FRAME_WIDTH = 640;

type Phase = 'idle' | 'opening' | 'ready' | 'capturing' | 'sending';

function wait(ms: number): Promise<void> {
    return new Promise((resolve) => window.setTimeout(resolve, ms));
}

export default function FaceCapture({ getChallenge, submit, disabled = false, keepCameraOn = false, startLabel, onBegin, className }: FaceCaptureProps): JSX.Element {
    const { t } = useLocale();
    const ct = (key: string, params?: Record<string, string | number>) => {
        let text = t(`faceVerification.capture.${key}`);
        if (params) for (const [name, value] of Object.entries(params)) text = text.replace(`{${name}}`, String(value));
        return text;
    };
    const video = useRef<HTMLVideoElement>(null);
    const stream = useRef<MediaStream | null>(null);
    const cancelled = useRef(false);
    const [phase, setPhase] = useState<Phase>('idle');
    const [error, setError] = useState<string | null>(null);
    const [step, setStep] = useState<{ name: string; index: number; total: number } | null>(null);
    const [count, setCount] = useState<number | null>(null);

    const stopCamera = useCallback(() => {
        stream.current?.getTracks().forEach((track) => track.stop());
        stream.current = null;
        if (video.current) video.current.srcObject = null;
    }, []);

    useEffect(() => () => {
        cancelled.current = true;
        stopCamera();
    }, [stopCamera]);

    const openCamera = useCallback(async (): Promise<boolean> => {
        if (stream.current) return true;
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            setError(ct(window.isSecureContext ? 'noCamera' : 'insecure'));
            return false;
        }
        setPhase('opening');
        try {
            const media = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
            stream.current = media;
            if (video.current) {
                video.current.srcObject = media;
                await video.current.play().catch(() => undefined);
            }
            return true;
        } catch (exception) {
            const name = exception instanceof DOMException ? exception.name : '';
            setError(ct(name === 'NotFoundError' || name === 'OverconstrainedError' ? 'noCamera' : 'cameraDenied'));
            setPhase('idle');
            return false;
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    /** One frame, unmirrored, at most FRAME_WIDTH wide, as base64 JPEG. */
    const grab = (): string | null => {
        const element = video.current;
        if (!element || element.videoWidth === 0) return null;
        const scale = Math.min(1, FRAME_WIDTH / element.videoWidth);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(element.videoWidth * scale);
        canvas.height = Math.round(element.videoHeight * scale);
        canvas.getContext('2d')?.drawImage(element, 0, 0, canvas.width, canvas.height);
        const url = canvas.toDataURL('image/jpeg', 0.88);

        return url.slice(url.indexOf(',') + 1);
    };

    const run = async () => {
        setError(null);
        onBegin?.();
        if (!(await openCamera())) return;
        setPhase('capturing');
        let challenge: FaceChallengeData;
        try {
            challenge = await getChallenge();
        } catch {
            setError(ct('failedToStart'));
            setPhase(stream.current ? 'ready' : 'idle');
            return;
        }

        const frames: string[] = [];
        for (let index = 0; index < challenge.steps.length; index++) {
            if (cancelled.current) return;
            const name = challenge.steps[index];
            setStep({ name, index, total: challenge.steps.length });
            const duration = index === 0 ? FIRST_STEP_MS : STEP_MS;
            const ticks = Math.round(duration / 600);
            for (let tick = ticks; tick > 0; tick--) {
                setCount(tick);
                await wait(duration / ticks);
            }
            setCount(null);
            const frame = grab();
            if (!frame) {
                setError(ct('failedToStart'));
                setStep(null);
                setPhase('ready');
                return;
            }
            frames.push(frame);
        }

        setStep(null);
        setPhase('sending');
        try {
            await submit(challenge, frames);
        } finally {
            if (!keepCameraOn) stopCamera();
            if (!cancelled.current) setPhase(keepCameraOn && stream.current ? 'ready' : 'idle');
        }
    };

    const busy = phase === 'opening' || phase === 'capturing' || phase === 'sending';
    const arrow = step?.name === 'left' ? '←' : step?.name === 'right' ? '→' : null;

    return (
        <div className={cx('space-y-3', className)}>
            <div className="relative mx-auto aspect-[4/3] w-full max-w-xl overflow-hidden rounded-panel bg-black">
                <video ref={video} playsInline muted className="h-full w-full -scale-x-100 object-cover" aria-hidden />
                {/* The oval the face goes in. */}
                <div className="pointer-events-none absolute inset-0 flex items-center justify-center" aria-hidden>
                    <div className={cx('h-[78%] aspect-[3/4] rounded-[50%] border-4', phase === 'capturing' ? 'border-emerald-400' : 'border-white/60')} />
                </div>
                {step && (
                    <div className="absolute inset-x-0 bottom-0 bg-black/60 p-3 text-center text-white" aria-live="assertive">
                        <p className="text-xs opacity-80">{ct('stepOf', { current: step.index + 1, total: step.total })}</p>
                        <p className="text-lg font-semibold">
                            {arrow && <span className="me-2 text-2xl" aria-hidden>{arrow}</span>}
                            {ct(`steps.${step.name}`)}
                            {count !== null && <span className="ms-2 tabular-nums opacity-80">{count}</span>}
                        </p>
                    </div>
                )}
                {phase === 'sending' && (
                    <div className="absolute inset-0 flex items-center justify-center bg-black/50 text-lg font-semibold text-white" aria-live="polite">{ct('sending')}</div>
                )}
                {(phase === 'idle' || phase === 'opening') && (
                    <div className="absolute inset-0 flex items-center justify-center p-6 text-center text-sm text-white/80">{phase === 'opening' ? ct('starting') : ct('hint')}</div>
                )}
            </div>
            {error && <p role="alert" className="text-center text-sm text-red-700 dark:text-red-400">{error}</p>}
            <div className="flex flex-col items-center gap-2">
                <button type="button" className={buttonClassName({ variant: 'primary' })} disabled={disabled || busy} onClick={() => void run()}>
                    {phase === 'idle' ? (startLabel ?? ct('start')) : error ? ct('retry') : (startLabel ?? ct('start'))}
                </button>
                <p className="text-center text-xs text-(--app-muted-foreground)">{ct('privacy')}</p>
            </div>
        </div>
    );
}
