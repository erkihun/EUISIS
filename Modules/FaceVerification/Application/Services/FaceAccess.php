<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Services;

use App\Models\Employee;
use App\Models\User;
use App\Services\OrganizationScope\OrganizationScopeService;

/**
 * Who may do what (ADR 0063). A permission is never enough alone: officers act
 * inside their organization scope and never on their own record (they use My
 * Portal like everyone else); the settings are for unrestricted
 * administrators only.
 */
class FaceAccess
{
    public function __construct(private readonly OrganizationScopeService $scope) {}

    public function employeeOf(User $user): ?Employee
    {
        $employee = $user->employee;

        return $employee instanceof Employee ? $employee : null;
    }

    public function organizationOf(Employee $employee): ?string
    {
        $employee->loadMissing('currentAssignment');

        return $employee->currentAssignment?->organization_id;
    }

    public function inScope(User $user, ?string $organizationId): bool
    {
        return $organizationId !== null && $this->scope->canAccessOrganization($user, $organizationId);
    }

    /** @return list<string>|null null for every institution, [] for none */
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

    public function canSeeEmployee(User $user, Employee $employee): bool
    {
        return ($user->can('face-verification.view') || $user->can('face-verification.enroll'))
            && $this->inScope($user, $this->organizationOf($employee));
    }

    public function canEnroll(User $user, Employee $employee): bool
    {
        return $user->can('face-verification.enroll')
            && $this->employeeOf($user)?->id !== $employee->id
            && $this->inScope($user, $this->organizationOf($employee));
    }

    public function canManageSettings(User $user): bool
    {
        return $user->can('face-verification.settings.manage') && $this->scope->isUnrestricted($user);
    }
}
