<?php

declare(strict_types=1);

namespace Modules\Attendance\Contracts\Data;

/** The calculated state of one working day of one employee (ADR 0062). Published values. */
enum AttendanceStatus: string
{
    /** Checked in on time (or no hours were entered to measure against). */
    case Present = 'present';
    /** Checked in after the start of the day plus the tolerance. */
    case Late = 'late';
    /** A past day with a single check-in: arrival or departure is missing. */
    case Incomplete = 'incomplete';
    /** A past working day with no check-in and no leave. */
    case Absent = 'absent';
    /** Approved full-day leave. */
    case OnLeave = 'on_leave';
    /** Approved part-day leave and no check-in: not counted late or absent. */
    case PartDayLeave = 'part_day_leave';
    /** A rest day or a public holiday in the employee's work week. */
    case DayOff = 'day_off';
    /** Today, still open: no verdict until the day is over. */
    case InProgress = 'in_progress';

    /** Days the employee was expected and did not come. */
    public function isAbsence(): bool
    {
        return $this === self::Absent;
    }

    /** Days the employee came to work. */
    public function isAttended(): bool
    {
        return in_array($this, [self::Present, self::Late, self::Incomplete], true);
    }
}
