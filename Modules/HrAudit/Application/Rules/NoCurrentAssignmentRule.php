<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use App\Models\EmployeeAssignment;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/** An employee in service who is assigned nowhere. */
final class NoCurrentAssignmentRule extends ServingEmployeeRule
{
    public function code(): string
    {
        return 'placement.no_assignment';
    }

    public function area(): string
    {
        return 'placement';
    }

    public function severity(): string
    {
        return HrAuditStatus::SEVERITY_HIGH;
    }

    public function detect(HrAuditSetting $settings, string $today): iterable
    {
        // No current assignment: the institution is the one of the latest assignment the employee ever had, if any.
        $latest = EmployeeAssignment::query()->toBase()->select('organization_id')
            ->whereColumn('employee_assignments.employee_id', 'employees.id')
            ->orderByDesc('effective_from')->orderByDesc('created_at')->limit(1);
        $rows = $this->serving()->whereNull('employees.current_assignment_id')
            ->select(['employees.id', 'employees.employee_number'])->selectSub($latest, 'organization_id')
            ->lazyById(self::PAGE, 'employees.id', 'id');
        foreach ($rows as $row) {
            yield Detection::employee((string) $row->id, $this->organizationOf($row), ['employee_number' => $row->employee_number]);
        }
    }
}
