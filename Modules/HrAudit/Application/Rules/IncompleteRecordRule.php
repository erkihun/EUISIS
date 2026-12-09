<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/** An employee in service whose record lacks a fact every personnel decision rests on. */
final class IncompleteRecordRule extends ServingEmployeeRule
{
    /** @var array<int, string> */
    private const FIELDS = ['date_of_birth', 'gender', 'service_start_date', 'education_level_id'];

    public function code(): string
    {
        return 'records.incomplete_record';
    }

    public function area(): string
    {
        return 'records';
    }

    public function severity(): string
    {
        return HrAuditStatus::SEVERITY_LOW;
    }

    public function detect(HrAuditSetting $settings, string $today): iterable
    {
        $query = $this->serving()->where(function ($where): void {
            foreach (self::FIELDS as $field) {
                $where->orWhereNull('employees.'.$field);
            }
        });
        foreach ($this->rows($query, array_map(static fn (string $field): string => 'employees.'.$field, self::FIELDS)) as $row) {
            yield Detection::employee((string) $row->id, $this->organizationOf($row), [
                'employee_number' => $row->employee_number,
                'missing' => array_values(array_filter(self::FIELDS, static fn (string $field): bool => $row->{$field} === null)),
            ]);
        }
    }
}
