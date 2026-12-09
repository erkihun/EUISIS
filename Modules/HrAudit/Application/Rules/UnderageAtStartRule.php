<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use Illuminate\Support\Carbon;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/** An employee whose recorded service began before the minimum age of the settings: one of the two dates is wrong, or the hiring was. */
final class UnderageAtStartRule extends ServingEmployeeRule
{
    public function code(): string
    {
        return 'recruitment.underage_at_start';
    }

    public function area(): string
    {
        return 'recruitment';
    }

    public function severity(): string
    {
        return HrAuditStatus::SEVERITY_MEDIUM;
    }

    public function detect(HrAuditSetting $settings, string $today): iterable
    {
        $query = $this->serving()->whereNotNull('employees.date_of_birth')->whereNotNull('employees.service_start_date');
        // Date arithmetic differs between the engines, so the comparison is made here.
        foreach ($this->rows($query, ['employees.date_of_birth', 'employees.service_start_date']) as $row) {
            $born = substr((string) $row->date_of_birth, 0, 10);
            $started = substr((string) $row->service_start_date, 0, 10);
            if ($started < Carbon::parse($born)->addYears($settings->minimum_age)->toDateString()) {
                yield Detection::employee((string) $row->id, $this->organizationOf($row), [
                    'employee_number' => $row->employee_number, 'started_on' => $started, 'minimum_age' => $settings->minimum_age,
                ]);
            }
        }
    }
}
