<?php

declare(strict_types=1);

namespace Modules\Grievance\Application\Services;

use App\Enums\AssignmentStatus;
use App\Enums\HierarchyVersionStatus;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\HierarchyVersion;
use App\Models\Organization;
use App\Models\OrganizationClosurePath;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\Grievance\Contracts\Data\CommitteeType;
use Modules\Grievance\Domain\Enums\GrievanceHandlerType;
use Modules\Grievance\Domain\Enums\GrievanceUnitEndReason;
use Modules\Grievance\Domain\Models\GrievanceCommittee;
use Modules\Grievance\Domain\Models\GrievanceCommitteeMember;
use Modules\Grievance\Domain\Models\GrievanceExternalAuthority;
use Modules\Grievance\Domain\Models\GrievanceHandlerUnit;
use Modules\Grievance\Domain\Models\GrievanceHandlerUnitMember;

/**
 * One place that knows what a grievance handler is (docs/grievance-management.md §5):
 *
 *   committee           a GrievanceCommittee of selected employees
 *   organization_unit   a permanent Team/Directorate — an existing
 *                       OrganizationUnit, never a duplicate master table
 *   external_authority  e.g. the Administrative Tribunal
 *
 * Staff of a unit handler come from HR: employees whose current assignment is
 * in that unit or a unit beneath it. Nothing here widens organization scope.
 */
final class GrievanceHandlerRegistry
{
    /** @var array<string, list<string>> */
    private array $ancestorCache = [];

    public function __construct(private readonly GrievanceSettings $settings) {}

    public function find(GrievanceHandlerType $type, ?string $id): ?Model
    {
        if ($id === null) {
            return null;
        }

        return match ($type) {
            GrievanceHandlerType::Committee => GrievanceCommittee::query()->find($id),
            GrievanceHandlerType::OrganizationUnit => OrganizationUnit::query()->find($id),
            GrievanceHandlerType::ExternalAuthority => GrievanceExternalAuthority::query()->find($id),
            GrievanceHandlerType::Organization => Organization::query()->find($id),
        };
    }

    /**
     * Display data for a handler; safe to send to the complainant.
     *
     * @return array{type: string, id: string|null, name_en: string, name_am: string|null, organization_id: string|null, organization_name_en: string|null, organization_name_am: string|null}
     */
    public function describe(GrievanceHandlerType|string|null $type, ?string $id): array
    {
        $type = is_string($type) ? GrievanceHandlerType::tryFrom($type) : $type;
        $model = $type === null ? null : $this->find($type, $id);
        $organization = $model === null ? null : $this->organizationModelOf($type, $model);
        // ADR 0047: the Bureau Head level is shown as the Bureau Head of its institution,
        // never by the work unit it is anchored on.
        $bureauHead = $type === GrievanceHandlerType::OrganizationUnit && $id !== null && $this->bureauHeadInstitutionOf($id) !== null;

        return [
            'type' => $type?->value ?? '',
            'id' => $id,
            'name_en' => $bureauHead ? (string) __('grievances.handlers.bureau_head', [], 'en') : (string) ($model?->getAttribute('name_en') ?? ''),
            'name_am' => $bureauHead ? (string) __('grievances.handlers.bureau_head', [], 'am') : $model?->getAttribute('name_am'),
            'organization_id' => $organization?->getKey(),
            'organization_name_en' => $organization?->name_en,
            'organization_name_am' => $organization?->name_am,
        ];
    }

    public function organizationIdOf(GrievanceHandlerType $type, ?string $id): ?string
    {
        $model = $this->find($type, $id);

        return $model === null ? null : $this->organizationModelOf($type, $model)?->getKey();
    }

    /**
     * A handler can receive a case: it exists, is active, and — for a
     * grievance committee — is approved and properly composed.
     *
     * @return list<string> problems (translation keys); empty when available
     */
    public function availabilityProblems(GrievanceHandlerType $type, ?string $id): array
    {
        $model = $this->find($type, $id);
        if ($model === null) {
            return ['grievances.errors.handler_missing'];
        }

        return match ($type) {
            GrievanceHandlerType::Committee => $this->committeeProblems($model),
            GrievanceHandlerType::OrganizationUnit => $this->unitProblems($model),
            GrievanceHandlerType::ExternalAuthority => $model->is_active ? [] : ['grievances.errors.handler_inactive'],
            GrievanceHandlerType::Organization => ['grievances.errors.handler_invalid'],
        };
    }

