import { badgeClassName, buttonClassName, cx, inputClassName, textareaClassName } from '@/Components/ui';
import type { Tone } from '@/Components/ui';
import { useDisplayFormat } from '@/hooks/useDisplayFormat';
import { useLocale } from '@/hooks/useLocale';
import { useCalendarSystem } from '@/lib/calendar/calendarSystem';
import { formatDateClock, formatDateDisplay } from '@/lib/calendar/dateFormat';
import { Link, usePage } from '@inertiajs/react';
import type { JSX, ReactNode } from 'react';

/* Human resource audit (ADR 0070): the types, words and building blocks the module's pages share. */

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

export type EngagementStatus = 'planned' | 'fieldwork' | 'reported' | 'closed' | 'cancelled';
export type EngagementType = 'regular' | 'special' | 'follow_up';
export type FindingStatus = 'draft' | 'issued' | 'responded' | 'action' | 'implemented' | 'closed' | 'withdrawn';
export type Severity = 'low' | 'medium' | 'high' | 'critical';
export type CheckResult = 'pending' | 'compliant' | 'non_compliant' | 'not_applicable';
export type SampleOutcome = 'pending' | 'clear' | 'exception';
export type ObservationStatus = 'open' | 'converted' | 'dismissed' | 'resolved';

/** What the reader may open (HrAuditController::powers). */
export interface Powers {
    audit_side: boolean;
    conduct: boolean;
    manage: boolean;
    settings: boolean;
    findings: boolean;
}

export interface EngagementRow {
    id: string;
    number: string;
    title: string;
    type: EngagementType;
    status: EngagementStatus;
    organization: Bilingual | null;
    areas: string[];
    period_from: string | null;
    period_to: string | null;
    planned_start: string | null;
    planned_end: string | null;
    response_due_on: string | null;
    lead: string | null;
    findings_total: number;
    findings_open: number;
}

export interface Engagement extends EngagementRow {
    plan: { id: string; fiscal_year: number; title: string } | null;
    special_reason: string | null;
    notice_reference: string | null;
    notified_on: string | null;
    started_at: string | null;
    reported_at: string | null;
    summary: string | null;
    closed_at: string | null;
    closure_note: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    members: Array<{ user_id: number; name: string; is_lead: boolean }>;
    can: { edit: boolean; team: boolean; start: boolean; work: boolean; draft_finding: boolean; report: boolean; close: boolean; cancel: boolean };
}

export interface Check {
    id: string;
    area: string;
    code: string;
    text_en: string;
    text_am: string;
    legal_reference: string | null;
    result: CheckResult;
    sample_size: number | null;
    exceptions_count: number | null;
    note: string | null;
    checked_by: string | null;
    checked_at: string | null;
    findings_count: number;
}

export interface Sample {
    id: string;
    employee_id: string | null;
    employee_number: string | null;
    employee_name: string | null;
    outcome: SampleOutcome;
    note: string | null;
    reviewed_by: string | null;
    reviewed_at: string | null;
}

export interface FindingRow {
    id: string;
    number: string;
    title: string;
    area: string;
    severity: Severity;
    status: FindingStatus;
    organization: Bilingual | null;
    engagement: { id: string; number: string } | null;
    employee_number: string | null;
    employee_name: string | null;
    response_due_on: string | null;
    action_due_on: string | null;
    overdue_since: string | null;
    is_repeat: boolean;
    escalated: boolean;
}

export interface Attachment {
    id: string;
    side: 'auditor' | 'institution';
    name: string;
    mime_type: string;
    size_bytes: number;
    uploaded_by: string | null;
    uploaded_at: string | null;
}

export interface FindingEvent {
    id: number;
    event: string;
    side: 'auditor' | 'institution';
    note: string | null;
    actor: string | null;
    at: string | null;
}

export interface Finding extends FindingRow {
    condition: string;
    criteria: string | null;
    cause: string | null;
    effect: string | null;
    recommendation: string;
    employee_id: string | null;
    issued_at: string | null;
    response_decision: 'accepted' | 'disputed' | null;
    response_text: string | null;
    action_plan: string | null;
    action_owner: string | null;
    responded_at: string | null;
    review_note: string | null;
    implementation_note: string | null;
    implemented_at: string | null;
    closed_at: string | null;
    closure_note: string | null;
    escalated_at: string | null;
    repeat_of: { id: string; number: string } | null;
    audit_side: boolean;
    source: { check_id: string | null; code: string | null } | null;
    attachments: Attachment[];
    events: FindingEvent[];
    can: { edit: boolean; discard: boolean; issue: boolean; respond: boolean; review: boolean; implement: boolean; verify: boolean; withdraw: boolean };
}

export interface Observation {
    id: string;
    rule_code: string;
    area: string;
    severity: Severity;
    organization: Bilingual | null;
    employee: { id: string; employee_number: string | null; name_am: string | null; name_en: string | null } | null;
    detail: Record<string, unknown>;
    status: ObservationStatus;
    first_seen_at: string | null;
    last_seen_at: string | null;
    resolved_at: string | null;
    dismiss_reason: string | null;
    decided_by: string | null;
    decided_at: string | null;
    finding: { id: string; number: string } | null;
}

