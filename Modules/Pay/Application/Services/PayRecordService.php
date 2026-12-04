<?php

declare(strict_types=1);

namespace Modules\Pay\Application\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Pay\Domain\Models\EmployeeAllowance;
use Modules\Pay\Domain\Models\EmployeePayRecord;
use Modules\Pay\Domain\Models\PayAllowanceType;
use Modules\Pay\Domain\Models\PayScale;
use Modules\Pay\Domain\Models\PayScaleStep;

/**
 * Opens pay lines and allowances (ADR 0054, decisions 4 and 5). A new line
 * closes the one before it the day before; a line may start in the future;
 * nothing is ever edited in place, so the history stays whole.
 */
class PayRecordService
{
    /**
     * @param  array{effective_from: string, reason: string, notes?: string|null, pay_scale_step_id?: string|null, grade?: string|null, step_no?: int|null, basic_salary?: string|float|null, organization_id?: string|null}  $data
     */
    public function openLine(Employee $employee, array $data, User $user): EmployeePayRecord
    {
        $from = Carbon::parse($data['effective_from'])->toDateString();
        $organizationId = $this->payerOf($employee, $data['organization_id'] ?? null);

        $attributes = [
            'employee_id' => $employee->id,
            'organization_id' => $organizationId,
            'employee_assignment_id' => $employee->current_assignment_id,
            'effective_from' => $from,
            'effective_to' => null,
            'reason' => $data['reason'],
            'notes' => $data['notes'] ?? null,
            'recorded_by' => (int) $user->getKey(),
            'currency' => 'ETB',
        ];

        $stepId = $data['pay_scale_step_id'] ?? null;
        if ($stepId !== null && $stepId !== '') {
            $step = PayScaleStep::query()->with('scale')->find($stepId);
            if (! $step instanceof PayScaleStep || $step->scale?->status !== PayScale::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['pay_scale_step_id' => __('pay::messages.errors.scale_not_active')]);
            }
            $attributes += ['pay_scale_id' => $step->pay_scale_id, 'pay_scale_step_id' => $step->id, 'grade' => $step->grade, 'step_no' => $step->step_no, 'basic_salary' => $step->basic_salary];
        } else {
            if (! is_numeric($data['basic_salary'] ?? null)) {
                throw ValidationException::withMessages(['basic_salary' => __('pay::messages.errors.basic_required')]);
            }
            $attributes += [
                'pay_scale_id' => null, 'pay_scale_step_id' => null,
                'grade' => ($data['grade'] ?? null) !== '' ? ($data['grade'] ?? null) : null,
                'step_no' => isset($data['step_no']) && $data['step_no'] !== '' ? (int) $data['step_no'] : null,
                'basic_salary' => round((float) $data['basic_salary'], 2),
            ];
        }

        return DB::transaction(function () use ($employee, $from, $attributes): EmployeePayRecord {
            $later = EmployeePayRecord::query()->where('employee_id', $employee->id)->whereDate('effective_from', '>=', $from)->exists();
            if ($later) {
                throw ValidationException::withMessages(['effective_from' => __('pay::messages.errors.line_after')]);
            }
            // The line in force on that day ends the day before.
            EmployeePayRecord::query()->where('employee_id', $employee->id)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
                ->update(['effective_to' => Carbon::parse($from)->subDay()->toDateString()]);

            return EmployeePayRecord::query()->create($attributes);
        });
    }

    /**
     * @param  array{allowance_type_id: string, effective_from: string, amount?: string|float|null, percent?: string|float|null, notes?: string|null, organization_id?: string|null}  $data
     */
    public function addAllowance(Employee $employee, array $data, User $user): EmployeeAllowance
    {
        $type = PayAllowanceType::query()->active()->find($data['allowance_type_id']);
        if (! $type instanceof PayAllowanceType) {
            throw ValidationException::withMessages(['allowance_type_id' => __('pay::messages.errors.type_unavailable')]);
        }
        $from = Carbon::parse($data['effective_from'])->toDateString();
        $organizationId = $this->payerOf($employee, $data['organization_id'] ?? null);

        $amount = null;
        $percent = null;
        if ($type->isPercent()) {
            $percent = is_numeric($data['percent'] ?? null) ? round((float) $data['percent'], 2) : $type->default_percent;
            if ($percent === null) {
                throw ValidationException::withMessages(['percent' => __('pay::messages.errors.figure_required')]);
            }
        } else {
            $amount = is_numeric($data['amount'] ?? null) ? round((float) $data['amount'], 2) : $type->default_amount;
            if ($amount === null) {
                throw ValidationException::withMessages(['amount' => __('pay::messages.errors.figure_required')]);
            }
        }

        return DB::transaction(function () use ($employee, $type, $from, $organizationId, $amount, $percent, $data, $user): EmployeeAllowance {
            $later = EmployeeAllowance::query()->where('employee_id', $employee->id)->where('allowance_type_id', $type->id)
                ->whereDate('effective_from', '>=', $from)->exists();
            if ($later) {
                throw ValidationException::withMessages(['effective_from' => __('pay::messages.errors.allowance_after')]);
            }
            // The same allowance in force on that day ends the day before: one figure per type at a time.
            EmployeeAllowance::query()->where('employee_id', $employee->id)->where('allowance_type_id', $type->id)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
                ->update(['effective_to' => Carbon::parse($from)->subDay()->toDateString()]);

            return EmployeeAllowance::query()->create([
                'employee_id' => $employee->id,
                'organization_id' => $organizationId,
                'allowance_type_id' => $type->id,
                'amount' => $amount,
                'percent' => $percent,
                'effective_from' => $from,
                'effective_to' => null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => (int) $user->getKey(),
            ]);
        });
    }

    public function endAllowance(EmployeeAllowance $allowance, string $endsOn): EmployeeAllowance
    {
        $ends = Carbon::parse($endsOn)->toDateString();
        if ($ends < $allowance->effective_from->toDateString()) {
            throw ValidationException::withMessages(['effective_to' => __('pay::messages.errors.ends_before_start')]);
        }
        $allowance->forceFill(['effective_to' => $ends])->save();

        return $allowance->refresh();
    }

    /** The institution that pays: the one given, else the employee's current one. */
    private function payerOf(Employee $employee, ?string $organizationId): string
    {
        $employee->loadMissing('currentAssignment');
        $payer = $organizationId !== null && $organizationId !== '' ? $organizationId : $employee->currentAssignment?->organization_id;
        if ($payer === null) {
            throw ValidationException::withMessages(['effective_from' => __('pay::messages.errors.no_assignment')]);
        }

        return (string) $payer;
    }
}