    /**
     * A unit takes cases while it is active. The Bureau Head level (ADR 0047) is one
     * person, so it also needs that person named and still placed in the unit.
     *
     * @return list<string>
     */
    private function unitProblems(Model $unit): array
    {
        if (($unit->status?->value ?? $unit->status) !== 'active') {
            return ['grievances.errors.handler_inactive'];
        }
        if ($this->isDesignatedAs((string) $unit->getKey(), GrievanceHandlerUnit::BUREAU_HEAD)
            && ! in_array('head', $this->designatedStaff((string) $unit->getKey()) ?? [], true)) {
            return ['grievances.errors.bureau_head_not_named'];
        }

        return [];
    }

    /** @return list<string> */
    public function committeeProblems(GrievanceCommittee $committee): array
    {
        $problems = [];
        if (! $committee->isActive() || $committee->approved_at === null && $committee->created_by !== null) {
            $problems[] = 'grievances.errors.committee_not_active';
        }

        $members = $committee->members()->servingOn(now())->get();
        $count = $members->count();
        if ($count < $this->settings->committeeMinMembers()) {
            $problems[] = 'grievances.errors.committee_too_small';
        }
        if ($count > $this->settings->committeeMaxMembers()) {
            $problems[] = 'grievances.errors.committee_too_large';
        }
        if ($members->filter(fn (GrievanceCommitteeMember $m) => $m->roleEnum()->value === 'chairperson')->count() !== 1) {
            $problems[] = 'grievances.errors.committee_needs_one_chair';
        }
        if ($this->settings->committeeRequiresWriter() && $members->filter(fn (GrievanceCommitteeMember $m) => $m->roleEnum()->value === 'writer')->count() !== 1) {
            $problems[] = 'grievances.errors.committee_needs_one_writer';
        }

        return $problems;
    }

    /**
     * Grievance committees are the only committee type the grievance module
     * routes to; EPMS panels are excluded.
     *
     * @return list<string>
     */
    public static function grievanceCommitteeTypes(): array
    {
        return [CommitteeType::Grievance->value, CommitteeType::Tribunal->value];
    }

    /**
     * The employee's current placement: organization and unit (plus its
     * ancestor units, so a Team inside a Directorate belongs to both).
     *
     * @return array{organization_id: string|null, unit_ids: list<string>, position_id: string|null, assignment_id: string|null}
     */
    public function placementOf(?Employee $employee): array
    {
        $empty = ['organization_id' => null, 'unit_ids' => [], 'position_id' => null, 'assignment_id' => null];
        if ($employee === null) {
            return $empty;
        }

        $assignment = $this->currentAssignment($employee);
        if ($assignment === null) {
            return $empty;
        }

        return [
            'organization_id' => $assignment->organization_id,
            'unit_ids' => $assignment->organization_unit_id ? $this->unitWithAncestors($assignment->organization_unit_id) : [],
            'position_id' => $assignment->position_id,
            'assignment_id' => $assignment->getKey(),
        ];
    }

    public function currentAssignment(Employee $employee): ?EmployeeAssignment
    {
        $pointer = $employee->current_assignment_id
            ? EmployeeAssignment::query()->whereKey($employee->current_assignment_id)->first()
            : null;
        if ($pointer !== null && $pointer->is_current && $pointer->assignment_status === AssignmentStatus::Active) {
            return $pointer;
        }

        return EmployeeAssignment::query()
            ->where('employee_id', $employee->getKey())
            ->where('is_current', true)
            ->where('assignment_status', AssignmentStatus::Active->value)
            ->latest('effective_from')
            ->first();
    }

    /** @return list<string> the unit and every unit above it */
    public function unitWithAncestors(string $unitId): array
    {
        if (isset($this->ancestorCache[$unitId])) {
            return $this->ancestorCache[$unitId];
        }

        $ids = [];
        $cursor = $unitId;
        for ($depth = 0; $cursor !== null && $depth < 20 && ! in_array($cursor, $ids, true); $depth++) {
            $ids[] = $cursor;
            $parent = OrganizationUnit::query()->whereKey($cursor)->value('parent_unit_id');
            $cursor = is_string($parent) ? $parent : null;
        }

        return $this->ancestorCache[$unitId] = $ids;
    }

