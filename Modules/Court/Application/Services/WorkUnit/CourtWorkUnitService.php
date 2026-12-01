<?php

declare(strict_types=1);

namespace Modules\Court\Application\Services\WorkUnit;

use App\Models\Employee;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\OrganizationScope\OrganizationScopeService;
use BackedEnum;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Court\Contracts\CourtWorkUnitSeats;
use Modules\Court\Domain\Models\CourtStaffMember;
use Modules\Court\Domain\Models\CourtWorkUnit;
use Modules\Court\Domain\Models\CourtWorkUnitMember;
use Modules\Court\Domain\Models\Team;

/**
 * The court's work unit and its staff (ADR 0049). An existing organization unit
 * is chosen as the court; employees placed in it (or in a unit beneath it) are
 * assigned one of the court's job positions. Nothing is created in the organization
 * structure, and an assignment is ended, never deleted.
 */
final class CourtWorkUnitService
{
    public const PERMISSION = 'court.work-unit.manage';

    public function __construct(
        private readonly CourtWorkUnitPlacement $placement,
        private readonly CourtWorkUnitSeats $seats,
        private readonly OrganizationScopeService $scope,
    ) {}

    /** The work unit in force; when none is, the one last set aside. */
    public function current(): ?CourtWorkUnit
    {
        return CourtWorkUnit::query()->where('status', 'active')->latest('updated_at')->first()
            ?? CourtWorkUnit::query()->latest('updated_at')->first();
    }

    /** Whether the actor may choose a work unit of this institution as the court. */
    public function canDesignateIn(User $actor, string $organizationId): bool
    {
        return $actor->hasRole('Super Admin') || $this->scope->canExercisePermission($actor, self::PERMISSION, $organizationId);
    }

    /**
     * Chooses the organization unit that is the court. The court is one work unit:
     * choosing another sets the earlier one aside and ends the assignments of the
     * staff who are not placed in the new one.
     */
    public function designate(User $actor, string $organizationUnitId): CourtWorkUnit
    {
        $unit = OrganizationUnit::query()->find($organizationUnitId);
        if ($unit === null || $this->value($unit->status) !== 'active') {
            throw ValidationException::withMessages(['organization_unit_id' => __('court::work_unit.errors.unit_not_active')]);
        }
        if (! $this->canDesignateIn($actor, (string) $unit->organization_id)) {
            throw ValidationException::withMessages(['organization_id' => __('court::work_unit.errors.outside_scope')]);
        }

        $designation = DB::transaction(function () use ($actor, $unit): CourtWorkUnit {
            $earlier = CourtWorkUnit::query()->where('organization_unit_id', '!=', $unit->getKey())->where('status', 'active')->lockForUpdate()->get();

            $designation = CourtWorkUnit::query()->firstOrNew(['organization_unit_id' => $unit->getKey()]);
            $designation->fill(['organization_id' => $unit->organization_id, 'status' => 'active']);
            if (! $designation->exists) {
                $designation->created_by = $actor->getKey();
            }
            $designation->save();

            foreach ($earlier as $old) {
                // Staff placed in the new unit keep their responsibility there; the rest end.
                foreach ($old->members()->where('status', 'active')->with('employee')->get() as $member) {
                    if ($this->placement->isPlacedIn($member->employee, (string) $unit->getKey())
                        && ! $designation->members()->where('status', 'active')->where('employee_id', $member->employee_id)->exists()) {
                        $member->forceFill(['work_unit_id' => $designation->getKey()])->save();
                    } else {
                        $this->close($member, 'unit_changed', $actor);
                    }
                }
                $old->forceFill(['status' => 'inactive'])->save();
            }

            return $designation;
        });
        $this->seats->flush();

        return $designation;
    }

