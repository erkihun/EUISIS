<?php

declare(strict_types=1);

namespace App\Actions\Employees;

use App\Models\Employee;
use App\Models\EmployeeDuplicateFlag;
use Illuminate\Database\Eloquent\Builder;

/**
 * A duplicate flag is raised once, at registration. When the records are
 * corrected afterwards (a phone, a name or a birth date changed) the flag no
 * longer describes anything, yet it kept counting as "Duplicate Risk". This
 * checks open flags against the records as they are now and resolves the ones
 * whose details no longer match, or whose matched record is gone.
 */
class RefreshDuplicateFlagsAction
{
    public const OPEN = 'flagged';

    public const RESOLVED = 'resolved';

    /** The details the detection rules compare; a change to any of them rechecks the flags. */
    public const MATCHED_ATTRIBUTES = ['employee_number', 'phone', 'full_name', 'date_of_birth'];

    /** Recheck the open flags this employee is on, either side. Returns how many were resolved. */
    public function forEmployee(Employee $employee): int
    {
        return $this->refresh(
            EmployeeDuplicateFlag::query()->where(
                fn (Builder $query) => $query
                    ->where('employee_id', $employee->getKey())
                    ->orWhere('matched_employee_id', $employee->getKey())
            )
        );
    }

    /** Recheck every open flag. Returns how many were resolved. */
    public function all(): int
    {
        return $this->refresh(EmployeeDuplicateFlag::query());
    }

    private function refresh(Builder $flags): int
    {
        $resolved = 0;

        $flags->where('status', self::OPEN)
            ->with(['employee', 'matchedEmployee'])
            ->chunkById(500, function ($chunk) use (&$resolved): void {
                foreach ($chunk as $flag) {
                    /** @var EmployeeDuplicateFlag $flag */
                    $stillMatching = $flag->employee !== null && $flag->matchedEmployee !== null
                        ? DetectDuplicateEmployeeAction::matchingFields($flag->employee, $flag->matchedEmployee)
                        : [];

                    if ($stillMatching === []) {
                        $flag->update(['status' => self::RESOLVED]);
                        $resolved++;
                    }
                }
            });

        return $resolved;
    }
}
