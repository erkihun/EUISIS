<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Contracts;

use Modules\PersonnelFiles\Contracts\Data\PersonnelFileSummary;

/**
 * The employee page's view of an employee's personnel file (ADR 0059).
 * Answers null when the employee has no file yet or the user may not see it.
 */
interface EmployeePersonnelFiles
{
    public function summaryFor(int $userId, string $employeeId): ?PersonnelFileSummary;

    /** Whether the user may open a file for this employee now (no file yet, institution in scope). */
    public function canOpenFor(int $userId, string $employeeId): bool;
}
