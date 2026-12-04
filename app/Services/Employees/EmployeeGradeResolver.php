<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Models\Employee;
use Modules\Pay\Contracts\EmployeePayLookup;

/**
 * The grade an employee is recorded on (ADR 0054, decision 11). The pay line
 * in force carries the grade and step the employee is actually paid on, so it
 * is the employee's recorded grade wherever the system shows one; the
 * position's grade is the seat's grade and stands in while no pay line
 * covers the day, or while the Pay module is off.
 */
final class EmployeeGradeResolver
{
    /** @return array{grade: string|null, step_no: int|null, source: 'pay'|'position'|null} */
    public function resolve(Employee $employee, ?string $date = null): array
    {
        if (config('features.pay') && app()->bound(EmployeePayLookup::class)) {
            $figure = app(EmployeePayLookup::class)->basicSalaryOn((string) $employee->getKey(), $date ?? now()->toDateString());
            if ($figure !== null && $figure->grade !== null && $figure->grade !== '') {
                return ['grade' => $figure->grade, 'step_no' => $figure->stepNo, 'source' => 'pay'];
            }
        }

        $grade = $employee->currentAssignment?->position?->grade_level;

        return ['grade' => $grade, 'step_no' => null, 'source' => $grade === null || $grade === '' ? null : 'position'];
    }
}
