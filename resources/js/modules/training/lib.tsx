import { TableCard, badgeClassName, buttonClassName, cx, inputClassName, textareaClassName } from '@/Components/ui';
import type { Tone } from '@/Components/ui';
import { useDisplayFormat } from '@/hooks/useDisplayFormat';
import { useLocale } from '@/hooks/useLocale';
import { useCalendarSystem } from '@/lib/calendar/calendarSystem';
import { formatDateDisplay } from '@/lib/calendar/dateFormat';
import { router, usePage } from '@inertiajs/react';
import type { JSX, ReactNode } from 'react';

/* Training (ADR 0069): the types, words and building blocks the module's pages share. */

export interface Bilingual {
    id?: string;
    name_en?: string | null;
    name_am?: string | null;
}

export type Institution = Bilingual & { id: string };

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export const CATEGORIES = ['professional', 'leadership', 'service_delivery', 'ethics', 'law', 'ict', 'finance', 'languages', 'other'] as const;
export const SOURCES = ['performance', 'new_duty', 'new_system', 'law_change', 'service_feedback', 'other'] as const;
export const PRIORITIES = ['high', 'medium', 'low'] as const;
export const QUARTERS = [1, 2, 3, 4] as const;
export const OUTCOMES = ['completed', 'incomplete', 'absent'] as const;
export const RATINGS = ['content_rating', 'trainer_rating', 'organization_rating', 'usefulness_rating'] as const;

export type RoundStatus = 'draft' | 'open' | 'closed';
export type NeedStatus = 'draft' | 'submitted' | 'accepted' | 'returned' | 'declined';
export type SessionStatus = 'scheduled' | 'completed' | 'cancelled';
export type ParticipantStatus = 'nominated' | 'confirmed' | 'completed' | 'incomplete' | 'absent';
export type Priority = (typeof PRIORITIES)[number];
export type Outcome = (typeof OUTCOMES)[number];
export type Rating = (typeof RATINGS)[number];

export interface TrainingRound {
    id: string;
    title: string;
    budget_year: number;
    opens_on: string;
    closes_on: string;
    status: RoundStatus;
    instructions: string | null;
    /** Open, and today is between its opening and closing day. */
    accepting: boolean;
}

export interface TrainingTopic {
    id: string;
    title: string;
    category: string;
    description: string | null;
    is_active?: boolean;
    needs_count?: number;
}

export interface TrainingNeed {
    id: string;
    round_id: string;
    organization: Institution | null;
    topic_id: string | null;
    title: string;
    category: string;
    source: string;
    gap: string;
    target_group: string;
    male_count: number;
    female_count: number;
    priority: Priority;
    preferred_quarter: number | null;
    expected_result: string | null;
    status: NeedStatus;
    program: { id: string; title: string } | null;
    decision_note: string | null;
    submitted_at: string | null;
    editable: boolean;
}

export interface TrainingProgram {
    id: string;
    budget_year: number;
    title: string;
    category: string;
    objective: string | null;
    planned_participants: number;
    planned_quarter: number | null;
    duration_days: number | null;
    budget_amount: string | null;
    status: 'planned' | 'cancelled';
    needs_count: number | null;
    sessions_count: number | null;
}

export interface TrainingSession {
    id: string;
    program: { id: string; title: string; category: string; budget_year: number } | null;
    starts_on: string;
    ends_on: string;
    days: number;
    venue: string;
    trainer: string | null;
    capacity: number;
    status: SessionStatus;
    notes: string | null;
    cancellation_reason: string | null;
    nominated_count: number | null;
    confirmed_count: number | null;
    completed_count: number | null;
    /** Scheduled and its last day has not passed: people may still be put forward. */
    open: boolean;
    /** Its first day has come: results may be recorded. */
    started: boolean;
}

export interface TrainingEmployee {
    id: string;
    employee_number: string | null;
    name_am: string | null;
    name_en: string | null;
    gender: string | null;
}

export interface TrainingParticipant {
    id: string;
    employee: TrainingEmployee | null;
    organization: Institution | null;
    status: ParticipantStatus;
    days_attended: number | null;
    certificate_number: string | null;
}

export type TrainingEvaluation = Record<Rating, number> & { comment: string | null };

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
export const linkCls = 'font-medium text-primary hover:underline';

function fill(template: string, params: Record<string, string | number>): string {
    return template.replace(/\{(\w+)\}/g, (match, key: string) => (key in params ? String(params[key]) : match));
}