    /** Sets the court's work unit aside, or brings it back. Assignments are kept; they give nothing while it is aside. */
    public function setStatus(CourtWorkUnit $designation, string $status): CourtWorkUnit
    {
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages(['status' => __('validation.in', ['attribute' => 'status'])]);
        }
        if ($status === 'active' && CourtWorkUnit::query()->whereKeyNot($designation->getKey())->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['status' => __('court::work_unit.errors.another_active')]);
        }
        $designation->forceFill(['status' => $status])->save();
        $this->seats->flush();

        return $designation;
    }

    /** @param  array{employee_id: string, responsibility: string, effective_from?: string|null}  $data */
    public function assign(CourtWorkUnit $designation, User $actor, array $data): CourtWorkUnitMember
    {
        if (! $designation->isActive()) {
            throw ValidationException::withMessages(['employee_id' => __('court::work_unit.errors.unit_set_aside')]);
        }
        $responsibility = $this->responsibility($data['responsibility']);
        $from = filled($data['effective_from'] ?? null) ? Carbon::parse((string) $data['effective_from'])->startOfDay() : now()->startOfDay();

        $member = DB::transaction(function () use ($designation, $actor, $data, $responsibility, $from): CourtWorkUnitMember {
            CourtWorkUnit::query()->whereKey($designation->getKey())->lockForUpdate()->first();

            $employee = Employee::query()->find($data['employee_id']);
            if (! $this->placement->isActive($employee)) {
                throw ValidationException::withMessages(['employee_id' => __('court::work_unit.errors.employee_not_active')]);
            }
            // Nobody gives themselves a court responsibility.
            if ($actor->employee_id !== null && (string) $actor->employee_id === (string) $employee->getKey()) {
                throw ValidationException::withMessages(['employee_id' => __('court::work_unit.errors.own_assignment')]);
            }
            // The court's staff are the work unit's own: placed in it or in a unit beneath it.
            if (! $this->placement->isPlacedIn($employee, (string) $designation->organization_unit_id)) {
                throw ValidationException::withMessages(['employee_id' => __('court::work_unit.errors.outside_unit')]);
            }
            $this->endAssignmentsOfThoseWhoLeft($designation);
            if ($designation->members()->where('status', 'active')->where('employee_id', $employee->getKey())->exists()) {
                throw ValidationException::withMessages(['employee_id' => __('court::work_unit.errors.already_assigned')]);
            }
            $this->assertSingle($designation, $responsibility, null);

            return $designation->members()->create([
                'employee_id' => $employee->getKey(),
                'responsibility' => $responsibility,
                'effective_from' => $from->toDateString(),
                'status' => 'active',
                'assigned_by' => $actor->getKey(),
            ]);
        });
        $this->seats->flush();
        $this->provisionCourtRecord($member);

        return $member;
    }

    public function changeResponsibility(CourtWorkUnitMember $member, User $actor, string $responsibility): CourtWorkUnitMember
    {
        $responsibility = $this->responsibility($responsibility);
        if ($member->status !== 'active') {
            throw ValidationException::withMessages(['responsibility' => __('court::work_unit.errors.assignment_ended')]);
        }
        if ($actor->employee_id !== null && (string) $actor->employee_id === (string) $member->employee_id) {
            throw ValidationException::withMessages(['responsibility' => __('court::work_unit.errors.own_assignment')]);
        }

        DB::transaction(function () use ($member, $responsibility): void {
            $designation = CourtWorkUnit::query()->whereKey($member->work_unit_id)->lockForUpdate()->firstOrFail();
            $this->assertSingle($designation, $responsibility, $member);
            $member->forceFill(['responsibility' => $responsibility])->save();
        });
        $this->seats->flush();

        return $member;
    }

    /** Ends an assignment today. The row stays as history. */
    public function end(CourtWorkUnitMember $member, User $actor): CourtWorkUnitMember
    {
        if ($member->status === 'active') {
            $this->close($member, 'ended_by_court', $actor);
            $this->seats->flush();
        }

        return $member;
    }

    /**
     * Nobody ends these by hand when staff move: an assignment whose employee has
     * left the service or the work unit is closed here. Returns how many were closed.
     */
    public function endAssignmentsOfThoseWhoLeft(CourtWorkUnit $designation): int
    {
        $closed = 0;
        foreach ($designation->members()->where('status', 'active')->with('employee')->get() as $member) {
            $reason = $this->placement->leftReason($member->employee, (string) $designation->organization_unit_id);
            if ($reason !== null) {
                $this->close($member, $reason, null);
                $closed++;
            }
        }
        if ($closed > 0) {
            $this->seats->flush();
        }

        return $closed;
    }

    /**
     * The court's staff today, by court record: the accounts of the employees assigned
     * in the work unit in force, each with its position. Teams are formed from these
     * and from nobody else. An account made after its employee was assigned gets its
     * court record here.
     *
     * @return array<int, string> court_staff.id => position
     */
    public function staffPositions(): array
    {
        $designation = CourtWorkUnit::query()->where('status', 'active')->latest('updated_at')->first();
        if ($designation === null) {
            return [];
        }
        $this->endAssignmentsOfThoseWhoLeft($designation);

        $byEmployee = $designation->members()->servingOn(now())->pluck('responsibility', 'employee_id');
        if ($byEmployee->isEmpty()) {
            return [];
        }

        $positions = [];
        foreach (User::query()->whereIn('employee_id', $byEmployee->keys())->orderBy('id')->get() as $account) {
            $positions[(int) CourtStaffMember::provision($account)->getKey()] = (string) $byEmployee[$account->employee_id];
        }

        return $positions;
    }

    /**
     * What still keeps the court's work unit from being ready, as translation keys.
     *
     * @return list<string>
     */
    public function problems(CourtWorkUnit $designation): array
    {
        if (! $designation->isActive()) {
            return ['court::work_unit.problems.set_aside'];
        }
        $held = $designation->members()->servingOn(now())->pluck('responsibility');
        $problems = [];
        if (! $held->contains('presiding_judge')) {
            $problems[] = 'court::work_unit.problems.no_president';
        }
        // A bench is a chair and two judges; the presiding judge sits when a chair is missing.
        if ($held->filter(fn ($r): bool => in_array($r, CourtWorkUnitMember::JUDGES, true))->count() < 3) {
            $problems[] = 'court::work_unit.problems.few_judges';
        }
        if (! $held->contains('registrar') && ! $held->contains('bench_service_lead')) {
            $problems[] = 'court::work_unit.problems.no_registrar';
        }

        return $problems;
    }

    private function close(CourtWorkUnitMember $member, string $reason, ?User $actor): void
    {
        $member->forceFill([
            'status' => 'ended',
            'effective_to' => now()->toDateString(),
            'end_reason' => $reason,
            'ended_by' => $actor?->getKey(),
        ])->save();
        $this->leaveTeams((string) $member->employee_id);
    }

    /** Teams are formed from the court's staff: whoever stops being staff leaves their team, and leads none. */
    private function leaveTeams(string $employeeId): void
    {
        $courtIds = User::query()->where('employee_id', $employeeId)->pluck('id');
        if ($courtIds->isEmpty()) {
            return;
        }
        DB::table('court_team_user')->whereIn('user_id', $courtIds)->delete();
        Team::query()->whereIn('team_leader_id', $courtIds)->update(['team_leader_id' => null]);
    }

    private function responsibility(string $value): string
    {
        if (! isset(CourtWorkUnitMember::POSITIONS[$value])) {
            throw ValidationException::withMessages(['responsibility' => __('validation.in', ['attribute' => 'responsibility'])]);
        }

        return $value;
    }

    private function assertSingle(CourtWorkUnit $designation, string $responsibility, ?CourtWorkUnitMember $except): void
    {
        if (! in_array($responsibility, CourtWorkUnitMember::SINGLE_RESPONSIBILITIES, true)) {
            return;
        }
        $taken = $designation->members()->where('status', 'active')->where('responsibility', $responsibility)
            ->when($except, fn ($q) => $q->whereKeyNot($except->getKey()))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['responsibility' => __('court::work_unit.errors.president_taken')]);
        }
    }

    /**
     * The court lists its staff from their court records (teams, case and panel
     * pickers), which are otherwise made on the first visit: make it now, so the
     * newly assigned can be picked at once. An employee without an account gets
     * theirs when the account exists and they first open the court.
     */
    private function provisionCourtRecord(CourtWorkUnitMember $member): void
    {
        $account = User::query()->where('employee_id', $member->employee_id)->orderBy('id')->first();
        if ($account !== null) {
            CourtStaffMember::provision($account);
        }
    }

    private function value(mixed $status): string
    {
        return $status instanceof BackedEnum ? (string) $status->value : (string) $status;
    }
}
