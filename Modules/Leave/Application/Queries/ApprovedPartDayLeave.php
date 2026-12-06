<?php

declare(strict_types=1);

namespace Modules\Leave\Application\Queries;

use App\Contracts\EmployeePartDayLeave;
use Illuminate\Support\Carbon;
use Modules\Leave\Domain\Models\LeaveRequestDay;

/**
 * The real source behind App\Contracts\EmployeePartDayLeave (ADR 0062):
 * approved leave days that are not whole days (half days, leave by the hour).
 */
final class ApprovedPartDayLeave implements EmployeePartDayLeave
{
    public function partDayLeaveDates(array $employeeIds, Carbon $from, Carbon $to): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $dates = [];
        LeaveRequestDay::query()
            ->whereIn('employee_id', $employeeIds)
            ->where('is_approved', true)->where('is_full_day', false)
            ->whereDate('leave_date', '>=', $from->toDateString())->whereDate('leave_date', '<=', $to->toDateString())
            ->get(['employee_id', 'leave_date'])
            ->each(function (LeaveRequestDay $day) use (&$dates): void {
                $dates[$day->employee_id][$day->leave_date->toDateString()] = true;
            });

        return $dates;
    }
}
