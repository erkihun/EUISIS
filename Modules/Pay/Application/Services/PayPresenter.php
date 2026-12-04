<?php

declare(strict_types=1);

namespace Modules\Pay\Application\Services;

use App\Models\Employee;
use Modules\Pay\Domain\Models\EmployeeAllowance;
use Modules\Pay\Domain\Models\EmployeePayRecord;
use Modules\Pay\Domain\Models\PayAllowanceType;
use Modules\Pay\Domain\Models\PayScale;

/** The shapes the pages receive. */
class PayPresenter
{
    /** @return array{id: string, employee_number: string|null, name_en: string, name_am: string}|null */
    public function employee(?Employee $employee): ?array
    {
        if ($employee === null) {
            return null;
        }

        return [
            'id' => $employee->id,
            'employee_number' => $employee->employee_number,
            'name_en' => $employee->fullNameEn(),
            'name_am' => $employee->fullNameAm(),
        ];
    }

    /** @return array<string, mixed> */
    public function record(EmployeePayRecord $record): array
    {
        return [
            'id' => $record->id,
            'organization' => $record->relationLoaded('organization') && $record->organization !== null
                ? ['id' => $record->organization->id, 'name_en' => $record->organization->name_en, 'name_am' => $record->organization->name_am]
                : null,
            'scale' => $record->relationLoaded('scale') && $record->scale !== null ? ['id' => $record->scale->id, 'name' => $record->scale->name] : null,
            'grade' => $record->grade,
            'step_no' => $record->step_no,
            'basic_salary' => MonthlyPayCalculator::money((float) $record->basic_salary),
            'currency' => $record->currency,
            'effective_from' => $record->effective_from->toDateString(),
            'effective_to' => $record->effective_to?->toDateString(),
            'reason' => $record->reason->value,
            'notes' => $record->notes,
        ];
    }

    /** @return array<string, mixed> */
    public function allowance(EmployeeAllowance $allowance, ?float $basic = null): array
    {
        $type = $allowance->type;

        return [
            'id' => $allowance->id,
            'type' => $type instanceof PayAllowanceType ? $this->type($type) : null,
            'amount' => $allowance->amount === null ? null : MonthlyPayCalculator::money((float) $allowance->amount),
            'percent' => $allowance->percent === null ? null : MonthlyPayCalculator::money((float) $allowance->percent),
            // What it comes to this month, on the basic salary given.
            'monthly' => $type instanceof PayAllowanceType && $basic !== null ? MonthlyPayCalculator::money(MonthlyPayCalculator::amountOf($allowance, $type, $basic)) : null,
            'effective_from' => $allowance->effective_from->toDateString(),
            'effective_to' => $allowance->effective_to?->toDateString(),
            'notes' => $allowance->notes,
        ];
    }

    /** @return array<string, mixed> */
    public function type(PayAllowanceType $type): array
    {
        return [
            'id' => $type->id, 'code' => $type->code, 'name_en' => $type->name_en, 'name_am' => $type->name_am,
            'calc_method' => $type->calc_method,
            'default_amount' => $type->default_amount === null ? null : MonthlyPayCalculator::money((float) $type->default_amount),
            'default_percent' => $type->default_percent === null ? null : MonthlyPayCalculator::money((float) $type->default_percent),
            'is_taxable' => $type->is_taxable, 'is_pensionable' => $type->is_pensionable, 'is_active' => $type->is_active,
            'is_system' => $type->is_system, 'sort_order' => $type->sort_order,
        ];
    }

    /** @return array<string, mixed> */
    public function scale(PayScale $scale, bool $withSteps = false, bool $figuresLocked = false): array
    {
        // Grades in the order they are published: Roman numerals by value, then alphabetically; steps by number.
        $grades = $withSteps ? $scale->steps->sortBy(fn ($step) => [ScaleGenerator::roman((string) $step->grade) ?? PHP_INT_MAX, (string) $step->grade, (int) $step->step_no])->groupBy('grade')->map(fn ($steps) => $steps->map(fn ($step) => [
            'id' => $step->id, 'step_no' => $step->step_no, 'basic_salary' => MonthlyPayCalculator::money((float) $step->basic_salary),
        ])->values()->all()) : null;

        return [
            'id' => $scale->id,
            'name' => $scale->name,
            'legal_reference' => $scale->legal_reference,
            'notes' => $scale->notes,
            'effective_from' => $scale->effective_from->toDateString(),
            'effective_to' => $scale->effective_to?->toDateString(),
            'status' => $scale->status,
            'is_confirmed' => $scale->is_confirmed,
            'formula' => $scale->formula,
            'figures_locked' => $figuresLocked,
            'steps_count' => $withSteps ? $scale->steps->count() : ($scale->steps_count ?? null),
            // Keyed by grade: [{id, step_no, basic_salary}].
            'grades' => $grades?->all(),
        ];
    }
}
