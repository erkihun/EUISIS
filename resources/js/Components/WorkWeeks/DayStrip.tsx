import { cx } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import { formatTime12Hour } from '@/lib/calendar/dateFormat';

export type DayKind = 'full' | 'half' | 'rest';
export type WorkWeekDays = Record<string, DayKind>;

/** One working period of a day, "HH:MM" to "HH:MM" on the 24-hour clock. */
export type WorkPeriod = [string, string];
export type WorkWeekHours = Record<string, WorkPeriod[]>;

export type WorkWeekScheduleSummary = {
    id: number | null;
    code: string;
    name_en: string;
    name_am: string | null;
    days: WorkWeekDays;
    hours?: WorkWeekHours | null;
    weekly_minutes?: number | null;
    is_default: boolean;
    counts_statutory_deadlines?: boolean;
};

export function periodMinutes([from, to]: WorkPeriod): number {
    const clock = (time: string) => {
        const [h = 0, m = 0] = time.split(':').map(Number);
        return h * 60 + m;
    };
    return from && to ? Math.max(0, clock(to) - clock(from)) : 0;
}

/** "8 hours", "7 hours 30 minutes", "45 minutes". */
export function formatWorkMinutes(minutes: number, t: (key: string) => string): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;
    if (hours === 0) return t('workWeeks.duration.minutes').replace('{m}', String(rest));
    if (rest === 0) return t('workWeeks.duration.hours').replace('{h}', String(hours));
    return t('workWeeks.duration.hoursMinutes').replace('{h}', String(hours)).replace('{m}', String(rest));
}

/** A clock time for reading: the Ethiopian clock in Amharic, the 12-hour clock otherwise. */
export function formatWorkTime(time: string, locale: string): string {
    if (locale !== 'am') return formatTime12Hour(time.slice(0, 5), locale);
    const [h = 0, m = 0] = time.split(':').map(Number);
    const hour = ((h + 18) % 24) % 12 || 12;
    const part = h >= 6 && h < 12 ? 'ጠዋት' : h >= 12 && h < 18 ? 'ከሰዓት' : h >= 18 ? 'ማታ' : 'ሌሊት';
    return `${part} ${hour}፡${String(m).padStart(2, '0')}`;
}

export const WEEKDAYS = ['1', '2', '3', '4', '5', '6', '7'] as const;

const KIND_CLASS: Record<DayKind, string> = {
    full: 'bg-primary text-white',
    half: 'bg-[linear-gradient(135deg,var(--color-primary,#122170)_50%,transparent_50%)] text-(--app-foreground) ring-1 ring-inset ring-primary',
    rest: 'bg-(--app-surface-muted) text-(--app-muted-foreground)',
};

/** Seven small cells, Monday to Sunday: filled for a full day, half-filled for a half day, grey for rest. */
export default function DayStrip({ days, className }: { days: WorkWeekDays; className?: string }) {
    const { t } = useLocale();

    return (
        <ul className={cx('flex gap-1', className)} aria-label={t('workWeeks.days')}>
            {WEEKDAYS.map((day) => {
                const kind = days[day] ?? 'rest';
                return (
                    <li
                        key={day}
                        title={`${t(`workWeeks.weekdaysLong.${day}`)}: ${t(`workWeeks.kinds.${kind}`)}`}
                        className={cx('flex h-7 min-w-9 items-center justify-center rounded-md px-1 text-[11px] font-semibold', KIND_CLASS[kind])}
                    >
                        <span className={kind === 'half' ? 'rounded-sm bg-(--app-surface) px-0.5' : undefined}>{t(`workWeeks.weekdays.${day}`)}</span>
                        <span className="sr-only"> {t(`workWeeks.kinds.${kind}`)}</span>
                    </li>
                );
            })}
        </ul>
    );
}

export function DayLegend() {
    const { t } = useLocale();

    return (
        <p className="flex flex-wrap items-center gap-3 text-xs text-(--app-muted-foreground)">
            {(['full', 'half', 'rest'] as DayKind[]).map((kind) => (
                <span key={kind} className="inline-flex items-center gap-1.5">
                    <span aria-hidden="true" className={cx('inline-block h-3 w-4 rounded-sm', KIND_CLASS[kind])} />
                    {t(`workWeeks.kinds.${kind}`)}
                </span>
            ))}
        </p>
    );
}
