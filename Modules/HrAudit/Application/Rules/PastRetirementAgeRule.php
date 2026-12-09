<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use Illuminate\Support\Carbon;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/** An employee still in service past the retirement age of the settings. */
final class PastRetirementAgeRule extends ServingEmployeeRule
{
    public function code(): string
    {
        return 'separation.past_retirement_age';
    }

    public function area(): string
    {
        return 'separation';
    }

    public function severity(): string
    {
        return HrAuditStatus::SEVERITY_HIGH;
    }

    public function detect(HrAuditSetting $settings, string $today): iterable
    {
        // Born on or before this date: the retirement age is reached today.
        $bornBy = Carbon::parse($today)->subYears($settings->retirement_age)->toDateString();
        $query = $this->serving()->whereNotNull('employees.date_of_birth')->where('employees.date_of_birth', '<=', $bornBy);
        foreach ($this->rows($query, ['employees.date_of_birth']) as $row) {
            yield Detection::employee((string) $row->id, $this->organizationOf($row), [
                'employee_number' => $row->employee_number,
                'reached_on' => Carbon::parse(substr((string) $row->date_of_birth, 0, 10))->addYears($settings->retirement_age)->toDateString(),
                'retirement_age' => $settings->retirement_age,
            ]);
        }
    }
}
