<?php

declare(strict_types=1);

namespace Modules\Pay\Application\Services;

use App\Models\Employee;
use App\Models\User;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may read or record pay (ADR 0054, decision 8). A permission is never
 * enough on its own: an employee reads their own pay, an HR officer works
 * inside their organization scope. Scope fails closed (ADR 0003).
 */
class PayAccess
{
    public function __construct(private readonly OrganizationScopeService $scope) {}

    public function employeeOf(User $user): ?Employee
    {
        $employee = $user->employee;

        return $employee instanceof Employee ? $employee : null;
    }

    public function isOwn(User $user, Employee $employee): bool
    {
        return $this->employeeOf($user)?->id === $employee->id;
    }

    /** Read an employee's pay as an officer of their institution. */
    public function canView(User $user, Employee $employee): bool
    {
        return $user->can('pay.view_org') && $this->scope->canAccessEmployee($user, $employee);
    }

    /** Open pay lines and allowances for an employee of one's institution. Never for oneself. */
    public function canManage(User $user, Employee $employee): bool
    {
        return $user->can('pay.manage') && $this->scope->canAccessEmployee($user, $employee) && ! $this->isOwn($user, $employee);
    }

    public function inScope(User $user, ?string $organizationId): bool
    {
        return $organizationId !== null && $this->scope->canAccessOrganization($user, $organizationId);
    }

    /** Employees of the institutions in the user's scope. */
    public function constrainEmployees(Builder $query, User $user): Builder
    {
        $ids = $this->scope->employeeIdsInScope($user);
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        return $query;
    }

    /** Pay lines of the institutions in the user's scope. */
    public function constrainRecords(Builder $query, User $user, string $column): Builder
    {
        return $this->scope->applyOrganizationScope($query, $user, $column);
    }
}
