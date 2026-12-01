import SettingsShell from '@/Components/settings/SettingsShell';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { WEEKDAYS, formatWorkMinutes } from '@/Components/WorkWeeks/DayStrip';
import { router } from '@inertiajs/react';
import { useLocale } from '@/hooks/useLocale';
import { localizedName } from '@/utils/localizedName';
import { formatDateDisplay } from '@/lib/calendar/dateFormat';
import { useCalendarSystem } from '@/lib/calendar/calendarSystem';
import { FormLabel, buttonClassName, cx, selectClassName } from '@/Components/ui';

type DayKind = 'full' | 'half' | 'rest' | 'holiday';
type Day = {
    date: string;
    day: number;
    weekday: number;
    kind: DayKind;
    minutes: number | null;
    holiday_en: string | null;
    holiday_am: string | null;
    holiday_estimated: boolean;
};
type Totals = {
    full_days: number;
    half_days: number;
    rest_days: number;
    holidays: number;
    holidays_on_working_days: number;
    working_days: number;
    working_minutes: number | null;
};
type Month = { number: number; name_en: string; name_am: string; totals: Totals; days: Day[] };
type Props = {
    workingDaysYear: number;
    workingDaysThisYear: number;
    workingDaysCalendarSystem: 'ethiopian' | 'gregorian';
    workingDaysToday: string;
    workingDaysMonths: Month[];
    workingDaysTotals: Totals;
    workingDaysHolidays: { date: string; name_en: string | null; name_am: string | null; estimated: boolean; on_working_day: boolean }[];
    workingDaysSchedule: { name_en: string; name_am: string | null; source: 'employee' | 'organization_unit' | 'organization' | 'default'; has_hours: boolean; weekly_minutes: number | null };
    workingDaysOrganizations: { id: string; name_en: string; name_am: string | null }[];
    workingDaysOrganizationId: string | null;
    workingDaysCan: { work_weeks: boolean; holidays: boolean };
};

const KIND_CLASS: Record<DayKind, string> = {
    full: 'bg-(--app-surface) text-(--app-foreground) ring-1 ring-inset ring-(--app-border)',
    half: 'bg-[linear-gradient(135deg,var(--color-primary-50,#eef1fa)_50%,transparent_50%)] text-(--app-foreground) ring-1 ring-inset ring-primary',
    rest: 'bg-(--app-surface-muted) text-(--app-muted-foreground)',
    holiday: 'bg-rose-100 text-rose-800 ring-1 ring-inset ring-rose-300 dark:bg-rose-900/40 dark:text-rose-100 dark:ring-rose-700',
};

