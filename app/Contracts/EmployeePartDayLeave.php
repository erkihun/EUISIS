<?php

declare(strict_types=1);

namespace App\Contracts;

use Illuminate\Support\Carbon;

/**
 * Approved leave that covers only part of a working day: half-day leave and
 * leave by the hour (ADR 0039, 0048). Kept apart from EmployeeLeaveProvider,
 * which reports whole days only, so existing callers are unchanged.
 * Attendance (ADR 0062) reads it to stop counting such a day late or absent.
 * The Leave module binds the real implementation; the default reports none.
 */
interface EmployeePartDayLeave
{
    /**
     * @param  array<int, string>  $employeeIds
     * @return array<string, array<string, true>> employee_id => [Y-m-d => true]
     */
    public function partDayLeaveDates(array $employeeIds, Carbon $from, Carbon $to): array;
}
