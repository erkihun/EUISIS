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
    /** @var array<string, array{grade: string|null, step_no: int|null}|null> pay grades primed for a list, keyed by "date|employee id" */
    private array $primed = [];

    /**
     * Looks up the pay lines of a whole page of employees in one query, so a
     * list that resolves each row's grade stays at a fixed number of queries.
     *
     * @param  iterable<Employee|null>  $employees
     */
    public function prime(iterable $employees, ?string $date = null): void
    {
        if (! config('features.pay') || ! app()->bound(EmployeePayLookup::class)) {
            return;
        }
        $date ??= now()->toDateString();
        $ids = [];
        foreach ($employees as $employee) {
            if ($employee instanceof Employee) {
                $ids[] = (string) $employee->getKey();
            }
        }
        $figures = app(EmployeePayLookup::class)->basicSalariesOn($ids, $date);
        foreach ($ids as $id) {
            $figure = $figures[$id] ?? null;
            $this->primed[$date.'|'.$id] = $figure !== null && $figure->grade !== null && $figure->grade !== ''
                ? ['grade' => $figure->grade, 'step_no' => $figure->stepNo]
                : null;
        }
    }

    /** @return array{grade: string|null, step_no: int|null, source: 'pay'|'position'|null} */
    public function resolve(Employee $employee, ?string $date = null): array
    {
        $date ??= now()->toDateString();
        $key = $date.'|'.$employee->getKey();
        if (array_key_exists($key, $this->primed)) {
            if ($this->primed[$key] !== null) {
                return [...$this->primed[$key], 'source' => 'pay'];
            }
        } elseif (config('features.pay') && app()->bound(EmployeePayLookup::class)) {
            $figure = app(EmployeePayLookup::class)->basicSalaryOn((string) $employee->getKey(), $date);
            if ($figure !== null && $figure->grade !== null && $figure->grade !== '') {
                return ['grade' => $figure->grade, 'step_no' => $figure->stepNo, 'source' => 'pay'];
            }
        }

        $grade = $employee->currentAssignment?->position?->grade_level;

        return ['grade' => $grade, 'step_no' => null, 'source' => $grade === null || $grade === '' ? null : 'position'];
    }
}