/** The module's translator and formatters. `tt('rounds.title')` reads training.rounds.title. */
export function useTraining() {
    const { t, locale } = useLocale();
    const { organizationName } = useDisplayFormat();
    const calendar = useCalendarSystem();
    const am = locale === 'am';
    const tt = (key: string, params?: Record<string, string | number>): string => {
        const text = t(`training.${key}`);

        return params ? fill(text, params) : text;
    };
    const name = (value: Bilingual | null | undefined): string => {
        if (!value) return '—';

        return organizationName(value.name_en, value.name_am) || '—';
    };
    const person = (employee: TrainingEmployee | null | undefined): string => {
        if (!employee) return '—';

        return (am ? employee.name_am || employee.name_en : employee.name_en || employee.name_am) ?? '—';
    };
    // The interface's calendar (Ethiopian in Amharic by default), like every other page.
    const date = (iso: string | null | undefined): string => formatDateDisplay(iso, calendar, locale) || '—';
    const period = (from: string, to: string): string => (from === to ? date(from) : `${date(from)} – ${date(to)}`);
    const quarter = (value: number | null | undefined): string => (value ? tt('common.quarter', { number: value }) : '—');
    const people = (need: Pick<TrainingNeed, 'male_count' | 'female_count'>): string =>
        tt('common.peopleSplit', { total: need.male_count + need.female_count, male: need.male_count, female: need.female_count });

    return { tt, name, person, date, period, quarter, people, am, locale };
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

/** A table card with its title, and an optional note beside it. */
export function TitledTable({ title, aside, children }: { title: string; aside?: ReactNode; children: ReactNode }): JSX.Element {
    return (
        <TableCard>
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-(--app-border) px-4 py-3">
                <h2 className="text-sm font-semibold text-(--app-foreground)">{title}</h2>
                {aside}
            </div>
            {children}
        </TableCard>
    );
}

/** A figure with its label, for the summary rows. */
export function Figure({ label, value, note }: { label: string; value: string | number; note?: string }): JSX.Element {
    return (
        <div className="rounded-panel border border-(--app-border) bg-(--app-surface) p-4">
            <div className={cx(mutedCls, 'text-xs')}>{label}</div>
            <div className="mt-1 text-xl font-semibold text-(--app-foreground)">{value}</div>
            {note && <div className={cx(mutedCls, 'mt-1 text-xs')}>{note}</div>}
        </div>
    );
}

/** A label and its value, for the detail cards. */
export function Detail({ label, children }: { label: string; children: ReactNode }): JSX.Element {
    return (
        <div>
            <dt className={cx(mutedCls, 'text-xs')}>{label}</dt>
            <dd className="mt-0.5 whitespace-pre-line text-sm text-(--app-foreground)">{children}</dd>
        </div>
    );
}

const ROUND_TONE: Record<RoundStatus, Tone> = { draft: 'neutral', open: 'success', closed: 'neutral' };
const NEED_TONE: Record<NeedStatus, Tone> = { draft: 'neutral', submitted: 'warning', accepted: 'success', returned: 'info', declined: 'danger' };
const SESSION_TONE: Record<SessionStatus, Tone> = { scheduled: 'info', completed: 'success', cancelled: 'neutral' };
const PARTICIPANT_TONE: Record<ParticipantStatus, Tone> = { nominated: 'warning', confirmed: 'info', completed: 'success', incomplete: 'warning', absent: 'danger' };
const PRIORITY_TONE: Record<Priority, Tone> = { high: 'danger', medium: 'warning', low: 'neutral' };

export function RoundStatusBadge({ round }: { round: Pick<TrainingRound, 'status' | 'accepting'> }): JSX.Element {
    const { tt } = useTraining();
    // An open round outside its days takes no needs: say so instead of "open".
    const waiting = round.status === 'open' && !round.accepting;

    return <span className={badgeClassName(waiting ? 'warning' : ROUND_TONE[round.status])}>{tt(waiting ? 'roundStatus.outside' : `roundStatus.${round.status}`)}</span>;
}

export function NeedStatusBadge({ status }: { status: NeedStatus }): JSX.Element {
    const { tt } = useTraining();

    return <span className={badgeClassName(NEED_TONE[status])}>{tt(`needStatus.${status}`)}</span>;
}

export function SessionStatusBadge({ status }: { status: SessionStatus }): JSX.Element {
    const { tt } = useTraining();

    return <span className={badgeClassName(SESSION_TONE[status])}>{tt(`sessionStatus.${status}`)}</span>;
}

export function ParticipantStatusBadge({ status }: { status: ParticipantStatus }): JSX.Element {
    const { tt } = useTraining();

    return <span className={badgeClassName(PARTICIPANT_TONE[status])}>{tt(`participantStatus.${status}`)}</span>;
}

export function PriorityBadge({ priority }: { priority: Priority }): JSX.Element {
    const { tt } = useTraining();

    return <span className={badgeClassName(PRIORITY_TONE[priority])}>{tt(`priority.${priority}`)}</span>;
}

/** For an officer of several institutions: the institution the page is about. Reloads with ?organization=. */
export function InstitutionPicker({ routeName, routeParams, organizations, current }: {
    routeName: string;
    routeParams?: string;
    organizations: Institution[];
    current: Institution | null;
}): JSX.Element | null {
    const { tt, name } = useTraining();
    if (organizations.length <= 1) return null;

    return (
        <div className={cx(cardCls, 'max-w-xl')}>
            <Field label={tt('common.institution')} htmlFor="training-institution" help={current ? undefined : tt('needs.chooseInstitution')}>
                <select id="training-institution" className={inputCls} value={current?.id ?? ''}
                    onChange={(e) => router.get(String(route(routeName, routeParams)), e.target.value ? { organization: e.target.value } : {}, { preserveScroll: true })}>
                    <option value="">{tt('common.choose')}</option>
                    {organizations.map((org) => <option key={org.id} value={org.id}>{name(org)}</option>)}
                </select>
            </Field>
        </div>
    );
}
