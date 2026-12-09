<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/** An employee in service whose national identity number is also on another employee record. */
final class DuplicateNationalIdRule extends ServingEmployeeRule
{
    public function code(): string
    {
        return 'records.duplicate_national_id';
    }

    public function area(): string
    {
        return 'records';
    }

    public function severity(): string
    {
        return HrAuditStatus::SEVERITY_CRITICAL;
    }

    public function detect(HrAuditSetting $settings, string $today): iterable
    {
        // The number itself is encrypted; its keyed hash is what can be compared. Draft records are not people yet.
        $shared = Employee::query()->toBase()->select('national_id_hash')
            ->whereNotNull('national_id_hash')->where('status', '!=', EmployeeStatus::Draft->value)
            ->groupBy('national_id_hash')->havingRaw('COUNT(*) > 1');
        $query = $this->serving()->whereIn('employees.national_id_hash', $shared);
        foreach ($this->rows($query) as $row) {
            yield Detection::employee((string) $row->id, $this->organizationOf($row), ['employee_number' => $row->employee_number]);
        }
    }
}
