<?php

declare(strict_types=1);

namespace App\Services\Floating;

use App\Actions\Audit\WriteAuditLogAction;
use App\Backbone\Commands\TransferAssignment;
use App\Enums\AssignmentStatus;
use App\Enums\AuditEventType;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeFloatingPeriod;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Services\Integration\Events\TransferEvents;
use App\Services\OrganizationDesign\JobDescriptionService;
use App\Services\OrganizationScope\OrganizationScopeService;
use App\Services\Positions\PositionCapacityService;
use App\Services\Positions\PositionLockService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\IdCards\Contracts\EmployeeCards;
use Modules\Pay\Contracts\PlacementPay;
use Modules\Performance\Contracts\EmployeePerformance;

/**
 * Makes an employee floating and places a floating employee (ADR 0071).
 *
 * Both moves go through the backbone command TransferAssignment, so the
 * assignment history stays whole: floating is an active assignment in the same
 * institution that names no position, and the period row says why. The
 * placement may be on a position of another institution (decisions 11-16).
 */
class FloatingEmployeeService
{
    public function __construct(
        private readonly TransferAssignment $transferAssignment,
        private readonly TransferEvents $transferEvents,
        private readonly PositionCapacityService $capacity,
        private readonly PositionLockService $locks,
        private readonly FloatingPeriods $periods,
        private readonly WriteAuditLogAction $audit,
        private readonly OrganizationScopeService $scope,
    ) {}

