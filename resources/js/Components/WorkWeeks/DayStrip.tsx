import { cx } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';

export type DayKind = 'full' | 'half' | 'rest';
export type WorkWeekDays = Record<string, DayKind>;

export type WorkWeekScheduleSummary = {
    id: number | null;
    code: string;
    name_en: string;
    name_am: string | null;
    days: WorkWeekDays;
    is_default: boolean;
};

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
