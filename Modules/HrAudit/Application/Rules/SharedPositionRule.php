<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use App\Enums\EmployeeStatus;
use App\Models\EmployeeAssignment;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/** One position of the structure held by more than one employee in service (ADR 0065). */
final class SharedPositionRule implements AuditRule
{
    public function code(): string
    {
        return 'placement.position_shared';
    }

    public function area(): string
    {
        return 'placement';
    }

    public function severity(): string
    {
        return HrAuditStatus::SEVERITY_HIGH;
    }

    public function available(): bool
    {
        return true;
    }

    public function detect(HrAuditSetting $settings, string $today): iterable
    {
        $rows = EmployeeAssignment::query()->toBase()
            ->join('employees as e', 'e.current_assignment_id', '=', 'employee_assignments.id')
            ->join('positions as p', 'p.id', '=', 'employee_assignments.position_id')
            ->whereIn('e.status', [EmployeeStatus::Active->value, EmployeeStatus::Suspended->value])
            ->groupBy('employee_assignments.position_id', 'employee_assignments.organization_id', 'p.code')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('employee_assignments.position_id')
            ->selectRaw('employee_assignments.position_id as position_id, employee_assignments.organization_id as organization_id, p.code as position_code, COUNT(*) as holders')
            ->cursor();
        foreach ($rows as $row) {
            yield new Detection('position:'.$row->position_id, (string) $row->organization_id, null, [
                'position_code' => $row->position_code, 'holders' => (int) $row->holders,
            ]);
        }
    }
}