/** Working Days → Year Calendar (ADR 0048): what every day of the year is for one institution. */
export default function WorkingDaysCalendar({
    workingDaysYear: year, workingDaysThisYear: thisYear, workingDaysToday: today, workingDaysMonths: months, workingDaysTotals: totals,
    workingDaysHolidays: holidays, workingDaysSchedule: schedule, workingDaysOrganizations: organizations, workingDaysOrganizationId: organizationId,
}: Props) {
    const { t, locale } = useLocale();
    const system = useCalendarSystem();

    function go(next: { year?: number; organization_id?: string | null }) {
        const organization = next.organization_id === undefined ? organizationId : next.organization_id;
        router.get(route('working-days.calendar'), { year: next.year ?? year, ...(organization ? { organization_id: organization } : {}) }, { preserveState: true, preserveScroll: true });
    }

    function dayTitle(day: Day): string {
        const parts = [formatDateDisplay(day.date, system, locale), t(`workWeeks.calendar.kinds.${day.kind}`)];
        if (day.kind === 'holiday') parts.push(localizedName(day.holiday_en, day.holiday_am, locale));
        else if (day.minutes !== null && day.minutes > 0) parts.push(formatWorkMinutes(day.minutes, t));
        return parts.filter(Boolean).join(' · ');
    }

    const scheduleName = localizedName(schedule.name_en, schedule.name_am, locale);

    return (
        <SettingsShell active="working_days_calendar" title={t('workWeeks.calendar.title')} description={t('workWeeks.calendar.description')}>
            <div className="space-y-6">
                <section className="rounded-card border border-(--app-border) bg-(--app-surface) p-5">
                    <div className="flex flex-wrap items-end gap-4">
                        <div className="min-w-64 flex-1 space-y-1.5">
                            <FormLabel htmlFor="working-days-organization">{t('workWeeks.institution')}</FormLabel>
                            <select
                                id="working-days-organization"
                                className={cx(selectClassName, 'w-full')}
                                value={organizationId ?? ''}
                                onChange={(e) => go({ organization_id: e.target.value || null })}
                            >
                                <option value="">{t('workWeeks.calendar.defaultWeek')}</option>
                                {organizations.map((o) => <option key={o.id} value={o.id}>{localizedName(o.name_en, o.name_am, locale)}</option>)}
                            </select>
                        </div>
                        <div className="space-y-1.5">
                            <FormLabel>{t('workWeeks.calendar.year')}</FormLabel>
                            <div className="flex items-center gap-2">
                                <button type="button" onClick={() => go({ year: year - 1 })} className={buttonClassName({ variant: 'secondary' })} aria-label={t('workWeeks.calendar.previousYear')}>‹</button>
                                <span className="min-w-16 text-center text-lg font-semibold tabular-nums text-(--app-foreground)" aria-live="polite">{year}</span>
                                <button type="button" onClick={() => go({ year: year + 1 })} className={buttonClassName({ variant: 'secondary' })} aria-label={t('workWeeks.calendar.nextYear')}>›</button>
                            </div>
                            {/* Says plainly whether the year shown is this year; beside another year it is a way back, never a caption. */}
                            {year === thisYear
                                ? <p className="text-xs text-(--app-muted-foreground)">{t('workWeeks.calendar.isThisYear')}</p>
                                : <button type="button" onClick={() => go({ year: thisYear })} className="text-xs font-medium text-primary hover:underline">{t('workWeeks.calendar.backToThisYear').replace('{year}', String(thisYear))}</button>}
                        </div>
                    </div>
                    <p className="mt-4 text-sm text-(--app-muted-foreground)">
                        {t(`workWeeks.calendar.follows.${schedule.source === 'organization' ? 'own' : 'default'}`).replace('{name}', scheduleName)}{' '}
                        {schedule.has_hours && schedule.weekly_minutes !== null
                            ? t('workWeeks.calendar.weekHours').replace('{hours}', formatWorkMinutes(schedule.weekly_minutes, t))
                            : t('workWeeks.calendar.noHours')}
                    </p>
                </section>

                <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Tile label={t('workWeeks.calendar.workingDays')} value={formatDays(totals.working_days)} note={totals.half_days > 0 ? t('workWeeks.calendar.halfDaysNote').replace('{n}', String(totals.half_days)) : undefined} />
                    <Tile label={t('workWeeks.calendar.workingHours')} value={totals.working_minutes === null ? '—' : formatWorkMinutes(totals.working_minutes, t)} note={totals.working_minutes === null ? t('workWeeks.calendar.hoursUnknown') : undefined} />
                    <Tile label={t('workWeeks.calendar.holidays')} value={String(totals.holidays)} note={t('workWeeks.calendar.holidaysOnWorkingDays').replace('{n}', String(totals.holidays_on_working_days))} />
                    <Tile label={t('workWeeks.calendar.restDays')} value={String(totals.rest_days)} />
                </dl>

                <p className="flex flex-wrap items-center gap-4 text-xs text-(--app-muted-foreground)">
                    {(['full', 'half', 'rest', 'holiday'] as DayKind[]).map((kind) => (
                        <span key={kind} className="inline-flex items-center gap-1.5">
                            <span aria-hidden="true" className={cx('inline-block h-4 w-4 rounded-sm', KIND_CLASS[kind])} />
                            {t(`workWeeks.calendar.kinds.${kind}`)}
                        </span>
                    ))}
                </p>

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                    {months.map((month) => {
                        const offset = month.days.length > 0 ? month.days[0].weekday - 1 : 0;
                        return (
                            <section key={month.number} className="rounded-card border border-(--app-border) bg-(--app-surface) p-4" aria-label={localizedName(month.name_en, month.name_am, locale)}>
                                <h2 className="text-sm font-semibold text-(--app-foreground)">{localizedName(month.name_en, month.name_am, locale)}</h2>
                                <div className="mt-3 grid grid-cols-7 gap-1 text-center">
                                    {WEEKDAYS.map((weekday) => (
                                        <span key={weekday} className="text-[11px] font-medium text-(--app-muted-foreground)">{t(`workWeeks.weekdays.${weekday}`)}</span>
                                    ))}
                                    {Array.from({ length: offset }, (_, i) => <span key={`blank-${i}`} aria-hidden="true" />)}
                                    {month.days.map((day) => (
                                        <span
                                            key={day.date}
                                            title={dayTitle(day)}
                                            className={cx(
                                                'flex h-8 items-center justify-center rounded-md text-xs font-medium tabular-nums',
                                                KIND_CLASS[day.kind],
                                                day.date === today && 'outline-2 outline-offset-1 outline-primary',
                                            )}
                                        >
                                            {day.day}
                                            <span className="sr-only"> {dayTitle(day)}</span>
                                        </span>
                                    ))}
                                </div>
                                <p className="mt-3 text-xs text-(--app-muted-foreground)">
                                    {t('workWeeks.calendar.monthDays').replace('{n}', formatDays(month.totals.working_days))}
                                    {month.totals.working_minutes !== null && <> · {formatWorkMinutes(month.totals.working_minutes, t)}</>}
                                </p>
                            </section>
                        );
                    })}
                </div>

                <section className="rounded-card border border-(--app-border) bg-(--app-surface)">
                    <h2 className="border-b border-(--app-border) px-5 py-3 text-base font-semibold text-(--app-foreground)">{t('workWeeks.calendar.holidayList')}</h2>
                    {holidays.length === 0 ? (
                        <p className="px-5 py-4 text-sm text-(--app-muted-foreground)">{t('workWeeks.calendar.noHolidays')}</p>
                    ) : (
                        <ul className="divide-y divide-(--app-border)">
                            {holidays.map((holiday) => (
                                <li key={holiday.date} className="flex flex-wrap items-center justify-between gap-2 px-5 py-2.5 text-sm">
                                    <span className="font-medium text-(--app-foreground)">
                                        {localizedName(holiday.name_en, holiday.name_am, locale)}
                                        {holiday.estimated && <span className="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">{t('workWeeks.calendar.estimated')}</span>}
                                    </span>
                                    <span className="text-(--app-muted-foreground)">
                                        <LocalizedDateDisplay value={holiday.date} />
                                        {!holiday.on_working_day && <> · {t('workWeeks.calendar.onRestDay')}</>}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </SettingsShell>
    );
}

function formatDays(days: number): string {
    return Number.isInteger(days) ? String(days) : days.toFixed(1);
}

function Tile({ label, value, note }: { label: string; value: string; note?: string }) {
    return (
        <div className="rounded-card border border-(--app-border) bg-(--app-surface) px-4 py-3">
            <dt className="text-xs font-medium text-(--app-muted-foreground)">{label}</dt>
            <dd className="mt-1 text-xl font-semibold tabular-nums text-(--app-foreground)">{value}</dd>
            {note && <dd className="mt-0.5 text-xs text-(--app-muted-foreground)">{note}</dd>}
        </div>
    );
}