    /**
     * Ancestors of an organization in the published hierarchy (nearest
     * first), including itself — used for "applies to descendants" routes.
     *
     * @return list<string>
     */
    public function organizationWithAncestors(string $organizationId): array
    {
        $versionId = HierarchyVersion::query()->where('status', HierarchyVersionStatus::Published)
            ->latest('effective_from')->latest('created_at')->value('id');

        if ($versionId === null) {
            return [$organizationId];
        }

        $ancestors = OrganizationClosurePath::query()
            ->where('hierarchy_version_id', $versionId)
            ->where('descendant_organization_id', $organizationId)
            ->orderBy('depth')
            ->pluck('ancestor_organization_id')
            ->all();

        return array_values(array_unique([$organizationId, ...$ancestors]));
    }

    /** Users (active, linked to an employee) currently serving on a committee. */
    public function committeeUsers(GrievanceCommittee $committee): array
    {
        $employeeIds = $committee->members()->servingOn(now())->pluck('employee_id')->all();

        return User::query()->whereIn('employee_id', $employeeIds)->where('status', 'active')->get()->all();
    }

    /** @var array<string, array<string, string>|null> */
    private array $designatedStaffCache = [];

    /**
     * ADR 0029: the named staff of a designated Team/Directorate, as
     * employee_id => responsibility. Null when the unit is not an active
     * designation or has no serving member yet: then the HR-placement rule applies.
     * The Bureau Head's office (ADR 0047) never falls back to it: with nobody named
     * it has no staff (an empty list), so the rest of that office handles no case.
     *
     * @return array<string, string>|null
     */
    public function designatedStaff(string $unitId): ?array
    {
        if (array_key_exists($unitId, $this->designatedStaffCache)) {
            return $this->designatedStaffCache[$unitId];
        }
        $designation = GrievanceHandlerUnit::query()->where('organization_unit_id', $unitId)->where('status', 'active')->first();
        // A member who has since moved to another unit or institution, retired or left no
        // longer handles the unit's cases, even before the term is formally ended.
        $staff = $designation === null ? [] : $designation->members()->servingOn(now())->with('employee')->get()
            ->filter(fn (GrievanceHandlerUnitMember $m) => $this->leftPostReason($m, $unitId) === null)
            ->mapWithKeys(fn (GrievanceHandlerUnitMember $m) => [(string) $m->employee_id => (string) $m->responsibility])->all();

        $fallsBack = $staff === [] && $designation?->kind !== GrievanceHandlerUnit::BUREAU_HEAD;

        return $this->designatedStaffCache[$unitId] = $fallsBack ? null : $staff;
    }

    /**
     * Whether an active employee's current assignment is in the unit or a unit beneath it.
     * The Bureau Head level (ADR 0047) belongs to the institution, not to one work unit:
     * there the employee's current assignment only has to be in that institution.
     */
    public function isPlacedIn(Employee $employee, string $unitId): bool
    {
        if (($employee->status?->value ?? $employee->status) !== 'active') {
            return false;
        }
        $placement = $this->placementOf($employee);
        $bureauHeadInstitution = $this->bureauHeadInstitutionOf($unitId);

        return $bureauHeadInstitution !== null
            ? $placement['organization_id'] === $bureauHeadInstitution
            : in_array($unitId, $placement['unit_ids'], true);
    }

    /**
     * Why a named member no longer holds the post the term rests on, or null while
     * they still do. A term lasts as long as the employee stays in the work unit (the
     * institution, for the Bureau Head level) and in the job position held when named.
     */
    public function leftPostReason(GrievanceHandlerUnitMember $member, string $unitId): ?GrievanceUnitEndReason
    {
        $employee = $member->employee;
        if ($employee === null || ($employee->status?->value ?? $employee->status) !== 'active') {
            return GrievanceUnitEndReason::LeftService;
        }
        $placement = $this->placementOf($employee);
        if ($placement['assignment_id'] === null) {
            return GrievanceUnitEndReason::LeftService;
        }
        if (! $this->isPlacedIn($employee, $unitId)) {
            $institution = GrievanceHandlerUnit::query()->where('organization_unit_id', $unitId)->value('organization_id');

            return $institution !== null && $placement['organization_id'] !== (string) $institution
                ? GrievanceUnitEndReason::TransferredOrganization : GrievanceUnitEndReason::TransferredUnit;
        }

        return $member->position_id !== null && $placement['position_id'] !== (string) $member->position_id
            ? GrievanceUnitEndReason::ChangedPosition : null;
    }

    /** The institution whose Bureau Head level is anchored on this unit, if it is one. */
    public function bureauHeadInstitutionOf(string $unitId): ?string
    {
        $organizationId = GrievanceHandlerUnit::query()->where('organization_unit_id', $unitId)
            ->where('kind', GrievanceHandlerUnit::BUREAU_HEAD)->value('organization_id');

        return $organizationId === null ? null : (string) $organizationId;
    }

