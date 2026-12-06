import { badgeClassName, buttonClassName, cx, inputClassName, textareaClassName } from '@/Components/ui';
import type { Tone } from '@/Components/ui';
import { useDisplayFormat } from '@/hooks/useDisplayFormat';
import { useLocale } from '@/hooks/useLocale';
import { useCalendarSystem } from '@/lib/calendar/calendarSystem';
import { formatDateClock } from '@/lib/calendar/dateFormat';
import { usePage } from '@inertiajs/react';
import type { JSX, ReactNode } from 'react';

/* Personnel files (ADR 0059): the types, words and building blocks the module's pages share. */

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

export type FileStatus = 'active' | 'closed';
export type MovementKind = 'transfer' | 'archive';
export type MovementStatus = 'in_transit' | 'received' | 'cancelled';

export interface FileRow {
    id: string;
    file_number: string;
    holder_name: string;
    holder_name_en: string | null;
    employee_number: string | null;
    employee_id: string | null;
    status: FileStatus;
    closure_reason: string | null;
    custodian: Bilingual | null;
    serving_at: Bilingual | null;
    documents_count: number;
    in_transit: { kind: MovementKind; to: Bilingual | null } | null;
    to_send: boolean;
    to_close: boolean;
}

export interface DocumentType extends Bilingual {
    id: string;
    code: string;
    sort_order?: number;
    is_active?: boolean;
    is_required?: boolean;
    is_confidential?: boolean;
    requires_reference?: boolean;
    requires_date?: boolean;
}

export interface FileDocument {
    id: string;
    type: DocumentType | null;
    title: string | null;
    reference_number: string | null;
    document_date: string | null;
    page_count: number | null;
    original_name: string;
    mime_type: string;
    size_bytes: number;
    note: string | null;
    uploaded_by: string | null;
    uploaded_at: string | null;
    state: 'current' | 'replaced' | 'removed';
    removed_by: string | null;
    removal_reason: string | null;
    confidential?: boolean;
    can_open?: boolean;
}

export interface Movement {
    id: string;
    kind: MovementKind;
    status: MovementStatus;
    from: Bilingual | null;
    to: Bilingual | null;
    dispatch_reference: string | null;
    note: string | null;
    sent_at: string | null;
    sent_by: string | null;
    received_at: string | null;
    received_by: string | null;
    receive_note: string | null;
    cancelled_at: string | null;
    /** On its way longer than the settings allow. */
    overdue?: boolean;
}

export const inputCls = cx(inputClassName, 'w-full');
export const textareaCls = cx(textareaClassName, 'w-full');
export const primaryBtn = buttonClassName({ variant: 'primary' });
export const secondaryBtn = buttonClassName({ variant: 'outline' });
export const labelCls = 'mb-1 block text-xs font-medium text-(--app-muted-foreground)';
export const errorCls = 'mt-1 text-xs text-red-700 dark:text-red-400';
export const mutedCls = 'text-sm text-(--app-muted-foreground)';
export const cardCls = 'rounded-panel border border-(--app-border) bg-(--app-surface) p-5';
export const sectionTitleCls = 'text-base font-semibold text-(--app-foreground)';

function fill(template: string, params: Record<string, string | number>): string {
    return template.replace(/\{(\w+)\}/g, (match, key: string) => (key in params ? String(params[key]) : match));
}

/** The module's translator and formatters. `pt('index.title')` reads personnelFiles.index.title. */
export function usePersonnelFiles() {
    const { t, locale } = useLocale();
    const { organizationName } = useDisplayFormat();
    const calendar = useCalendarSystem();
    const am = locale === 'am';
    const pt = (key: string, params?: Record<string, string | number>): string => {
        const text = t(`personnelFiles.${key}`);

        return params ? fill(text, params) : text;
    };
    const name = (value: Bilingual | null | undefined): string => {
        if (!value) return '—';

        return organizationName(value.name_en, value.name_am) || '—';
    };
    const holder = (row: { holder_name: string; holder_name_en: string | null }): string => (am ? row.holder_name || row.holder_name_en : row.holder_name_en || row.holder_name) ?? '—';
    const size = (bytes: number): string => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
    // The interface's calendar (Ethiopian in Amharic by default) and the 12-hour clock, like every other page.
    const dateTime = (iso: string | null): string => formatDateClock(iso, calendar, locale) || '—';

    return { pt, name, holder, size, dateTime, am, locale };
}

