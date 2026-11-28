<?php

declare(strict_types=1);

namespace App\Console\Commands\Access;

use App\Models\Employee;
use App\Models\User;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;

/**
 * Says why an account may or may not open and change one employee record.
 *
 * A 403 on the employee edit page has three possible causes (the role, the
 * `employees.manage` permission, the organization scope) and none of them is
 * visible from the browser. This prints each one for a given account and
 * employee, on the server where the refusal happened. It reads only; it
 * prints no personal data beyond the employee number.
 */
class ExplainEmployeeAccess extends Command
{
    protected $signature = 'access:explain-employee {email : E-mail address of the account} {employee : Employee id (from the page address) or employee number}';

    protected $description = 'Explain why an account can or cannot view and edit one employee';

    public function handle(OrganizationScopeService $scope): int
    {
        $user = User::query()->where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();
        if ($user === null) {
            $this->error('No account has this e-mail address.');

            return self::FAILURE;
        }

        $key = trim((string) $this->argument('employee'));
        $employee = Employee::query()->whereKey($key)->orWhere('employee_number', $key)->first();
        if ($employee === null) {
            $this->error('No employee has this id or employee number (a deleted record is not found either).');

            return self::FAILURE;
        }

        $assignment = $employee->currentAssignment;
        $organizationId = $assignment?->organization_id;
        $scopes = $user->organizationScopes()->active()->pluck('organization_id')->filter()->map(fn ($id): string => (string) $id)->all();

        $this->table(['Check', 'Result'], [
            ['Account status', (string) ($user->status?->value ?? $user->status)],
            ['Roles', $user->getRoleNames()->implode(', ') ?: '(none)'],
            ['Is Super Admin (role named exactly "Super Admin")', $user->hasRole('Super Admin') ? 'yes' : 'no'],
            ['Holds employees.view', $user->can('employees.view') ? 'yes' : 'no'],
            ['Holds employees.manage (needed to edit)', $user->can('employees.manage') ? 'yes' : 'no'],
            ['City-wide reach', $scope->isUnrestricted($user) ? 'yes' : 'no'],
            ['Active scope records', $scopes === [] ? '(none)' : implode(', ', $scopes)],
            ['Employee number', (string) $employee->employee_number],
            ['Employee current organization', $organizationId === null ? '(no current placement)' : (string) $organizationId],
            ['Employee organization inside the account scope', $scope->canAccessEmployee($user, $employee) ? 'yes' : 'no'],
            ['May view', Gate::forUser($user)->allows('view', $employee) ? 'yes' : 'NO'],
            ['May edit', Gate::forUser($user)->allows('update', $employee) ? 'yes' : 'NO'],
        ]);

        return self::SUCCESS;
    }
}
