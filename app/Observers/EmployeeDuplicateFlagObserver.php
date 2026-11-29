<?php

declare(strict_types=1);

namespace App\Observers;

use App\Actions\Employees\RefreshDuplicateFlagsAction;
use App\Models\Employee;

/**
 * Whatever corrects an employee's details (the edit form, self-service, an
 * import), the duplicate warnings on that employee are checked again, so a
 * corrected record stops counting as "Duplicate Risk".
 */
class EmployeeDuplicateFlagObserver
{
    public function updated(Employee $employee): void
    {
        if ($employee->wasChanged(RefreshDuplicateFlagsAction::MATCHED_ATTRIBUTES)) {
            app(RefreshDuplicateFlagsAction::class)->forEmployee($employee);
        }
    }
}
