<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/** An employee in service whose assignment names no position of the structure. */
final class NoPositionRule extends ServingEmployeeRule
{
    public function code(): string
    {
        return 'placement.no_position';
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
        $query = $this->serving()->whereNotNull('employees.current_assignment_id')->whereNull('ea.position_id');
        foreach ($this->rows($query) as $row) {
            yield Detection::employee((string) $row->id, $this->organizationOf($row), ['employee_number' => $row->employee_number]);
        }
    }
}
