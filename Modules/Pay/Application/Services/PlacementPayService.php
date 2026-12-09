<?php

declare(strict_types=1);

namespace Modules\Pay\Application\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Pay\Contracts\EmployeePayLookup;
use Modules\Pay\Contracts\PlacementPay;
use Modules\Pay\Domain\Enums\PayRecordReason;
use Modules\Pay\Domain\Models\EmployeeAllowance;
use Modules\Pay\Domain\Models\EmployeePayRecord;
use Modules\Pay\Domain\Models\PayScale;
use Modules\Pay\Domain\Models\PayScaleStep;

/**
 * Pay on the placement of a floating employee (ADR 0071, decision 7).
 *
 * A grade is higher than another when it starts on a higher salary in the
 * scale in force, so the rule does not depend on how grades are named. On a
 * higher grade the employee moves to its lowest step that pays more than the
 * current salary; otherwise nothing is written and the pay line protects the
 * salary.
 */
final class PlacementPayService implements PlacementPay
{
    public function __construct(private readonly EmployeePayLookup $lookup, private readonly PayRecordService $records) {}

    public function onPlacement(Employee $employee, ?string $positionGrade, string $date, User $actor, ?string $payerOrganizationId = null): string
    {
        $outcome = $this->decide($employee, $positionGrade, $date, $actor, $payerOrganizationId);
        if ($payerOrganizationId !== null && $payerOrganizationId !== '') {
            $this->moveToPayer($employee, $date, $actor, $payerOrganizationId, carryLine: $outcome !== self::RAISED);
        }

        return $outcome;
    }

    /**
     * The receiving institution pays from the day of placement. A salary that
     * was kept moves on a new line with the same grade, step and figure; the
     * allowance lines of the institution left end the day before.
     */
    private function moveToPayer(Employee $employee, string $date, User $actor, string $payerOrganizationId, bool $carryLine): void
    {
        $dayBefore = Carbon::parse($date)->subDay()->toDateString();
        EmployeeAllowance::query()
            ->where('employee_id', $employee->getKey())
            ->where('organization_id', '!=', $payerOrganizationId)
            ->whereDate('effective_from', '<=', $dayBefore)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>', $dayBefore))
            ->update(['effective_to' => $dayBefore]);

        if (! $carryLine) {
            return;
        }
        $line = EmployeePayRecord::query()->where('employee_id', $employee->getKey())->covering($date)->orderByDesc('effective_from')->first();
        if (! $line instanceof EmployeePayRecord || (string) $line->organization_id === $payerOrganizationId) {
            return;
        }
        $stepActive = $line->pay_scale_step_id !== null
            && PayScaleStep::query()->whereKey($line->pay_scale_step_id)->whereHas('scale', fn ($q) => $q->where('status', PayScale::STATUS_ACTIVE))->exists();
        try {
            $this->records->openLine($employee, [
                'effective_from' => $date,
                'reason' => PayRecordReason::Other->value,
                'notes' => __('pay::messages.placement_other_institution'),
                'organization_id' => $payerOrganizationId,
                ...($stepActive
                    ? ['pay_scale_step_id' => (string) $line->pay_scale_step_id]
                    : ['grade' => $line->grade, 'step_no' => $line->step_no, 'basic_salary' => $line->basic_salary]),
            ], $actor);
        } catch (ValidationException) {
            // A line already starts on or after the day: it stands, nothing is overwritten.
        }
    }

    private function decide(Employee $employee, ?string $positionGrade, string $date, User $actor, ?string $payerOrganizationId): string
    {
        $figure = $this->lookup->basicSalaryOn((string) $employee->getKey(), $date);
        if ($figure === null || $positionGrade === null || $positionGrade === '') {
            return self::NOT_CHECKED;
        }

        $scale = PayScale::query()->active()->orderByDesc('effective_from')->first();
        if (! $scale instanceof PayScale) {
            return self::NOT_CHECKED;
        }
        $steps = PayScaleStep::query()->where('pay_scale_id', $scale->id)->where('grade', $positionGrade)->orderBy('basic_salary')->get();
        if ($steps->isEmpty()) {
            return self::NOT_CHECKED;
        }

        $current = (float) $figure->basicSalary;
        $currentGradeStart = $figure->grade === null || $figure->grade === ''
            ? null
            : PayScaleStep::query()->where('pay_scale_id', $scale->id)->where('grade', $figure->grade)->min('basic_salary');
        $positionStart = (float) $steps->first()->basic_salary;
        $isHigher = $positionStart > ($currentGradeStart === null ? $current : (float) $currentGradeStart);
        if (! $isHigher) {
            return self::KEPT;
        }

        $step = $steps->first(fn (PayScaleStep $step): bool => (float) $step->basic_salary > $current);
        if (! $step instanceof PayScaleStep) {
            // Already paid above the ceiling of the higher grade: the salary is kept.
            return self::KEPT;
        }

        try {
            $this->records->openLine($employee, [
                'effective_from' => $date,
                'reason' => PayRecordReason::Promotion->value,
                'notes' => __('pay::messages.placement_after_floating'),
                'pay_scale_step_id' => (string) $step->id,
                'organization_id' => $payerOrganizationId,
            ], $actor);
        } catch (ValidationException) {
            // A line already starts on or after the day: it stands, nothing is overwritten.
            return self::KEPT;
        }

        return self::RAISED;
    }
}
