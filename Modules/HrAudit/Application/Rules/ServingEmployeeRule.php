<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use Illuminate\Database\Query\Builder;

/**
 * Base of the checks that look at employees in service (active or
 * suspended), each with the institution of the current assignment. Rows are
 * read in pages by id, so a check over every employee of the city holds
 * little memory.
 */
abstract class ServingEmployeeRule implements AuditRule
{
    protected const PAGE = 2000;

    public function available(): bool
    {
        return true;
    }

    /** Employees in service, joined to their current assignment (alias "ea") when they have one. */
    protected function serving(): Builder
    {
        return Employee::query()->toBase()
            ->leftJoin('employee_assignments as ea', 'ea.id', '=', 'employees.current_assignment_id')
            ->whereIn('employees.status', [EmployeeStatus::Active->value, EmployeeStatus::Suspended->value]);
    }

    /**
     * @param  array<int, string>  $extra  further columns to read
     * @return iterable<int, object>
     */
    protected function rows(Builder $query, array $extra = []): iterable
    {
        return $query->select(['employees.id', 'employees.employee_number', 'ea.organization_id', ...$extra])
            ->lazyById(self::PAGE, 'employees.id', 'id');
    }

    protected function organizationOf(object $row): ?string
    {
        return $row->organization_id === null ? null : (string) $row->organization_id;
    }
}
