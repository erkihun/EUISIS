import { buttonClassName, cx, inputClassName } from '@/Components/ui';
import { useDisplayFormat } from '@/hooks/useDisplayFormat';
import { useLocale } from '@/hooks/useLocale';
import { useCalendarSystem } from '@/lib/calendar/calendarSystem';
import { formatDateClock, formatDateDisplay } from '@/lib/calendar/dateFormat';
import { usePage } from '@inertiajs/react';
import type { JSX, ReactNode } from 'react';

/* Face verification (ADR 0063): the types, words and building blocks the module's pages share. */

export interface Bilingual {
    id?: string;
    name_en?: string | null;
    name_am?: string | null;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface FaceEmployee {
    id: string;
    employee_number: string | null;
    name_am: string | null;
    name_en: string | null;
}

export interface FaceConsent {
    id: string;
    channel: 'self' | 'recorded';
    document_reference: string | null;
    notice_version: string;
    given_at: string | null;
}

export interface FaceEnrollment {
    id: string;
    channel: 'self' | 'officer';
    enrolled_at: string | null;
    last_verified_at: string | null;
    current_model: boolean;
}

export interface FaceAttempt {
    id: string;
    employee: FaceEmployee | null;
    organization: Bilingual | null;
    purpose: 'attendance' | 'self_test' | 'enrollment';
    context_type: string | null;
    result: 'verified' | 'rejected' | 'error';
    reason: string | null;
    score: number | null;
    attempted_at: string | null;
}

export const inputCls = cx(inputClassName, 'w-full');
export const primaryBtn = buttonClassName({ variant: 'primary' });
export const secondaryBtn = buttonClassName({ variant: 'outline' });
export const dangerBtn = buttonClassName({ variant: 'destructive' });
export const labelCls = 'mb-1 block text-xs font-medium text-(--app-muted-foreground)';
export const errorCls = 'mt-1 text-xs text-red-700 dark:text-red-400';
export const mutedCls = 'text-sm text-(--app-muted-foreground)';
export const cardCls = 'rounded-panel border border-(--app-border) bg-(--app-surface) p-5';
export const sectionTitleCls = 'text-base font-semibold text-(--app-foreground)';

const REASONS = [
    'disabled', 'not_configured', 'not_enrolled', 'model_changed', 'locked', 'challenge_invalid', 'frames_invalid', 'no_face', 'several_faces',
    'poor_image', 'liveness_failed', 'not_same_person', 'no_match', 'engine_unavailable', 'no_consent', 'duplicate_face',
];

function fill(template: string, params: Record<string, string | number>): string {
    return template.replace(/\{(\w+)\}/g, (match, key: string) => (key in params ? String(params[key]) : match));
}

/** The module's translator and formatters. `ft('my.title')` reads faceVerification.my.title. */
export function useFace() {
    const { t, locale } = useLocale();
    const { organizationName } = useDisplayFormat();
    const calendar = useCalendarSystem();
    const am = locale === 'am';
    const ft = (key: string, params?: Record<string, string | number>): string => {
        const text = t(`faceVerification.${key}`);

        return params ? fill(text, params) : text;
    };
    const name = (value: Bilingual | null | undefined): string => (value ? organizationName(value.name_en, value.name_am) || '—' : '—');
    const person = (employee: FaceEmployee | null | undefined): string => {
        if (!employee) return '—';

        return (am ? employee.name_am || employee.name_en : employee.name_en || employee.name_am) ?? '—';
    };
    const date = (iso: string | null | undefined): string => formatDateDisplay(iso, calendar, locale) || '—';
    const dateTime = (iso: string | null | undefined): string => formatDateClock(iso ?? null, calendar, locale) || '—';
    const reason = (code: string | null | undefined): string => (code && REASONS.includes(code) ? ft(`reason.${code}`) : ft('reason.other'));

    return { ft, name, person, date, dateTime, reason, am, locale };
}

const tones = {
    danger: 'border-red-300 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950/40 dark:text-red-100',
    warning: 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100',
    info: 'border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100',
    success: 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-100',
};

export function Notice({ tone = 'info', children, role = 'status' }: { tone?: keyof typeof tones; children: ReactNode; role?: 'status' | 'alert' }): JSX.Element {
    return <div role={role} className={cx('rounded-control border px-3 py-2 text-sm', tones[tone])}>{children}</div>;
}

/** What the server refused, shown at the top so a refusal is never silent. */
export function ActionErrors({ except = [] }: { except?: string[] }): JSX.Element | null {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const messages = [...new Set(Object.entries(errors).filter(([key]) => !except.includes(key)).map(([, message]) => message))];
    if (messages.length === 0) return null;

    return (
        <Notice tone="danger" role="alert">
            {messages.length === 1 ? messages[0] : <ul className="list-disc space-y-1 ps-5">{messages.map((message) => <li key={message}>{message}</li>)}</ul>}
        </Notice>
    );
}

export function Field({ label, htmlFor, help, error, children, className }: { label: string; htmlFor: string; help?: string; error?: string; children: ReactNode; className?: string }): JSX.Element {
    return (
        <div className={className}>
            <label htmlFor={htmlFor} className={labelCls}>{label}</label>
            {children}
            {help && <p className={cx(mutedCls, 'mt-1 text-xs')}>{help}</p>}
            {error && <p className={errorCls}>{error}</p>}
        </div>
    );
}

export function ResultBadge({ result }: { result: FaceAttempt['result'] }): JSX.Element {
    const { ft } = useFace();
    const tone = result === 'verified' ? tones.success : result === 'rejected' ? tones.danger : tones.warning;

    return <span className={cx('inline-flex rounded-full border px-2 py-0.5 text-xs font-medium', tone)}>{ft(`result.${result}`)}</span>;
}

/** The consent notice (ADR 0063 §4), shown to the employee before consent and to the officer explaining it. */
export function ConsentNotice({ retentionDays }: { retentionDays: number }): JSX.Element {
    const { ft } = useFace();

    return (
        <div className="space-y-2 text-sm text-(--app-foreground)">
            <h3 className="font-semibold">{ft('notice.title')}</h3>
            <ul className="list-disc space-y-1 ps-5">
                <li>{ft('notice.purpose')}</li>
                <li>{ft('notice.kept')}</li>
                <li>{ft('notice.log', { days: retentionDays })}</li>
                <li>{ft('notice.voluntary')}</li>
                <li>{ft('notice.withdraw')}</li>
            </ul>
            <p className={mutedCls}>{ft('notice.law')}</p>
        </div>
    );
}