const tones = {
    danger: 'border-red-300 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950/40 dark:text-red-100',
    warning: 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100',
    info: 'border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100',
};

export function Notice({ tone = 'info', children, role = 'status' }: { tone?: keyof typeof tones; children: ReactNode; role?: 'status' | 'alert' }): JSX.Element {
    return <div role={role} className={cx('rounded-control border px-3 py-2 text-sm', tones[tone])}>{children}</div>;
}

/** What the server refused, shown at the top so a refusal is never silent. Fields named in `except` show their own error. */
export function ActionErrors({ except = [] }: { except?: string[] }): JSX.Element | null {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const messages = [...new Set(Object.entries(errors).filter(([key]) => !except.includes(key) && !except.some((field) => key.startsWith(`${field}.`))).map(([, message]) => message))];
    if (messages.length === 0) return null;

    return (
        <Notice tone="danger" role="alert">
            {messages.length === 1 ? messages[0] : <ul className="list-disc space-y-1 ps-5">{messages.map((message) => <li key={message}>{message}</li>)}</ul>}
        </Notice>
    );
}

export function FieldError({ message }: { message?: string }): JSX.Element | null {
    return message ? <p className={errorCls}>{message}</p> : null;
}

/** A labelled form field. */
export function Field({ label, htmlFor, help, error, children, className }: { label: string; htmlFor: string; help?: string; error?: string; children: ReactNode; className?: string }): JSX.Element {
    return (
        <div className={className}>
            <label htmlFor={htmlFor} className={labelCls}>{label}</label>
            {children}
            {help && <p className={cx(mutedCls, 'mt-1 text-xs')}>{help}</p>}
            <FieldError message={error} />
        </div>
    );
}

export function FileStatusBadge({ status, reason }: { status: FileStatus; reason?: string | null }): JSX.Element {
    const { pt } = usePersonnelFiles();

    return (
        <span className={badgeClassName(status === 'active' ? 'success' : 'neutral')} title={reason ? pt(`reasons.${reason}`) : undefined}>
            {pt(`status.${status}`)}
        </span>
    );
}

const MOVEMENT_TONE: Record<MovementStatus, Tone> = { in_transit: 'warning', received: 'success', cancelled: 'neutral' };

export function MovementBadge({ status, overdue = false }: { status: MovementStatus; overdue?: boolean }): JSX.Element {
    const { pt } = usePersonnelFiles();
    const badge = <span className={badgeClassName(MOVEMENT_TONE[status])}>{pt(`movementStatus.${status}`)}</span>;

    return overdue
        ? <span className="inline-flex flex-wrap gap-1">{badge}<span className={badgeClassName('danger')}>{pt('show.late')}</span></span>
        : badge;
}

/** The small header every form page shows: which file it is about. */
export function FileHeader({ file }: { file: FileRow }): JSX.Element {
    const { pt, name, holder } = usePersonnelFiles();

    return (
        <div className={cx(cardCls, 'flex flex-wrap items-center justify-between gap-3')}>
            <div className="min-w-0">
                <div className="font-mono text-xs text-(--app-muted-foreground)">{file.file_number}</div>
                <div className="font-semibold text-(--app-foreground)">{holder(file)}</div>
                <div className={cx(mutedCls, 'text-xs')}>{file.employee_number ?? '—'} · {pt('show.keptBy')}: {name(file.custodian)}</div>
            </div>
            <FileStatusBadge status={file.status} reason={file.closure_reason} />
        </div>
    );
}
