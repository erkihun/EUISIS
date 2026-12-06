<?php

declare(strict_types=1);

namespace Modules\Attendance\Application\Services;

use App\Models\Employee;
use App\Models\User;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Database\Eloquent\Builder;
use Modules\Attendance\Domain\Models\AttendanceCorrection;
use Modules\Attendance\Domain\Models\AttendanceDevice;
use Modules\DailyWork\Contracts\DailyWorkReviewers;
use Modules\DailyWork\Contracts\Data\DailyActivityCoverage;

/**
 * Who may see and do what with attendance (ADR 0062).
 *
 * A permission is never enough on its own: an employee reads their own days;
 * a supervisor the people their reviewer coverage names; an officer the
 * institutions in their organization scope, which fails closed (ADR 0003).
 * Nobody decides or records a correction of their own day.
 */
class AttendanceAccess
{
    private ?DailyActivityCoverage $coverage = null;

    private ?int $coverageUserId = null;

    public function __construct(
        private readonly OrganizationScopeService $scope,
        private readonly DailyWorkReviewers $reviewers,
    ) {}

    public function employeeOf(User $user): ?Employee
    {
        $employee = $user->employee;

        return $employee instanceof Employee ? $employee : null;
    }

    public function isSelf(User $user, string $employeeId): bool
    {
        return $this->employeeOf($user)?->id === $employeeId;
    }

    public function inScope(User $user, ?string $organizationId): bool
    {
        return $organizationId !== null && $this->scope->canAccessOrganization($user, $organizationId);
    }

    public function canSeeOthers(User $user): bool
    {
        return $user->can('attendance.view_org') || $user->can('attendance.view_team');
    }

    /** The placements the user supervises (reviewer coverage), without their own. */
    public function teamCoverage(User $user): DailyActivityCoverage
    {
        if ($this->coverageUserId !== (int) $user->getKey()) {
            $this->coverage = $user->can('attendance.view_team') ? $this->reviewers->coverage($user) : DailyActivityCoverage::none();
            $this->coverageUserId = (int) $user->getKey();
        }

        return $this->coverage ?? DailyActivityCoverage::none();
    }

    /** Whether the user may see the attendance of an employee placed in this institution and unit. */
    public function canSee(User $user, string $employeeId, ?string $organizationId, ?string $unitId): bool
    {
        if ($this->isSelf($user, $employeeId)) {
            return $user->can('attendance.view_own');
        }
        if ($user->can('attendance.view_org') && $this->inScope($user, $organizationId)) {
            return true;
        }
        $team = $this->teamCoverage($user);
        if ($team->excludeEmployeeId === $employeeId) {
            return false;
        }

        return $team->all
            || ($organizationId !== null && in_array($organizationId, $team->organizationIds, true))
            || ($unitId !== null && in_array($unitId, $team->unitIds, true))
            || in_array($employeeId, $team->employeeIds, true);
    }

    /**
     * Constrain a query over a table with organization_id, organization_unit_id
     * and employee_id columns (days, corrections) to what the user may see of
     * other people. Fails closed: no permission, no rows.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrain(Builder $query, User $user): Builder
    {
        $org = $user->can('attendance.view_org');
        $team = $this->teamCoverage($user);

        if (! $org && $team->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }
        if ($org && $this->scope->isUnrestricted($user)) {
            return $query;
        }

        return $query->where(function (Builder $visible) use ($user, $org, $team, $query): void {
            $visible->whereRaw('1 = 0');
            if ($org) {
                $allowed = $this->scope->allowedOrganizationIds($user);
                if ($allowed !== []) {
                    $visible->orWhereIn($query->qualifyColumn('organization_id'), $allowed);
                }
            }
            if (! $team->isEmpty()) {
                $visible->orWhere(fn (Builder $covered) => $team->apply($covered));
            }
        });
    }

    /** Organization ids the user may administer for a permission; null means every institution. @return list<string>|null */
    public function organizationsFor(User $user, string $permission): ?array
    {
        if (! $user->can($permission)) {
            return [];
        }
        if ($this->scope->isUnrestricted($user)) {
            return null;
        }

        return array_values(array_map('strval', $this->scope->allowedOrganizationIds($user)));
    }

    /** The rules are the city's: only a settings manager with city-wide scope changes them (ADR 0062). */
    public function canManageSettings(User $user): bool
    {
        return $user->can('attendance.settings.manage') && $this->scope->isUnrestricted($user);
    }

    public function canManageDevice(User $user, AttendanceDevice $device): bool
    {
        return $user->can('attendance.devices.manage') && $this->inScope($user, $device->organization_id);
    }

    /** HR records a correction for an employee of an institution in scope; never for themselves. */
    public function canRecordFor(User $user, string $employeeId, ?string $organizationId): bool
    {
        return $user->can('attendance.manage') && $this->inScope($user, $organizationId) && ! $this->isSelf($user, $employeeId);
    }

    public function canDecide(User $user, AttendanceCorrection $correction): bool
    {
        if (! $correction->isPending() || $this->isSelf($user, $correction->employee_id) || (int) $correction->requested_by === (int) $user->getKey()) {
            return false;
        }
        if ($correction->route === AttendanceCorrection::ROUTE_SUPERVISOR
            && (int) $correction->supervisor_user_id === (int) $user->getKey()
            && $user->can('attendance.approve_correction')) {
            return true;
        }

        // HR decides what was sent to HR, and may step in for an absent supervisor.
        return $user->can('attendance.manage') && $this->inScope($user, $correction->organization_id);
    }

    public function canSeeCorrection(User $user, AttendanceCorrection $correction): bool
    {
        return $this->canSee($user, $correction->employee_id, $correction->organization_id, $correction->organization_unit_id)
            || ((int) $correction->supervisor_user_id === (int) $user->getKey() && $user->can('attendance.approve_correction'));
    }
}
