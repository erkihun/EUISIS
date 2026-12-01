import { formatWorkMinutes } from '@/Components/WorkWeeks/DayStrip';
import { useLocale } from '@/hooks/useLocale';

/**
 * The time recorded for a day beside the working time of that day in the
 * employee's own work week (ADR 0048). Shown only when working hours are
 * entered for the work week: without them there is nothing to compare with.
 */
export default function WorkTimeNote({ recorded, workMinutes, className }: { recorded: number; workMinutes: number | null | undefined; className?: string }) {
    const { t } = useLocale();
    if (!workMinutes || workMinutes <= 0) return null;

    const text = t('dailyActivities.workTime.recorded')
        .replace('{recorded}', recorded > 0 ? formatWorkMinutes(recorded, t) : t('dailyActivities.workTime.none'))
        .replace('{day}', formatWorkMinutes(workMinutes, t));

    return (
        <p className={className ?? 'text-sm text-(--app-muted-foreground)'} role="status">
            {text}
            {recorded > workMinutes && <span className="ml-1 font-medium text-amber-700 dark:text-amber-300">{t('dailyActivities.workTime.over')}</span>}
        </p>
    );
}
