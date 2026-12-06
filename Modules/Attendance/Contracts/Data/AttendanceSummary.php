<?php

declare(strict_types=1);

namespace Modules\Attendance\Contracts\Data;

/** One employee's attendance over a period, as other modules may read it (ADR 0062). */
final readonly class AttendanceSummary
{
    public function __construct(
        public string $employeeId,
        public string $from,
        public string $to,
        /** False when attendance was not switched on for the employee's institution in the period. */
        public bool $tracked,
        public int $workingDays,
        public int $presentDays,
        public int $lateDays,
        public int $incompleteDays,
        public int $absentDays,
        public int $leaveDays,
        public int $lateMinutes,
        public int $earlyLeaveMinutes,
        public int $workedMinutes,
    ) {}
}
