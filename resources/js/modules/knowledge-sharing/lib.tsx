import { DownloadIcon, X } from '@/Components/Icons';
import Modal from '@/Components/Modal';
import { badgeClassName, buttonClassName, cx, inputClassName, textareaClassName } from '@/Components/ui';
import type { Tone } from '@/Components/ui';
import { useDisplayFormat } from '@/hooks/useDisplayFormat';
import { useLocale } from '@/hooks/useLocale';
import { usePage } from '@inertiajs/react';
import type { JSX, ReactNode } from 'react';

/* Knowledge sharing (ADR 0068): the types, words and building blocks the module's pages share. */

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

export type KnowledgeStatus = 'draft' | 'submitted' | 'returned' | 'rejected' | 'published' | 'superseded';
export type SharedAs = 'individual' | 'institution';

export interface Category extends Bilingual {
    id: string;
    sort_order: number;
    is_active: boolean;
}

export interface Attachment {
    id: string;
    name: string;
    mime_type: string | null;
    size_bytes: number;
}

/** A published item as the library lists it. */
export interface ItemCard {
    id: string;
    reference_number: string;
    title: string | null;
    summary: string | null;
    language: string;
    shared_as: SharedAs;
    author: string | null;
    organization: Bilingual | null;
    category: Category | null;
    published_at: string | null;
    first_published_at: string | null;
    view_count: number;
    helpful_count: number;
    removed_at: string | null;
    removal_reason: string | null;
}

/** One version of an item. */
export interface Revision {
    id: string;
    number: number;
    title: string;
    summary: string | null;
    body: string | null;
    language: string;
    category: Category | null;
    category_id: string | null;
    status: KnowledgeStatus;
    submitted_at: string | null;
    due_at: string | null;
    overdue: boolean;
    reviewed_at: string | null;
    reviewer: string | null;
    review_comment: string | null;
    attachments: Attachment[];
}

export const inputCls = cx(inputClassName, 'w-full');
export const textareaCls = cx(textareaClassName, 'w-full');
export const primaryBtn = buttonClassName({ variant: 'primary' });
export const secondaryBtn = buttonClassName({ variant: 'outline' });
export const dangerBtn = buttonClassName({ variant: 'destructive' });
export const labelCls = 'mb-1 block text-xs font-medium text-(--app-muted-foreground)';
export const errorCls = 'mt-1 text-xs text-red-700 dark:text-red-400';
export const mutedCls = 'text-sm text-(--app-muted-foreground)';
export const cardCls = 'rounded-panel border border-(--app-border) bg-(--app-surface) p-5';
export const sectionTitleCls = 'text-base font-semibold text-(--app-foreground)';

function fill(template: string, params: Record<string, string | number>): string {
    return template.replace(/\{(\w+)\}/g, (match, key: string) => (key in params ? String(params[key]) : match));
}

/** The module's translator and formatters. `kt('library.title')` reads knowledgeSharing.library.title. */
export function useKnowledge() {
    const { t, locale } = useLocale();
    const { organizationName } = useDisplayFormat();
    const kt = (key: string, params?: Record<string, string | number>): string => {
        const text = t(`knowledgeSharing.${key}`);

        return params ? fill(text, params) : text;
    };
    const name = (value: Bilingual | null | undefined): string => {
        if (!value) return '—';

        return organizationName(value.name_en, value.name_am) || '—';
    };
    const size = (bytes: number): string => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
    /** Who the reader is told shared it: the institution for an institution's knowledge, the person otherwise. */
    const sharer = (item: { shared_as: SharedAs; author: string | null; organization: Bilingual | null }): string =>
        (item.shared_as === 'institution' ? name(item.organization) : item.author) || '—';

    return { kt, name, size, sharer, locale };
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

/** A labelled form field. */
export function Field({ label, htmlFor, help, error, required = false, children, className }: { label: string; htmlFor: string; help?: string; error?: string; required?: boolean; children: ReactNode; className?: string }): JSX.Element {
    return (
        <div className={className}>
            <label htmlFor={htmlFor} className={labelCls}>{label}{required && <span className="text-red-600"> *</span>}</label>
            {children}
            {help && <p className={cx(mutedCls, 'mt-1 text-xs')}>{help}</p>}
            {error && <p className={errorCls}>{error}</p>}
        </div>
    );
}

const STATUS_TONE: Record<KnowledgeStatus, Tone> = {
    draft: 'neutral', submitted: 'warning', returned: 'danger', rejected: 'danger', published: 'success', superseded: 'neutral',
};

export function StatusBadge({ status }: { status: KnowledgeStatus }): JSX.Element {
    const { kt } = useKnowledge();

    return <span className={badgeClassName(STATUS_TONE[status])}>{kt(`status.${status}`)}</span>;
}

/** A small popup for one decision that needs a few words: a reason, a report, a category. */
export function Popup({ show, title, subtitle, onClose, children }: { show: boolean; title: string; subtitle?: string | null; onClose: () => void; children: ReactNode }): JSX.Element {
    const { kt } = useKnowledge();

    return (
        <Modal show={show} onClose={onClose} maxWidth="2xl">
            <div className="flex max-h-[85vh] flex-col">
                <div className="flex items-start justify-between gap-3 border-b border-(--app-border) px-5 py-4">
                    <div className="min-w-0">
                        <h2 className={sectionTitleCls}>{title}</h2>
                        {subtitle && <p className={cx(mutedCls, 'truncate text-xs')}>{subtitle}</p>}
                    </div>
                    <button type="button" onClick={onClose} aria-label={kt('common.close')} className="rounded-control p-1 text-(--app-muted-foreground) hover:bg-primary/10 hover:text-(--app-foreground)">
                        <X className="h-5 w-5" aria-hidden />
                    </button>
                </div>
                <div className="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4">{children}</div>
            </div>
        </Modal>
    );
}

/** The files of one version, each a download link. */
export function AttachmentList({ attachments }: { attachments: Attachment[] }): JSX.Element | null {
    const { size } = useKnowledge();
    if (attachments.length === 0) return null;

    return (
        <ul className="divide-y divide-(--app-border) rounded-control border border-(--app-border)">
            {attachments.map((attachment) => (
                <li key={attachment.id} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                    <a href={route('knowledge-sharing.attachment', attachment.id)} className="inline-flex min-w-0 items-center gap-2 font-medium text-primary hover:underline">
                        <DownloadIcon className="h-4 w-4 shrink-0" aria-hidden />
                        <span className="truncate">{attachment.name}</span>
                    </a>
                    <span className={cx(mutedCls, 'shrink-0 text-xs')}>{size(attachment.size_bytes)}</span>
                </li>
            ))}
        </ul>
    );
}

/** The text of a version. It is plain text: line breaks are kept, nothing in it is run as markup. */
export function BodyText({ text }: { text: string | null }): JSX.Element {
    return <div className="whitespace-pre-wrap break-words text-sm leading-7 text-(--app-foreground)">{text ?? ''}</div>;
}
