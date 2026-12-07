import ConfirmationDialog from '@/Components/ConfirmationDialog';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import LocalizedTimePicker from '@/Components/Calendar/LocalizedTimePicker';
import EmptyState from '@/Components/EmptyState';
import { Table, TableCard, TableTools, TBody, Td, Th, THead, Tr, badgeClassName, buttonClassName, cx, inputClassName, textareaClassName } from '@/Components/ui';
import type { Tone } from '@/Components/ui';
import { useDisplayFormat } from '@/hooks/useDisplayFormat';
import { useLocale } from '@/hooks/useLocale';
import { useCalendarSystem } from '@/lib/calendar/calendarSystem';
import { formatDateClock, formatDateDisplay, formatTime12Hour } from '@/lib/calendar/dateFormat';
import { router, useForm, usePage } from '@inertiajs/react';
import { Fragment, useState, type FormEvent, type JSX, type ReactNode } from 'react';

/* Attendance (ADR 0062): the types, words and building blocks the module's pages share. */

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

export type DayStatus = 'present' | 'late' | 'incomplete' | 'absent' | 'on_leave' | 'part_day_leave' | 'day_off' | 'in_progress';
export const DAY_STATUSES: DayStatus[] = ['absent', 'incomplete', 'late', 'present', 'on_leave', 'part_day_leave', 'day_off', 'in_progress'];

export type CorrectionStatus = 'pending' | 'approved' | 'rejected' | 'cancelled';
export type DeviceStatus = 'active' | 'suspended' | 'revoked';
export type Method = 'fingerprint' | 'face' | 'card' | 'qr' | 'face_check';
export const METHODS: Method[] = ['fingerprint', 'face', 'card', 'qr', 'face_check'];

export interface AttendanceEmployee {
    id: string;
    employee_number: string | null;
    name_am: string | null;
    name_en: string | null;
}

export interface AttendanceDay {
    id: string;
    employee_id: string;
    work_date: string;
    status: DayStatus;
    scheduled_start: string | null;
    scheduled_end: string | null;
    first_in: string | null;
    last_out: string | null;
    punch_count: number;
    worked_minutes: number | null;
    late_minutes: number;
    early_leave_minutes: number;
    corrected: boolean;
}

export interface AttendancePunch {
    id: string;
    work_date: string;
    time: string | null;
    method: string;
    source: 'device' | 'correction';
    direction: string | null;
    device: string | null;
}

export interface AttendanceCorrection {
    id: string;
    employee: AttendanceEmployee | null;
    organization: Bilingual | null;
    work_date: string;
    check_in: string | null;
    check_out: string | null;
    reason: string;
    status: CorrectionStatus;
    route: 'supervisor' | 'hr' | 'hr_entry';
    requested_by: string | null;
    supervisor: string | null;
    decided_by: string | null;
    decided_at: string | null;
    decision_note: string | null;
    created_at: string | null;
    can_decide: boolean;
}

export interface AttendanceDevice {
    id: string;
    device_code: string;
    name: string;
    location: string | null;
    methods: Method[];
    status: DeviceStatus;
    organization: Bilingual | null;
    credential_prefix: string | null;
    last_seen_at: string | null;
    software_version: string | null;
    revoked_at: string | null;
}

export interface AttendanceTotals {
    present: number;
    late: number;
    incomplete: number;
    absent: number;
    on_leave: number;
    late_minutes: number;
    worked_minutes: number;
}

