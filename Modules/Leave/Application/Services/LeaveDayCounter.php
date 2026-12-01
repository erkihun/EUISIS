<?php

declare(strict_types=1);

namespace Modules\Leave\Application\Services;

use Modules\Leave\Domain\Models\LeaveType;

/**
 * Turns a period into its leave days. A working-day type counts only the
 * working days of the employee's own work week (ADR 0046): a full day as
 * one, a half working day (a Saturday morning, say) as half. A calendar-day
 * type counts every day. The rest days inside a working-day leave are kept
 * as uncounted rows, so nothing else can be asked for them. A half-day
 * leave counts half a day on each of its days, whether it is one day or
 * several, and never more than the day itself is worth.
 */
class LeaveDayCounter
{
    public function __construct(private readonly LeaveCalendar $calendar) {}

    /**
     * @return list<array{leave_date: string, portion: float, is_full_day: bool, is_counted: bool}>
     */
    public function days(LeaveType $type, string $employeeId, string $from, string $to, bool $halfDay = false): array
    {
        $rows = [];
        foreach ($this->calendar->datesBetween($from, $to) as $date) {
            $worth = $type->countsWorkingDays() ? $this->calendar->dayWeight($employeeId, $date) : 1.0;
            $portion = $halfDay ? min(0.5, $worth) : $worth;
            $rows[] = [
                'leave_date' => $date,
                'portion' => $worth > 0 ? $portion : ($halfDay ? 0.5 : 1.0),
                // Off for the whole of what the day asks: a half-day leave on a half working day is a full day off.
                'is_full_day' => $worth > 0 ? $portion >= $worth : ! $halfDay,
                'is_counted' => $worth > 0,
            ];
        }

        return $rows;
    }

    /**
     * Leave for some hours of one day (ADR 0048): the share of the day that
     * the minutes are of the employee's working time on it, to two decimals
     * and never less than a hundredth. A half working day is worth half, so
     * two of its four hours count a quarter of a day.
     *
     * @return list<array{leave_date: string, portion: float, is_full_day: bool, is_counted: bool}>
     */
    public function hours(LeaveType $type, string $employeeId, string $date, int $minutes, int $dayMinutes): array
    {
        $worth = $type->countsWorkingDays() ? $this->calendar->dayWeight($employeeId, $date) : 1.0;

        return [[
            'leave_date' => $date,
            'portion' => max(0.01, round($worth * $minutes / $dayMinutes, 2)),
            'is_full_day' => false,
            'is_counted' => true,
        ]];
    }

    /** @param list<array{portion: float, is_counted: bool}> $rows */
    public function total(array $rows): float
    {
        return (float) array_sum(array_map(static fn (array $row): float => $row['is_counted'] ? (float) $row['portion'] : 0.0, $rows));
    }
}
