<?php

declare(strict_types=1);

namespace Modules\Attendance\Contracts;

use Modules\Attendance\Contracts\Data\AttendanceSummary;

/**
 * The attendance of an employee over a period (ADR 0062), for other modules
 * such as Pay. Reads the calculated days only; never changes anything.
 * Dates are civil dates ("Y-m-d") in Addis Ababa.
 */
interface EmployeeAttendance
{
    public function summaryFor(string $employeeId, string $from, string $to): AttendanceSummary;
}