/** What My attendance and the employee page both receive (EmployeeAttendanceView). */
export interface EmployeeAttendanceProps {
    attendanceEmployee: AttendanceEmployee;
    attendanceDays: AttendanceDay[];
    attendancePunches: Record<string, AttendancePunch[]>;
    attendanceCorrections: AttendanceCorrection[];
    attendanceTotals: AttendanceTotals;
    attendanceFilters: { from: string; to: string };
    attendanceTracked: boolean;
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

/** The module's translator and formatters. `at('days.title')` reads attendance.days.title. */
export function useAttendance() {
    const { t, locale } = useLocale();
    const { organizationName } = useDisplayFormat();
    const calendar = useCalendarSystem();
    const am = locale === 'am';
    const at = (key: string, params?: Record<string, string | number>): string => {
        const text = t(`attendance.${key}`);

        return params ? fill(text, params) : text;
    };
    const name = (value: Bilingual | null | undefined): string => {
        if (!value) return '—';

        return organizationName(value.name_en, value.name_am) || '—';
    };
    const person = (employee: AttendanceEmployee | null | undefined): string => {
        if (!employee) return '—';

        return (am ? employee.name_am || employee.name_en : employee.name_en || employee.name_am) ?? '—';
    };
    // The interface's calendar (Ethiopian in Amharic by default) and the 12-hour clock, like every other page.
    const date = (iso: string | null | undefined): string => formatDateDisplay(iso, calendar, locale) || '—';
    const dateTime = (iso: string | null | undefined): string => formatDateClock(iso ?? null, calendar, locale) || '—';
    const time = (hhmm: string | null | undefined): string => (hhmm ? formatTime12Hour(hhmm, locale) : '—');
    const minutes = (value: number | null | undefined): string => {
        if (value === null || value === undefined) return '—';
        if (value < 60) return at('common.minutes', { count: value });

        return at('common.hoursMinutes', { hours: Math.floor(value / 60), minutes: value % 60 });
    };

    return { at, name, person, date, dateTime, time, minutes, am, locale };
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

const DAY_TONE: Record<DayStatus, Tone> = {
    present: 'success',
    late: 'warning',
    incomplete: 'warning',
    absent: 'danger',
    on_leave: 'info',
    part_day_leave: 'info',
    day_off: 'neutral',
    in_progress: 'neutral',
};

export function DayStatusBadge({ status }: { status: DayStatus }): JSX.Element {
    const { at } = useAttendance();

    return <span className={badgeClassName(DAY_TONE[status])}>{at(`status.${status}`)}</span>;
}

const CORRECTION_TONE: Record<CorrectionStatus, Tone> = { pending: 'warning', approved: 'success', rejected: 'danger', cancelled: 'neutral' };

export function CorrectionStatusBadge({ status }: { status: CorrectionStatus }): JSX.Element {
    const { at } = useAttendance();

    return <span className={badgeClassName(CORRECTION_TONE[status])}>{at(`correctionStatus.${status}`)}</span>;
}

const DEVICE_TONE: Record<DeviceStatus, Tone> = { active: 'success', suspended: 'warning', revoked: 'neutral' };

export function DeviceStatusBadge({ status }: { status: DeviceStatus }): JSX.Element {
    const { at } = useAttendance();

    return <span className={badgeClassName(DEVICE_TONE[status])}>{at(`deviceStatus.${status}`)}</span>;
}

/** A from–to period picker that reloads the page with ?from=&to=. */
export function PeriodPicker({ routeName, routeParams, filters, extra = {}, max }: {
    routeName: string;
    routeParams?: string | number | Array<string | number>;
    filters: { from: string; to: string };
    extra?: Record<string, string>;
    max: string;
}): JSX.Element {
    const { at } = useAttendance();
    const [draft, setDraft] = useState({ from: filters.from, to: filters.to });
    const apply = (event: FormEvent) => {
        event.preventDefault();
        const url = String(route(routeName, routeParams));
        router.get(url, { ...Object.fromEntries(Object.entries(extra).filter(([, value]) => value !== '')), ...draft }, { preserveState: true, preserveScroll: true });
    };

    return (
        <form onSubmit={apply} className="flex flex-wrap items-end gap-3">
            <Field label={at('common.from')} htmlFor="attendance-from">
                <LocalizedDatePicker id="attendance-from" value={draft.from} max={max} onChange={(value) => setDraft({ ...draft, from: value })} />
            </Field>
            <Field label={at('common.to')} htmlFor="attendance-to">
                <LocalizedDatePicker id="attendance-to" value={draft.to} max={max} onChange={(value) => setDraft({ ...draft, to: value })} />
            </Field>
            <button type="submit" className={secondaryBtn}>{at('common.show')}</button>
        </form>
    );
}

/** The correction form: an employee asking (My attendance) or HR recording (employee page). */
export function CorrectionForm({ action, submitLabel, earliest, today, onDone }: { action: string; submitLabel: string; earliest: string | null; today: string; onDone: () => void }): JSX.Element {
    const { at } = useAttendance();
    const form = useForm({ work_date: today, check_in: '', check_out: '', reason: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(action, { preserveScroll: true, onSuccess: () => { form.reset(); onDone(); } });
    };

    return (
        <form onSubmit={submit} className="space-y-4" noValidate>
            <div className="grid gap-4 sm:grid-cols-3">
                <Field label={at('form.day')} htmlFor="correction-date" error={form.errors.work_date}>
                    <LocalizedDatePicker id="correction-date" value={form.data.work_date} min={earliest ?? undefined} max={today} required onChange={(value) => form.setData('work_date', value)} />
                </Field>
                <Field label={at('form.checkIn')} htmlFor="correction-in" error={form.errors.check_in}>
                    <LocalizedTimePicker value={form.data.check_in} onChange={(value) => form.setData('check_in', value)} />
                </Field>
                <Field label={at('form.checkOut')} htmlFor="correction-out" error={form.errors.check_out}>
                    <LocalizedTimePicker value={form.data.check_out} onChange={(value) => form.setData('check_out', value)} />
                </Field>
            </div>
            <p className={cx(mutedCls, 'text-xs')}>{at('form.timesHelp')}</p>
            <Field label={at('form.reason')} htmlFor="correction-reason" help={at('form.reasonHelp')} error={form.errors.reason}>
                <textarea id="correction-reason" rows={3} maxLength={1000} required className={textareaCls} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
            </Field>
            <div className="flex flex-wrap justify-end gap-2">
                <button type="button" className={secondaryBtn} onClick={onDone}>{at('common.cancel')}</button>
                <button type="submit" className={primaryBtn} disabled={form.processing}>{submitLabel}</button>
            </div>
        </form>
    );
}

function Totals({ totals }: { totals: AttendanceTotals }): JSX.Element {
    const { at, minutes } = useAttendance();
    const items: Array<[string, string | number, boolean]> = [
        [at('status.present'), totals.present, false],
        [at('status.late'), totals.late, totals.late > 0],
        [at('status.incomplete'), totals.incomplete, totals.incomplete > 0],
        [at('status.absent'), totals.absent, totals.absent > 0],
        [at('status.on_leave'), totals.on_leave, false],
        [at('employee.totalLateMinutes'), minutes(totals.late_minutes), totals.late_minutes > 0],
        [at('employee.totalWorked'), minutes(totals.worked_minutes), false],
    ];

    return (
        <section aria-label={at('employee.totals')} className="grid gap-3 sm:grid-cols-4 xl:grid-cols-7">
            {items.map(([label, value, warn]) => (
                <div key={label} className="rounded-panel border border-(--app-border) bg-(--app-surface) p-4">
                    <div className={cx(mutedCls, 'text-xs')}>{label}</div>
                    <div className={cx('mt-1 text-xl font-semibold', warn ? 'text-amber-700 dark:text-amber-300' : 'text-(--app-foreground)')}>{value}</div>
                </div>
            ))}
        </section>
    );
}

/** One employee's days with their check-ins underneath, newest first. */
function DaysTable({ days, punches }: { days: AttendanceDay[]; punches: Record<string, AttendancePunch[]> }): JSX.Element {
    const { at, date, time, minutes } = useAttendance();
    const [open, setOpen] = useState<string | null>(null);

    return (
        <TableCard>
            <div className="border-b border-(--app-border) px-4 py-3">
                <h2 className="text-sm font-semibold text-(--app-foreground)">{at('employee.daysTitle')}</h2>
            </div>
            {days.length === 0 ? <EmptyState title={at('employee.daysEmpty')} /> : (
                <TableTools id="attendance-employee-days"><Table>
                    <THead>
                        <Tr>
                            <Th>{at('common.date')}</Th><Th>{at('days.status')}</Th><Th>{at('employee.scheduled')}</Th>
                            <Th>{at('days.firstIn')}</Th><Th>{at('days.lastOut')}</Th><Th>{at('days.lateBy')}</Th><Th>{at('days.worked')}</Th>
                            <Th className="text-end">{at('employee.checkIns')}</Th>
                        </Tr>
                    </THead>
                    <TBody>
                        {days.map((day) => {
                            const list = punches[day.work_date] ?? [];
                            const expanded = open === day.work_date;

                            return (
                                <Fragment key={day.id}>
                                    <Tr>
                                        <Td className="whitespace-nowrap">{date(day.work_date)}</Td>
                                        <Td>
                                            <div className="flex flex-wrap gap-1">
                                                <DayStatusBadge status={day.status} />
                                                {day.corrected && <span className={badgeClassName('info')}>{at('days.corrected')}</span>}
                                            </div>
                                        </Td>
                                        <Td className="whitespace-nowrap">{day.scheduled_start ? `${time(day.scheduled_start)} – ${time(day.scheduled_end)}` : '—'}</Td>
                                        <Td className="whitespace-nowrap">{time(day.first_in)}</Td>
                                        <Td className="whitespace-nowrap">{time(day.last_out)}</Td>
                                        <Td className="whitespace-nowrap">{day.late_minutes > 0 ? minutes(day.late_minutes) : '—'}</Td>
                                        <Td className="whitespace-nowrap">{minutes(day.worked_minutes)}</Td>
                                        <Td className="text-end">
                                            <button type="button" className="text-sm font-medium text-primary hover:underline disabled:text-(--app-muted-foreground) disabled:no-underline"
                                                disabled={list.length === 0} aria-expanded={expanded} onClick={() => setOpen(expanded ? null : day.work_date)}>
                                                {list.length}
                                            </button>
                                        </Td>
                                    </Tr>
                                    {expanded && (
                                        <Tr>
                                            <Td colSpan={8} className="bg-(--app-muted)/40">
                                                <ul className="flex flex-wrap gap-2">
                                                    {list.map((punch) => (
                                                        <li key={punch.id} className="rounded-control border border-(--app-border) bg-(--app-surface) px-2 py-1 text-xs">
                                                            <span className="font-medium">{time(punch.time)}</span>
                                                            {' · '}{at(`method.${punch.method}`)}
                                                            {' · '}{punch.source === 'correction' ? at('employee.viaCorrection') : at('employee.viaDevice', { device: punch.device ?? '—' })}
                                                        </li>
                                                    ))}
                                                </ul>
                                            </Td>
                                        </Tr>
                                    )}
                                </Fragment>
                            );
                        })}
                    </TBody>
                </Table></TableTools>
            )}
        </TableCard>
    );
}

/** The corrections of one employee, with the withdraw button on My attendance. */
function CorrectionsList({ corrections, canWithdraw }: { corrections: AttendanceCorrection[]; canWithdraw: boolean }): JSX.Element {
    const { at, date, time } = useAttendance();
    const [withdrawing, setWithdrawing] = useState<AttendanceCorrection | null>(null);
    const [busy, setBusy] = useState(false);

    return (
        <TableCard>
            <div className="border-b border-(--app-border) px-4 py-3">
                <h2 className="text-sm font-semibold text-(--app-foreground)">{at('employee.correctionsTitle')}</h2>
            </div>
            {corrections.length === 0 ? <EmptyState title={at('employee.correctionsEmpty')} /> : (
                <TableTools id="attendance-employee-corrections"><Table>
                    <THead>
                        <Tr>
                            <Th>{at('common.date')}</Th><Th>{at('corrections.times')}</Th><Th>{at('form.reason')}</Th>
                            <Th>{at('corrections.route')}</Th><Th>{at('days.status')}</Th><Th>{at('corrections.decisionNote')}</Th>{canWithdraw && <Th className="text-end">{at('common.actions')}</Th>}
                        </Tr>
                    </THead>
                    <TBody>
                        {corrections.map((correction) => (
                            <Tr key={correction.id}>
                                <Td className="whitespace-nowrap">{date(correction.work_date)}</Td>
                                <Td className="whitespace-nowrap">{time(correction.check_in)} – {time(correction.check_out)}</Td>
                                <Td className="max-w-xs whitespace-pre-line">{correction.reason}</Td>
                                <Td>{correction.route === 'supervisor' && correction.supervisor ? correction.supervisor : at(`correctionRoute.${correction.route}`)}</Td>
                                <Td><CorrectionStatusBadge status={correction.status} /></Td>
                                <Td className="max-w-xs whitespace-pre-line">{correction.decision_note ?? '—'}</Td>
                                {canWithdraw && (
                                    <Td className="text-end">
                                        {correction.status === 'pending' && correction.route !== 'hr_entry' && (
                                            <button type="button" className={secondaryBtn} onClick={() => setWithdrawing(correction)}>{at('my.withdraw')}</button>
                                        )}
                                    </Td>
                                )}
                            </Tr>
                        ))}
                    </TBody>
                </Table></TableTools>
            )}
            <ConfirmationDialog open={withdrawing !== null} onClose={() => setWithdrawing(null)} loading={busy} variant="warning"
                title={at('my.withdrawTitle')} description={at('my.withdrawDescription')} confirmLabel={at('my.withdraw')} cancelLabel={at('common.cancel')}
                onConfirm={() => withdrawing && router.post(route('employee.attendance.corrections.cancel', withdrawing.id), {}, {
                    preserveScroll: true,
                    onStart: () => setBusy(true),
                    onFinish: () => { setBusy(false); setWithdrawing(null); },
                })} />
        </TableCard>
    );
}

/** Totals, days and corrections of one employee: My attendance and the employee page. */
export function EmployeeAttendancePanel({ props, routeName, routeParams, today, canWithdraw = false }: {
    props: EmployeeAttendanceProps;
    routeName: string;
    routeParams?: string;
    today: string;
    canWithdraw?: boolean;
}): JSX.Element {
    const { at } = useAttendance();

    return (
        <div className="space-y-4">
            <div className={cx(cardCls, 'flex flex-wrap items-end justify-between gap-3')}>
                <PeriodPicker routeName={routeName} routeParams={routeParams} filters={props.attendanceFilters} max={today} />
                <p className={cx(mutedCls, 'text-xs')}>{at('report.periodHelp')}</p>
            </div>
            <Totals totals={props.attendanceTotals} />
            <div className="grid items-start gap-4 2xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <DaysTable days={props.attendanceDays} punches={props.attendancePunches} />
                <CorrectionsList corrections={props.attendanceCorrections} canWithdraw={canWithdraw} />
            </div>
        </div>
    );
}
