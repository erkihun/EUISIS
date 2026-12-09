<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/** An employee in service whose current assignment ended on a date now past. */
final class ExpiredAssignmentRule extends ServingEmployeeRule
{
    public function code(): string
    {
        return 'placement.assignment_expired';
    }

    public function area(): string
    {
        return 'placement';
    }

    public function severity(): string
    {
        return HrAuditStatus::SEVERITY_MEDIUM;
    }

    public function detect(HrAuditSetting $settings, string $today): iterable
    {
        $query = $this->serving()->whereNotNull('ea.effective_to')->where('ea.effective_to', '<', $today);
        foreach ($this->rows($query, ['ea.effective_to']) as $row) {
            yield Detection::employee((string) $row->id, $this->organizationOf($row), [
                'employee_number' => $row->employee_number, 'ended_on' => substr((string) $row->effective_to, 0, 10),
            ]);
        }
    }
}
