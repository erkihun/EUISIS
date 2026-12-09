<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use App\Support\Features;
use Illuminate\Support\Facades\DB;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/**
 * An employee in service for whom no personnel file was opened. Reads the
 * personnel files table only to know which employees have one; declared as a
 * read-only reader in tests/Feature/Architecture/ModulePublicApiTest.php.
 */
final class NoPersonnelFileRule extends ServingEmployeeRule
{
    public function code(): string
    {
        return 'records.no_personnel_file';
    }

    public function area(): string
    {
        return 'records';
    }

    public function severity(): string
    {
        return HrAuditStatus::SEVERITY_MEDIUM;
    }

    public function available(): bool
    {
        return Features::enabled('personnel_files');
    }

    public function detect(HrAuditSetting $settings, string $today): iterable
    {
        $withFile = DB::table('personnel_files')->select('employee_id')->whereNotNull('employee_id');
        $query = $this->serving()->whereNotIn('employees.id', $withFile);
        foreach ($this->rows($query) as $row) {
            yield Detection::employee((string) $row->id, $this->organizationOf($row), ['employee_number' => $row->employee_number]);
        }
    }
}
