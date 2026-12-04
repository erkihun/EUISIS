<?php

declare(strict_types=1);

namespace Modules\Pay\Application\Queries;

use Modules\Pay\Contracts\Data\PayFigure;
use Modules\Pay\Contracts\EmployeePayLookup;
use Modules\Pay\Domain\Models\EmployeePayRecord;

/** The pay line covering a date, as the contract shape. */
final class EmployeePayLookupQuery implements EmployeePayLookup
{
    public function basicSalaryOn(string $employeeId, string $date): ?PayFigure
    {
        $record = EmployeePayRecord::query()->where('employee_id', $employeeId)->covering($date)->orderByDesc('effective_from')->first();
        if (! $record instanceof EmployeePayRecord) {
            return null;
        }

        return $this->figure($record);
    }

    public function basicSalariesOn(array $employeeIds, string $date): array
    {
        if ($employeeIds === []) {
            return [];
        }
        $figures = [];
        $records = EmployeePayRecord::query()->whereIn('employee_id', array_values(array_unique($employeeIds)))->covering($date)->orderByDesc('effective_from')->get();
        foreach ($records as $record) {
            $figures[(string) $record->employee_id] ??= $this->figure($record);
        }

        return $figures;
    }

    private function figure(EmployeePayRecord $record): PayFigure
    {
        return new PayFigure(
            basicSalary: number_format((float) $record->basic_salary, 2, '.', ''),
            grade: $record->grade,
            stepNo: $record->step_no,
            organizationId: (string) $record->organization_id,
            currency: $record->currency,
            effectiveFrom: $record->effective_from->toDateString(),
            effectiveTo: $record->effective_to?->toDateString(),
        );
    }
}
