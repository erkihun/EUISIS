<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Application\Services;

use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Database\Eloquent\Builder;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileStatus;
use Modules\PersonnelFiles\Domain\Models\PersonnelFile;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileDocument;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileMovement;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileSetting;

/**
 * Who may see and change which personnel file (ADR 0059).
 *
 * A permission is never enough on its own. The custodian (the institution
 * holding the paper) changes the file, inside the user's organization scope,
 * which fails closed (ADR 0003). The institution the employee serves now may
 * read it too. view_all reads every file of the city: the central unit.
 * Nobody keeps their own file, and a file in transit is read only.
 *
 * The central unit's powers (view_all and archive.manage) belong to the staff
 * of the central work unit only (owner, 2026-12-07): a user whose employee
 * record is assigned now to that unit, or to a unit under it, in the central
 * institution. Without the unit chosen, or without that assignment, nobody
 * holds them (fails closed). Keeping the central institution's own active
 * files is ordinary custody and is not limited to the unit.
 */
class PersonnelFileAccess
{
    private ?PersonnelFileSetting $settings = null;

    /** @var array<int, bool> central-unit staff, by user id, for the request */
    private array $centralStaff = [];

    /** @var array<int, string>|null the central unit and the units under it */
    private ?array $centralUnitIds = null;

    public function __construct(private readonly OrganizationScopeService $scope) {}

    /** The settings row with the rules, read once per request. */
    public function settings(): PersonnelFileSetting
    {
        return $this->settings ??= PersonnelFileSetting::current();
    }

    public function centralOrganizationId(): ?string
    {
        $value = $this->settings()->central_organization_id;

        return $value === null ? null : (string) $value;
    }

    public function forgetSettings(): void
    {
        $this->settings = null;
        $this->centralStaff = [];
        $this->centralUnitIds = null;
    }

    /**
     * Works in the central records and archive unit: the user's employee
     * serves now in the central institution, in the chosen unit or one under it.
     */
    public function isCentralStaff(User $user): bool
    {
        return $this->centralStaff[$user->id] ??= $this->resolveCentralStaff($user);
    }

    /** The central unit's powers: the permission, held by a member of the central unit. */
    public function hasCentralPower(User $user, string $permission): bool
    {
        return $user->can($permission) && $this->isCentralStaff($user);
    }

    /**
     * A document of a confidential type opens only for those who keep the
     * file (its records staff) and the central unit; others see that it exists.
     */
    public function canOpenDocument(User $user, PersonnelFile $file, PersonnelFileDocument $document): bool
    {
        if (! $this->canView($user, $file)) {
            return false;
        }
        $confidential = (bool) $document->type?->is_confidential;

        return ! $confidential || $this->seesAll($user)
            || ($user->can('personnel_files.manage') && $this->inScope($user, (string) $file->custodian_organization_id) && ! $this->isOwnFile($user, $file));
    }

    public function inScope(User $user, ?string $organizationId): bool
    {
        return $organizationId !== null && $this->scope->canAccessOrganization($user, $organizationId);
    }

    public function seesAll(User $user): bool
    {
        return $this->hasCentralPower($user, 'personnel_files.view_all');
    }

    public function isOwnFile(User $user, PersonnelFile $file): bool
    {
        return $file->employee_id !== null && $user->employee_id !== null && (string) $user->employee_id === (string) $file->employee_id;
    }

    /** The institution an employee serves now, or null when they have no current assignment. */
    public function currentOrganizationOf(?Employee $employee): ?string
    {
        $organization = $employee?->currentAssignment?->organization_id;

        return $organization === null ? null : (string) $organization;
    }

    public function canView(User $user, PersonnelFile $file): bool
    {
        if ($this->seesAll($user)) {
            return true;
        }
        if (! $user->can('personnel_files.view')) {
            return false;
        }

        return $this->inScope($user, (string) $file->custodian_organization_id)
            || $this->inScope($user, $this->currentOrganizationOf($file->employee))
            || $this->inScope($user, $this->openMovementDestination($file));
    }

    /** Add, replace and remove documents; change the note. Only the custodian, never on a file in transit. */
    public function canEdit(User $user, PersonnelFile $file): bool
    {
        return $this->keepsCustody($user, $file) && $file->openMovement() === null;
    }

    /** Send the active file to the institution the employee serves now. */
    public function canSend(User $user, PersonnelFile $file): bool
    {
        return $file->isActive() && $this->canEdit($user, $file);
    }

    /** Close the file: the employee has separated, or an archive-only holder. */
    public function canClose(User $user, PersonnelFile $file): bool
    {
        return $file->isActive() && $this->canEdit($user, $file);
    }

    /** Record the shelf location: the custodian, or the central unit for the files it holds. */
    public function canLocate(User $user, PersonnelFile $file): bool
    {
        return $this->canEdit($user, $file)
            || ($this->hasCentralPower($user, 'personnel_files.archive.manage') && (string) $file->custodian_organization_id === $this->centralOrganizationId()
                && $this->inScope($user, $this->centralOrganizationId()) && ! $this->isOwnFile($user, $file));
    }

    public function canReceive(User $user, PersonnelFileMovement $movement): bool
    {
        if ($movement->status !== PersonnelFileStatus::IN_TRANSIT || ! $this->inScope($user, (string) $movement->to_organization_id)) {
            return false;
        }
        $allowed = $movement->kind === PersonnelFileStatus::MOVEMENT_ARCHIVE
            ? $this->hasCentralPower($user, 'personnel_files.archive.manage')
            : $user->can('personnel_files.manage');

        return $allowed && ! $this->isOwnFile($user, $movement->file);
    }

