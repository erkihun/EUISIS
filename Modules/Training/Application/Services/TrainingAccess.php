<?php

declare(strict_types=1);

namespace Modules\Training\Application\Services;

use App\Models\Employee;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Database\Eloquent\Builder;
use Modules\Training\Domain\Models\TrainingNeed;

/**
 * Who may see and do what with training (ADR 0069).
 *
 * The training unit (training.manage) works city-wide: it reads the needs of
 * every institution, because collecting them is its duty. An institution's HR
 * officer (training.needs.manage) works only inside their organization scope,
 * which fails closed (ADR 0003). An employee reads their own trainings.
 */
class TrainingAccess
{
    public function __construct(private readonly OrganizationScopeService $scope) {}

    public function employeeOf(User $user): ?Employee
    {
        $employee = $user->employee;

        return $employee instanceof Employee ? $employee : null;
    }

    public function canManage(User $user): bool
    {
        return $user->can('training.manage');
    }

    public function inScope(User $user, ?string $organizationId): bool
    {
        return $organizationId !== null && $this->scope->canAccessOrganization($user, $organizationId);
    }

    /** The institution's needs and nominees: the HR officer inside their scope. */
    public function canManageNeedsOf(User $user, ?string $organizationId): bool
    {
        return $user->can('training.needs.manage') && $this->inScope($user, $organizationId);
    }

    public function canSeeNeed(User $user, TrainingNeed $need): bool
    {
        return $this->canManage($user) || $this->canManageNeedsOf($user, $need->organization_id);
    }

    /** Sessions are listed for the training unit and for the HR officers who nominate. */
    public function canSeeSessions(User $user): bool
    {
        return $this->canManage($user) || $user->can('training.needs.manage');
    }

    /** Organization ids the user may act for under a permission; null means every institution. @return list<string>|null */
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

    /** The institutions whose figures the user may read; null means every institution. @return list<string>|null */
    public function reportOrganizations(User $user): ?array
    {
        if (! $user->can('training.reports.view')) {
            return [];
        }

        return $this->canManage($user) ? null : $this->organizationsFor($user, 'training.reports.view');
    }

    /**
     * The institutions an HR officer enters needs for, as options of a list.
     *
     * @return list<array{id: string, name_en: string|null, name_am: string|null}>
     */
    public function needOrganizations(User $user): array
    {
        $allowed = $this->organizationsFor($user, 'training.needs.manage');
        if ($allowed === []) {
            return [];
        }

        return Organization::query()
            ->when($allowed !== null, fn (Builder $q) => $q->whereIn('id', $allowed))
            ->orderBy('name_am')->orderBy('id')->get(['id', 'name_en', 'name_am'])
            ->map(fn (Organization $org): array => ['id' => (string) $org->id, 'name_en' => $org->name_en, 'name_am' => $org->name_am])->values()->all();
    }
}
