<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Contracts\EmployeePartDayLeave;
use Illuminate\Support\Carbon;

/** The default when the Leave module is off: nobody is on part-day leave. */
class NullEmployeePartDayLeave implements EmployeePartDayLeave
{
    public function partDayLeaveDates(array $employeeIds, Carbon $from, Carbon $to): array
    {
        return [];
    }
}
