<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AssignmentStatus;
use App\Enums\AuditEventType;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Position;
use App\Models\User;
use App\Services\OrganizationDesign\JobDescriptionService;
use App\Services\Positions\PositionCapacityService;
use App\Services\Positions\PositionLockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Corrects a placement that was recorded on the wrong position (ADR 0072).
 *
 * A correction is not a move: the employee never worked on the wrong position,
 * so the current assignment is put right where it stands, from its own first
 * day, and no new assignment row is opened. The audit log keeps who corrected
 * it, when, why, and both positions. Everything a real move needs (another
 * institution, a date, a decision) goes through a transfer or the floating
 * pages instead.
 */
class PositionCorrectionService
{
    public function __construct(
        private readonly PositionCapacityService $capacity,
        private readonly PositionLockService $locks,
        private readonly WriteAuditLogAction $audit,
    ) {}

    /** The current placement a correction would change, or null when there is none to correct. */
    public function correctable(Employee $employee): ?EmployeeAssignment
    {
        $current = EmployeeAssignment::query()
            ->where('employee_id', $employee->getKey())
            ->where('is_current', true)
            ->first();

        return $current !== null && $current->assignment_status === AssignmentStatus::Active && $current->position_id !== null
            ? $current
            : null;
    }

    public function correct(Employee $employee, Position $position, string $reason, User $actor): EmployeeAssignment
    {
        return DB::transaction(function () use ($employee, $position, $reason, $actor): EmployeeAssignment {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->getKey());
            $current = EmployeeAssignment::query()
                ->where('employee_id', $employee->getKey())
                ->where('is_current', true)
                ->lockForUpdate()
                ->first();
            if ($current === null || $current->assignment_status !== AssignmentStatus::Active || $current->position_id === null) {
                throw ValidationException::withMessages(['position_id' => __('floating.correction.no_position')]);
            }

            $position = Position::query()->lockForUpdate()->findOrFail($position->getKey());
            if ((string) $position->getKey() === (string) $current->position_id) {
                throw ValidationException::withMessages(['position_id' => __('floating.correction.same_position')]);
            }
            if ((string) $position->organization_id !== (string) $current->organization_id) {
                throw ValidationException::withMessages(['position_id' => __('floating.position_other_institution')]);
            }
            if (! $position->is_active) {
                throw ValidationException::withMessages(['position_id' => __('backbone.assignment_position_inactive')]);
            }
            $refusal = $this->capacity->placementRefusal((string) $position->getKey());
            if ($refusal !== null) {
                throw ValidationException::withMessages(['position_id' => __($refusal)]);
            }

            $before = $current->toArray();
            $wrongPositionId = (string) $current->position_id;
            $wrong = Position::withTrashed()->find($wrongPositionId);

            // The slot held on the wrong position is given back before the right one is taken.
            $this->capacity->releaseOccupancyForAssignment((string) $current->getKey(), 'Position correction', today());

            $day = $current->effective_from?->toDateString() ?? today()->toDateString();
            $current->update([
                'organization_unit_id' => $position->organization_unit_id,
                'position_id' => $position->getKey(),
                'job_description_id' => app(JobDescriptionService::class)->inForceFor($position, $day)?->getKey(),
            ]);

            $this->capacity->recordOccupancyForPlacement($current);
            // The wrong position is vacant again and locks as any vacant approved position; the right one is filled.
            $this->locks->settle($wrongPositionId, $actor);
            $this->locks->relockAfterPlacement((string) $position->getKey(), $actor);

            $this->audit->execute(
                AuditEventType::AssignmentChanged, $actor, $employee, (string) $position->organization_id,
                oldValues: $before, newValues: $current->fresh()->toArray(),
                reason: 'Position corrected from '.($wrong?->job_position_code ?? $wrongPositionId).' to '.$position->job_position_code.': '.$reason,
            );

            return $current;
        });
    }
}
