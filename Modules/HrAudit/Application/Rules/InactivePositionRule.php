<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/** An employee in service on a position that was switched off or removed from the structure. */
final class InactivePositionRule extends ServingEmployeeRule
{
    public function code(): string
    {
        return 'placement.position_inactive';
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
        $query = $this->serving()
            ->join('positions as p', 'p.id', '=', 'ea.position_id')
            ->where(fn ($where) => $where->where('p.is_active', false)->orWhereNotNull('p.deleted_at'));
        foreach ($this->rows($query, ['p.code as position_code']) as $row) {
            yield Detection::employee((string) $row->id, $this->organizationOf($row), [
                'employee_number' => $row->employee_number, 'position_code' => $row->position_code,
            ]);
        }
    }
}