    /**
     * The last level inside the system — the only handler from which a case may go
     * to the Administrative Court. It is the Bureau Head once that level is
     * designated (ADR 0047); until then the Grievance Directorate (ADR 0030).
     */
    public function isCourtGateway(GrievanceHandlerType|string|null $type, ?string $id): bool
    {
        $type = is_string($type) ? GrievanceHandlerType::tryFrom($type) : $type;

        return $type === GrievanceHandlerType::OrganizationUnit && $id !== null && $this->isDesignatedAs($id, $this->courtGatewayKind());
    }

    /** `bureau_head` or `directorate`: the kind of unit the court is reached from today. */
    public function courtGatewayKind(): string
    {
        $bureauHead = GrievanceHandlerUnit::query()->where('kind', GrievanceHandlerUnit::BUREAU_HEAD)->where('status', 'active')->exists();

        return $bureauHead ? GrievanceHandlerUnit::BUREAU_HEAD : 'directorate';
    }

    /** The message for a move to the court from anywhere else. */
    public function courtGatewayError(): string
    {
        return $this->courtGatewayKind() === GrievanceHandlerUnit::BUREAU_HEAD
            ? 'grievances.errors.court_only_from_bureau_head' : 'grievances.errors.court_only_from_directorate';
    }

    /** Whether the unit is an active designation of that kind. */
    public function isDesignatedAs(string $unitId, string $kind): bool
    {
        return GrievanceHandlerUnit::query()->where('organization_unit_id', $unitId)->where('kind', $kind)->where('status', 'active')->exists();
    }

    /**
     * Units an employee handles as Team/Directorate staff: designated units where
     * they serve (heads only when $headOnly), plus — under the HR-placement
     * fallback — the undesignated units they are placed in or beneath.
     *
     * @return list<string>
     */
    public function handlingUnitIdsOf(?Employee $employee, bool $headOnly = false): array
    {
        if ($employee === null) {
            return [];
        }
        $ids = array_values(array_filter($this->placementOf($employee)['unit_ids'], fn (string $unitId) => $this->designatedStaff($unitId) === null));
        $serving = GrievanceHandlerUnitMember::query()->servingOn(now())->where('employee_id', $employee->getKey())
            ->when($headOnly, fn ($q) => $q->where('responsibility', 'head'))
            ->whereHas('handlerUnit', fn ($q) => $q->where('status', 'active'))
            ->with('handlerUnit:id,organization_unit_id')->get();
        foreach ($serving as $member) {
            // Moved out of the unit or the job position: no longer its staff.
            if ($this->leftPostReason($member->setRelation('employee', $employee), (string) $member->handlerUnit->organization_unit_id) === null) {
                $ids[] = (string) $member->handlerUnit->organization_unit_id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Users who staff a unit and hold a permission — e.g. the officers who
     * assign a Team's cases. A designated unit (ADR 0029) answers with its
     * named members (its head when $headOnly); otherwise users placed in the
     * unit or beneath it.
     *
     * @return list<User>
     */
    public function unitUsersWithPermission(string $unitId, string $permission, bool $headOnly = false): array
    {
        $designated = $this->designatedStaff($unitId);
        if ($designated !== null) {
            $employeeIds = array_keys($headOnly ? array_filter($designated, fn (string $r) => $r === 'head') : $designated);

            return User::query()->whereIn('employee_id', $employeeIds)->where('status', 'active')->get()
                ->filter(fn (User $user) => $user->can($permission))->values()->all();
        }

        $unitIds = OrganizationUnit::query()->whereKey($unitId)->orWhere('parent_unit_id', $unitId)->pluck('id')->all();
        $employeeIds = EmployeeAssignment::query()
            ->whereIn('organization_unit_id', $unitIds)
            ->where('is_current', true)
            ->where('assignment_status', AssignmentStatus::Active->value)
            ->pluck('employee_id')->all();

        return User::query()->whereIn('employee_id', $employeeIds)->where('status', 'active')->get()
            ->filter(fn (User $user) => $user->can($permission))->values()->all();
    }

    private function organizationModelOf(GrievanceHandlerType $type, Model $model): ?Organization
    {
        return match ($type) {
            GrievanceHandlerType::Organization => $model instanceof Organization ? $model : null,
            default => $model->getAttribute('organization_id') ? Organization::query()->find($model->getAttribute('organization_id')) : null,
        };
    }
}
