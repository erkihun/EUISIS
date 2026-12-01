<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Enums\WorkDayKind;
use Illuminate\Support\Carbon;

/**
 * What every day of a period is for one institution (ADR 0048): a full
 * working day, a half day, a rest day or a public holiday, with the minutes
 * worked on it when the work week in force has hours. The Working Days
 * calendar shows the days; workforce planning uses the totals.
 *
 * An institution with no work week of its own (or no institution at all)
 * follows the platform default schedule. A work week that changes inside
 * the period is honoured day by day.
 */
class WorkingYearCalculator
{
    public const KIND_HOLIDAY = 'holiday';

    public function __construct(
        private readonly WorkWeekResolver $workWeeks,
        private readonly PublicHolidayCalendar $holidays,
    ) {}

    /**
     * @return list<array{date: string, weekday: int, kind: string, week_kind: string, minutes: ?int, holiday_en: ?string, holiday_am: ?string, holiday_estimated: bool}>
     */
    public function days(Carbon $from, Carbon $to, ?string $organizationId = null): array
    {
        $holidays = [];
        foreach ($this->holidays->entriesBetween($from, $to) as $entry) {
            $holidays[$entry['date']] ??= $entry;
        }

        $days = [];
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $date = $day->toDateString();
            $weekday = $day->dayOfWeekIso;
            $schedule = $this->workWeeks->scheduleFor($date, organizationId: $organizationId);
            $kind = $schedule->kindOn($weekday);
            $holiday = $holidays[$date] ?? null;

            $days[] = [
                'date' => $date,
                'weekday' => $weekday,
                'kind' => $holiday !== null ? self::KIND_HOLIDAY : $kind->value,
                // What the weekday is in the work week, whatever falls on it.
                'week_kind' => $kind->value,
                'minutes' => $schedule->hasHours() ? ($holiday !== null ? 0 : (int) $schedule->minutesOn($weekday)) : null,
                'holiday_en' => $holiday !== null ? (string) $holiday['holiday']->name_en : null,
                'holiday_am' => $holiday !== null ? $holiday['holiday']->name_am : null,
                'holiday_estimated' => (bool) ($holiday['estimated'] ?? false),
            ];
        }

        return $days;
    }

    /**
     * Totals of a list from days(). working_minutes is null when any
     * working day in the period belongs to a work week without hours: a
     * partial sum would read as the whole.
     *
     * @param  list<array{kind: string, week_kind: string, minutes: ?int}>  $days
     * @return array{full_days: int, half_days: int, rest_days: int, holidays: int, holidays_on_working_days: int, working_days: float, working_minutes: ?int}
     */
    public function totals(array $days): array
    {
        $totals = ['full_days' => 0, 'half_days' => 0, 'rest_days' => 0, 'holidays' => 0, 'holidays_on_working_days' => 0, 'working_days' => 0.0, 'working_minutes' => 0];
        $hoursKnown = true;

        foreach ($days as $day) {
            if ($day['kind'] === self::KIND_HOLIDAY) {
                $totals['holidays']++;
                if ($day['week_kind'] !== WorkDayKind::Rest->value) {
                    $totals['holidays_on_working_days']++;
                }

                continue;
            }
            match ($day['kind']) {
                WorkDayKind::Full->value => $totals['full_days']++,
                WorkDayKind::Half->value => $totals['half_days']++,
                default => $totals['rest_days']++,
            };
            if ($day['kind'] !== WorkDayKind::Rest->value) {
                if ($day['minutes'] === null) {
                    $hoursKnown = false;
                } else {
                    $totals['working_minutes'] += $day['minutes'];
                }
            }
        }

        $totals['working_days'] = $totals['full_days'] + $totals['half_days'] * WorkDayKind::Half->weight();
        if (! $hoursKnown) {
            $totals['working_minutes'] = null;
        }

        return $totals;
    }
}