    public function canCancel(User $user, PersonnelFileMovement $movement): bool
    {
        return $movement->status === PersonnelFileStatus::IN_TRANSIT
            && $user->can('personnel_files.manage')
            && $this->inScope($user, (string) $movement->from_organization_id)
            && ! $this->isOwnFile($user, $movement->file);
    }

    /** Open a file for an employee who has none: their institution must be in scope. */
    public function canOpenFor(User $user, Employee $employee): bool
    {
        return $user->can('personnel_files.manage')
            && $this->inScope($user, $this->currentOrganizationOf($employee) ?? $this->lastOrganizationOf($employee))
            && ! ($user->employee_id !== null && (string) $user->employee_id === (string) $employee->id);
    }

    public function canRegisterArchive(User $user): bool
    {
        return $this->hasCentralPower($user, 'personnel_files.archive.manage') && $this->inScope($user, $this->centralOrganizationId());
    }

    /** The institution of the employee's last assignment (for those who left with no current one). */
    public function lastOrganizationOf(Employee $employee): ?string
    {
        $last = EmployeeAssignment::query()->where('employee_id', $employee->id)
            ->orderByDesc('effective_from')->orderByDesc('created_at')->value('organization_id');

        return $last === null ? null : (string) $last;
    }

    /** Files the user may see: kept in scope, of employees serving in scope, or on their way into scope. */
    public function constrainFiles(Builder $query, User $user): Builder
    {
        if ($this->seesAll($user)) {
            return $query;
        }
        if (! $user->can('personnel_files.view')) {
            return $query->whereRaw('1 = 0');
        }
        if ($this->scope->isUnrestricted($user)) {
            return $query;
        }
        $allowed = $this->scope->allowedOrganizationIds($user);

        return $query->where(function (Builder $where) use ($allowed): void {
            $where->whereIn('personnel_files.custodian_organization_id', $allowed)
                ->orWhereIn('personnel_files.employee_id', Employee::query()->select('employees.id')
                    ->whereIn('employees.current_assignment_id', EmployeeAssignment::query()->select('id')->whereIn('organization_id', $allowed)))
                ->orWhereIn('personnel_files.id', PersonnelFileMovement::query()->select('personnel_file_id')
                    ->where('status', PersonnelFileStatus::IN_TRANSIT)->whereIn('to_organization_id', $allowed));
        });
    }

    /** Movements the user may see: from or to an institution in scope (all of them with view_all). */
    public function constrainMovements(Builder $query, User $user): Builder
    {
        if ($this->seesAll($user) || $this->scope->isUnrestricted($user)) {
            return $query;
        }
        $allowed = $this->scope->allowedOrganizationIds($user);

        return $query->where(fn (Builder $where) => $where->whereIn('personnel_file_movements.from_organization_id', $allowed)
            ->orWhereIn('personnel_file_movements.to_organization_id', $allowed));
    }

    /** Employees whose institution (current, or last for those who left) is in the user's scope. */
    public function constrainEmployees(Builder $query, User $user): Builder
    {
        if ($this->scope->isUnrestricted($user)) {
            return $query;
        }
        $allowed = $this->scope->allowedOrganizationIds($user);

        return $query->where(function (Builder $where) use ($allowed): void {
            $where->whereIn('employees.current_assignment_id', EmployeeAssignment::query()->select('id')->whereIn('organization_id', $allowed))
                ->orWhere(function (Builder $left) use ($allowed): void {
                    $left->whereNull('employees.current_assignment_id')
                        ->whereIn('employees.id', EmployeeAssignment::query()->select('employee_id')->whereIn('organization_id', $allowed));
                });
        });
    }

    /** @return array<int, string>|null the institutions in scope; null means every institution */
    public function scopedOrganizationIds(User $user): ?array
    {
        return $this->scope->isUnrestricted($user) ? null : array_values(array_map('strval', $this->scope->allowedOrganizationIds($user)));
    }

    private function resolveCentralStaff(User $user): bool
    {
        $central = $this->centralOrganizationId();
        $unit = $this->settings()->central_unit_id;
        if ($central === null || $unit === null || $user->employee_id === null) {
            return false;
        }
        $assignment = EmployeeAssignment::query()
            ->whereKey(Employee::query()->whereKey($user->employee_id)->value('current_assignment_id'))
            ->first(['id', 'organization_id', 'organization_unit_id']);
        if ($assignment === null || (string) $assignment->organization_id !== $central || $assignment->organization_unit_id === null) {
            return false;
        }

        return in_array((string) $assignment->organization_unit_id, $this->centralUnitIds(), true);
    }

    /** @return array<int, string> the central unit and every unit under it (in the central institution) */
    private function centralUnitIds(): array
    {
        if ($this->centralUnitIds !== null) {
            return $this->centralUnitIds;
        }
        $unit = $this->settings()->central_unit_id;
        if ($unit === null) {
            return $this->centralUnitIds = [];
        }
        $ids = [(string) $unit];
        $frontier = $ids;
        // Walk down level by level; the depth guard stops a broken parent loop.
        for ($depth = 0; $frontier !== [] && $depth < 20; $depth++) {
            $frontier = OrganizationUnit::query()->whereIn('parent_unit_id', $frontier)
                ->where('organization_id', $this->centralOrganizationId())
                ->pluck('id')->map(fn ($id): string => (string) $id)->diff($ids)->values()->all();
            $ids = [...$ids, ...$frontier];
        }

        return $this->centralUnitIds = $ids;
    }

    private function keepsCustody(User $user, PersonnelFile $file): bool
    {
        return $user->can('personnel_files.manage')
            && $this->inScope($user, (string) $file->custodian_organization_id)
            && ! $this->isOwnFile($user, $file);
    }

    private function openMovementDestination(PersonnelFile $file): ?string
    {
        $to = $file->openMovement()?->to_organization_id;

        return $to === null ? null : (string) $to;
    }
}