    /**
     * @param  array{started_on: string, reason: string, decision_reference?: string|null, decision_date?: string|null, host_organization_unit_id?: string|null, notes?: string|null}  $data
     */
    public function float(Employee $employee, array $data, User $actor): EmployeeFloatingPeriod
    {
        return DB::transaction(function () use ($employee, $data, $actor): EmployeeFloatingPeriod {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->getKey());
            $current = EmployeeAssignment::query()
                ->where('employee_id', $employee->getKey())
                ->where('is_current', true)
                ->lockForUpdate()
                ->first();

            if ($this->periods->openFor((string) $employee->getKey()) !== null) {
                throw ValidationException::withMessages(['employee_ids' => __('floating.already_floating', ['name' => $this->nameOf($employee)])]);
            }
            if ($current === null || $current->assignment_status !== AssignmentStatus::Active || $current->position_id === null) {
                throw ValidationException::withMessages(['employee_ids' => __('floating.no_position_to_leave', ['name' => $this->nameOf($employee)])]);
            }

            $startedOn = Carbon::parse($data['started_on'])->startOfDay();
            if ($startedOn->isFuture()) {
                throw ValidationException::withMessages(['started_on' => __('floating.date_in_future')]);
            }

            $hostUnitId = $this->hostUnit($data['host_organization_unit_id'] ?? null, (string) $current->organization_id)
                ?? ($current->organization_unit_id === null ? null : (string) $current->organization_unit_id);

            $before = $current->toArray();
            $next = $this->transferAssignment->execute(
                $employee,
                $current,
                [
                    'organization_id' => $current->organization_id,
                    'organization_unit_id' => $hostUnitId,
                    'position_id' => null,
                    'hierarchy_version_id' => $current->hierarchy_version_id,
                    'job_description_id' => null,
                ],
                $startedOn,
                closeReason: 'Made floating',
                openReason: 'Floating',
            );
            // The seat is free from the day before; the vacated position locks again (ADR 0055).
            $this->capacity->releaseOccupancyForAssignment((string) $current->getKey(), 'floating', $startedOn->copy()->subDay());
            $this->locks->settle((string) $current->position_id, $actor);
            $this->closePerformance($current, $next, $actor);

            // The position-less assignment has already opened the period (FloatingPeriods::ensureOpenFor);
            // the decision is written onto it.
            $period = $this->periods->ensureOpenFor($next) ?? new EmployeeFloatingPeriod;
            $period->fill([
                'employee_id' => $employee->getKey(),
                'organization_id' => $current->organization_id,
                'host_organization_unit_id' => $hostUnitId,
                'from_assignment_id' => $current->getKey(),
                'from_position_id' => $current->position_id,
                'from_organization_unit_id' => $current->organization_unit_id,
                'floating_assignment_id' => $next->getKey(),
                'reason' => $data['reason'],
                'decision_reference' => $this->text($data['decision_reference'] ?? null),
                'decision_date' => $data['decision_date'] ?? null,
                'started_on' => $startedOn->toDateString(),
                'notes' => $this->text($data['notes'] ?? null),
                'recorded_by' => (int) $actor->getKey(),
            ])->save();

            $this->transferEvents->record($employee, $current, $next, (string) $period->getKey(), 'floating', $startedOn);
            $this->audit->execute(
                AuditEventType::AssignmentChanged, $actor, $employee, (string) $current->organization_id,
                oldValues: $before, newValues: $next->toArray(),
                reason: trim('Made floating ('.$data['reason'].') '.($period->decision_reference ?? '')),
            );

            return $period;
        });
    }

    /**
     * @param  array{effective_date: string, placement_reference?: string|null, notes?: string|null}  $data
     */
    public function place(EmployeeFloatingPeriod $period, Position $position, array $data, User $actor): EmployeeFloatingPeriod
    {
        return DB::transaction(function () use ($period, $position, $data, $actor): EmployeeFloatingPeriod {
            $period = EmployeeFloatingPeriod::query()->lockForUpdate()->findOrFail($period->getKey());
            if (! $period->isOpen()) {
                throw ValidationException::withMessages(['position_id' => __('floating.period_closed')]);
            }

            $employee = Employee::query()->lockForUpdate()->findOrFail($period->employee_id);
            $current = EmployeeAssignment::query()
                ->where('employee_id', $employee->getKey())
                ->where('is_current', true)
                ->lockForUpdate()
                ->first();
            if ($current === null || $current->assignment_status !== AssignmentStatus::Active || $current->position_id !== null) {
                throw ValidationException::withMessages(['position_id' => __('floating.period_closed')]);
            }

            $position = Position::query()->lockForUpdate()->findOrFail($position->getKey());
            // Another institution is allowed (decision 11), but only where the
            // actor holds the same authority: fail closed (ADR 0003).
            $crossesInstitution = (string) $position->organization_id !== (string) $period->organization_id;
            if ($crossesInstitution && ! $this->scope->canExercisePermission($actor, 'employees.float', (string) $position->organization_id)) {
                throw ValidationException::withMessages(['position_id' => __('floating.position_out_of_scope')]);
            }
            $reference = $this->text($data['placement_reference'] ?? null);
            if ($crossesInstitution && $reference === null) {
                throw ValidationException::withMessages(['placement_reference' => __('floating.placement_reference_required')]);
            }
            if (! $position->is_active) {
                throw ValidationException::withMessages(['position_id' => __('backbone.assignment_position_inactive')]);
            }

            $effective = Carbon::parse($data['effective_date'])->startOfDay();
            if ($effective->isFuture()) {
                throw ValidationException::withMessages(['effective_date' => __('floating.date_in_future')]);
            }
            if ($effective->toDateString() <= $period->started_on->toDateString()) {
                throw ValidationException::withMessages(['effective_date' => __('floating.placement_after_start', ['date' => $period->started_on->toDateString()])]);
            }
            $refusal = $this->capacity->placementRefusal((string) $position->getKey(), $effective);
            if ($refusal !== null) {
                throw ValidationException::withMessages(['position_id' => __($refusal)]);
            }

            $before = $current->toArray();
            // Ends the period too (FloatingPeriods::closeFor inside the command).
            $next = $this->transferAssignment->execute(
                $employee,
                $current,
                [
                    'organization_id' => $position->organization_id,
                    'organization_unit_id' => $position->organization_unit_id,
                    'position_id' => $position->getKey(),
                    'hierarchy_version_id' => $current->hierarchy_version_id,
                    'job_description_id' => app(JobDescriptionService::class)->inForceFor($position, $effective->toDateString())?->getKey(),
                ],
                $effective,
                closeReason: 'Placed after floating',
                openReason: 'Placement of a floating employee',
            );
            $this->capacity->recordOccupancyForPlacement($next);

            $outcome = EmployeeFloatingPeriod::PAY_NOT_CHECKED;
            if (config('features.pay') && app()->bound(PlacementPay::class)) {
                $outcome = app(PlacementPay::class)->onPlacement(
                    $employee, $position->grade_level, $effective->toDateString(), $actor,
                    $crossesInstitution ? (string) $position->organization_id : null,
                );
            }
            // The card names the institution: it is flagged for review, as a transfer does.
            if ($crossesInstitution && app()->bound(EmployeeCards::class)) {
                app(EmployeeCards::class)->reviewPrintedDetails((string) $employee->getKey());
            }

            $period->refresh();
            $period->update([
                'pay_outcome' => $outcome,
                'to_organization_id' => $position->organization_id,
                'placement_reference' => $reference,
                'ended_by' => (int) $actor->getKey(),
                'notes' => $this->text($data['notes'] ?? null) ?? $period->notes,
            ]);

            $this->transferEvents->record($employee, $current, $next, (string) $period->getKey(), 'floating_placement', $effective);
            $this->audit->execute(
                AuditEventType::AssignmentChanged, $actor, $employee, (string) $position->organization_id,
                oldValues: $before, newValues: $next->toArray(),
                reason: trim('Floating employee placed on '.$position->job_position_code.' (pay: '.$outcome.') '.($reference ?? '')),
            );
            if ($crossesInstitution) {
                // The institution left keeps its own entry: the employee is no longer on its list.
                $this->audit->execute(
                    AuditEventType::AssignmentChanged, $actor, $employee, (string) $period->organization_id,
                    oldValues: $before, newValues: $next->toArray(),
                    reason: trim('Floating employee placed in another institution on '.$position->job_position_code.' '.($reference ?? '')),
                );
            }

            return $period;
        });
    }

    /** The unit must belong to the employee's institution; anything else is ignored as not given. */
    private function hostUnit(?string $unitId, string $organizationId): ?string
    {
        if ($unitId === null || $unitId === '') {
            return null;
        }
        $unit = OrganizationUnit::query()->whereKey($unitId)->where('organization_id', $organizationId)->first();
        if ($unit === null) {
            throw ValidationException::withMessages(['host_organization_unit_id' => __('floating.host_unit_other_institution')]);
        }

        return (string) $unit->getKey();
    }

    /** Agreements tied to the position left are closed, as a transfer does. */
    private function closePerformance(EmployeeAssignment $old, EmployeeAssignment $new, User $actor): void
    {
        if (app()->bound(EmployeePerformance::class)) {
            app(EmployeePerformance::class)->closeForAssignmentChange($old, $new, $actor);
        }
    }

    private function nameOf(Employee $employee): string
    {
        return trim((string) ($employee->full_name ?: $employee->name_en).' ('.$employee->employee_number.')');
    }

    private function text(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === null || $value === '' ? null : $value;
    }
}