export const SEVERITIES: Severity[] = ['low', 'medium', 'high', 'critical'];

export const inputCls = cx(inputClassName, 'w-full');
export const textareaCls = cx(textareaClassName, 'w-full');
export const primaryBtn = buttonClassName({ variant: 'primary' });
export const secondaryBtn = buttonClassName({ variant: 'outline' });
export const labelCls = 'mb-1 block text-xs font-medium text-(--app-muted-foreground)';
export const errorCls = 'mt-1 text-xs text-red-700 dark:text-red-400';
export const mutedCls = 'text-sm text-(--app-muted-foreground)';
export const cardCls = 'rounded-panel border border-(--app-border) bg-(--app-surface) p-5';
export const sectionTitleCls = 'text-base font-semibold text-(--app-foreground)';
export const linkCls = 'font-medium text-primary hover:underline';

function fill(template: string, params: Record<string, string | number>): string {
    return template.replace(/\{(\w+)\}/g, (match, key: string) => (key in params ? String(params[key]) : match));
}

/** The module's translator and formatters. `ha('findings.title')` reads hrAudit.findings.title. */
export function useHrAudit() {
    const { t, locale } = useLocale();
    const { organizationName } = useDisplayFormat();
    const calendar = useCalendarSystem();
    const am = locale === 'am';
    const ha = (key: string, params?: Record<string, string | number>): string => {
        const text = t(`hrAudit.${key}`);

        return params ? fill(text, params) : text;
    };
    const name = (value: Bilingual | null | undefined): string => {
        if (!value) return '—';

        return organizationName(value.name_en, value.name_am) || '—';
    };
    /** The text of a row kept in both languages (a checklist row). */
    const text = (row: { text_en: string; text_am: string }): string => (am ? row.text_am || row.text_en : row.text_en || row.text_am);
    const person = (row: { name_am: string | null; name_en: string | null } | null | undefined): string => (row ? (am ? row.name_am || row.name_en : row.name_en || row.name_am) || '—' : '—');
    const size = (bytes: number): string => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
    // The interface's calendar (Ethiopian in Amharic by default) and the 12-hour clock, like every other page.
    const date = (iso: string | null | undefined): string => formatDateDisplay(iso, calendar, locale) || '—';
    const dateTime = (iso: string | null | undefined): string => formatDateClock(iso, calendar, locale) || '—';

    return { ha, name, text, person, size, date, dateTime, am, locale };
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

/** One fact on a detail page: its name above, its value below. */
export function Fact({ label, children, className }: { label: string; children: ReactNode; className?: string }): JSX.Element {
    return (
        <div className={className}>
            <dt className={cx(mutedCls, 'text-xs')}>{label}</dt>
            <dd className="mt-0.5 whitespace-pre-line wrap-break-word text-sm text-(--app-foreground)">{children}</dd>
        </div>
    );
}

const ENGAGEMENT_TONE: Record<EngagementStatus, Tone> = { planned: 'neutral', fieldwork: 'info', reported: 'warning', closed: 'success', cancelled: 'neutral' };
const FINDING_TONE: Record<FindingStatus, Tone> = { draft: 'neutral', issued: 'warning', responded: 'info', action: 'info', implemented: 'info', closed: 'success', withdrawn: 'neutral' };
const SEVERITY_TONE: Record<Severity, Tone> = { low: 'neutral', medium: 'info', high: 'warning', critical: 'danger' };
const CHECK_TONE: Record<CheckResult, Tone> = { pending: 'neutral', compliant: 'success', non_compliant: 'danger', not_applicable: 'neutral' };
const SAMPLE_TONE: Record<SampleOutcome, Tone> = { pending: 'neutral', clear: 'success', exception: 'danger' };

export function EngagementBadge({ status }: { status: EngagementStatus }): JSX.Element {
    const { ha } = useHrAudit();

    return <span className={badgeClassName(ENGAGEMENT_TONE[status])}>{ha(`engagementStatus.${status}`)}</span>;
}

export function SeverityBadge({ severity }: { severity: Severity }): JSX.Element {
    const { ha } = useHrAudit();

    return <span className={badgeClassName(SEVERITY_TONE[severity])}>{ha(`severity.${severity}`)}</span>;
}

export function CheckBadge({ result }: { result: CheckResult }): JSX.Element {
    const { ha } = useHrAudit();

    return <span className={badgeClassName(CHECK_TONE[result])}>{ha(`checkResult.${result}`)}</span>;
}

export function SampleBadge({ outcome }: { outcome: SampleOutcome }): JSX.Element {
    const { ha } = useHrAudit();

    return <span className={badgeClassName(SAMPLE_TONE[outcome])}>{ha(`sampleOutcome.${outcome}`)}</span>;
}

/** The state of a finding, with what makes it urgent beside it. */
export function FindingBadges({ finding }: { finding: Pick<FindingRow, 'status' | 'overdue_since' | 'is_repeat' | 'escalated'> }): JSX.Element {
    const { ha, date } = useHrAudit();

    return (
        <span className="inline-flex flex-wrap gap-1">
            <span className={badgeClassName(FINDING_TONE[finding.status])}>{ha(`findingStatus.${finding.status}`)}</span>
            {finding.overdue_since && <span className={badgeClassName('danger')} title={ha('findings.overdueSince', { date: date(finding.overdue_since) })}>{ha('findings.late')}</span>}
            {finding.escalated && <span className={badgeClassName('danger')}>{ha('findings.escalated')}</span>}
            {finding.is_repeat && <span className={badgeClassName('warning')}>{ha('findings.repeat')}</span>}
        </span>
    );
}

/** The small header the pages of one audit show: which audit it is. */
export function EngagementHeader({ engagement, linked = true }: { engagement: EngagementRow; linked?: boolean }): JSX.Element {
    const { ha, name } = useHrAudit();

    return (
        <div className={cx(cardCls, 'flex flex-wrap items-center justify-between gap-3')}>
            <div className="min-w-0">
                <div className="font-mono text-xs text-(--app-muted-foreground)">
                    {linked ? <Link href={route('hr-audit.engagements.show', engagement.id)} className={linkCls}>{engagement.number}</Link> : engagement.number}
                </div>
                <div className="font-semibold text-(--app-foreground)">{engagement.title}</div>
                <div className={cx(mutedCls, 'text-xs')}>{name(engagement.organization)} · {ha(`engagementType.${engagement.type}`)}</div>
            </div>
            <EngagementBadge status={engagement.status} />
        </div>
    );
}

/** The small header the step pages of a finding show: which finding it is. */
export function FindingHeader({ finding }: { finding: FindingRow }): JSX.Element {
    const { ha, name } = useHrAudit();

    return (
        <div className={cx(cardCls, 'flex flex-wrap items-center justify-between gap-3')}>
            <div className="min-w-0">
                <div className="font-mono text-xs text-(--app-muted-foreground)">
                    <Link href={route('hr-audit.findings.show', finding.id)} className={linkCls}>{finding.number}</Link>
                </div>
                <div className="font-semibold text-(--app-foreground)">{finding.title}</div>
                <div className={cx(mutedCls, 'text-xs')}>{name(finding.organization)} · {ha(`areas.${finding.area}`)}</div>
            </div>
            <span className="inline-flex flex-wrap items-center gap-1"><SeverityBadge severity={finding.severity} /><FindingBadges finding={finding} /></span>
        </div>
    );
}

/** The file chooser of a step: PDF, JPEG and PNG, a few at a time. */
export function FilesField({ id, files, onChange, error, limits }: {
    id: string; files: File[]; onChange: (files: File[]) => void; error?: string; limits: { max_mb: number; max_files: number };
}): JSX.Element {
    const { ha } = useHrAudit();

    return (
        <Field label={ha('files.label')} htmlFor={id} error={error}
            help={files.length > 0 ? ha('files.chosen', { count: files.length }) : ha('files.help', { mb: limits.max_mb, max: limits.max_files })}>
            <input id={id} type="file" multiple accept="application/pdf,image/jpeg,image/png" className={inputCls}
                onChange={(e) => onChange(Array.from(e.target.files ?? []))} />
        </Field>
    );
}

/** The first error among `files` and `files.N`. */
export function filesError(errors: Record<string, string | undefined>): string | undefined {
    return errors.files ?? Object.entries(errors).find(([key]) => key.startsWith('files.'))?.[1];
}

/** The links between the module's lists, under every list page's header. */
export function SectionNav({ can, current }: { can: Powers; current: 'overview' | 'plans' | 'engagements' | 'findings' | 'observations' | 'settings' }): JSX.Element {
    const { ha } = useHrAudit();
    const items: Array<{ key: typeof current; href: string; show: boolean }> = [
        { key: 'overview', href: route('hr-audit.index'), show: true },
        { key: 'plans', href: route('hr-audit.plans.index'), show: can.audit_side },
        { key: 'engagements', href: route('hr-audit.engagements.index'), show: can.audit_side },
        { key: 'findings', href: route('hr-audit.findings.index'), show: can.findings },
        { key: 'observations', href: route('hr-audit.observations.index'), show: can.audit_side },
        { key: 'settings', href: route('hr-audit.settings'), show: can.settings },
    ];

    return (
        <nav aria-label={ha('nav.label')} className="flex flex-wrap gap-2">
            {items.filter((item) => item.show).map((item) => (
                <Link key={item.key} href={item.href} aria-current={item.key === current ? 'page' : undefined}
                    className={cx('rounded-full border px-3 py-1 text-sm transition',
                        item.key === current ? 'border-primary bg-primary/10 font-medium text-primary' : 'border-(--app-border) text-(--app-foreground) hover:border-primary')}>
                    {ha(`nav.${item.key}`)}
                </Link>
            ))}
        </nav>
    );
}
