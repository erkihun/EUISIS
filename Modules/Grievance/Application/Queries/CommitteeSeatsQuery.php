<?php

declare(strict_types=1);

namespace Modules\Grievance\Application\Queries;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Grievance\Contracts\CommitteeSeats;
use Modules\Grievance\Contracts\Data\CommitteeType;
use Modules\Grievance\Contracts\Data\GrievanceCommitteeRole;
use Modules\Grievance\Contracts\Data\GrievanceRoles;
use Modules\Grievance\Domain\Enums\GrievanceHandlerType;
use Modules\Grievance\Domain\Models\GrievanceCaseStage;
use Modules\Grievance\Domain\Models\GrievanceCommitteeMember;
use Modules\Grievance\Domain\Models\GrievanceStageMember;
use WeakMap;

/**
 * Committee seats of employees (ADR 0043). Bound as a singleton: the gate asks
 * for a user's permissions on every check, so they are worked out once per
 * User object (a new object each request) and forgotten after any membership
 * change made in this process.
 */
final class CommitteeSeatsQuery implements CommitteeSeats
{
    /**
     * Never derived from a seat: the staff dashboard shows organization-wide
     * figures, which a committee seat is no reason to see.
     */
    private const NEVER_DERIVED = ['dashboard.view'];

    /** @var array<string, array<string, list<string>>> committee type => role|'*' => permissions */
    private array $grants;

    /** @var WeakMap<User, list<string>> */
    private WeakMap $resolved;

    public function __construct()
    {
        // A grievance committee seat gives the work of the matching committee role.
        $this->grants = [
            CommitteeType::Grievance->value => [
                GrievanceCommitteeRole::Chairperson->value => GrievanceRoles::COMMITTEE_CHAIR_PERMISSIONS,
                GrievanceCommitteeRole::Writer->value => GrievanceRoles::COMMITTEE_WRITER_PERMISSIONS,
                GrievanceCommitteeRole::Member->value => GrievanceRoles::COMMITTEE_MEMBER_PERMISSIONS,
            ],
        ];
        $this->resolved = new WeakMap;
    }

    public function grantForType(CommitteeType $type, array $permissionsByRole): void
    {
        $this->grants[$type->value] = $permissionsByRole;
        $this->flush();
    }

    public function permissionsFor(User $user): array
    {
        if ($user->employee_id === null || ($user->status ?? 'active') !== 'active') {
            return [];
        }
        if (isset($this->resolved[$user])) {
            return $this->resolved[$user];
        }

        $permissions = [];
        foreach ($this->servingSeats((string) $user->employee_id)->get() as $seat) {
            $type = $seat->committee?->committee_type;
            $byRole = $this->grants[$type instanceof CommitteeType ? $type->value : (string) $type] ?? [];
            $permissions = [...$permissions, ...($byRole[$seat->roleEnum()->value] ?? $byRole['*'] ?? [])];
        }

        return $this->resolved[$user] = array_values(array_diff(array_unique($permissions), self::NEVER_DERIVED));
    }

    public function membershipsOf(string $employeeId, int $limit = 50): array
    {
        return GrievanceCommitteeMember::query()
            ->where('employee_id', $employeeId)
            ->whereHas('committee')
            ->with(['committee.organization'])
            ->orderByDesc('effective_from')
            ->limit($limit)
            ->get()
            ->map(function (GrievanceCommitteeMember $m): array {
                $committee = $m->committee;
                $type = $committee->committee_type;

                return [
                    'id' => (string) $m->getKey(),
                    'committee_id' => (string) $committee->getKey(),
                    'committee_name_en' => (string) $committee->name_en,
                    'committee_name_am' => $committee->name_am,
                    'committee_type' => $type instanceof CommitteeType ? $type->value : (string) $type,
                    'committee_status' => (string) $committee->status,
                    'organization_name_en' => $committee->organization?->name_en,
                    'organization_name_am' => $committee->organization?->name_am,
                    'role' => $m->roleEnum()->value,
                    'selection_source' => $m->selection_source,
                    'term_number' => $m->term_number !== null ? (int) $m->term_number : null,
                    'effective_from' => $m->effective_from?->toDateString(),
                    'effective_to' => $m->effective_to?->toDateString(),
                    'appointment_reference' => $m->appointment_reference,
                    'approved_at' => $committee->approved_at?->toIso8601String(),
                    'serving' => $m->isActive() && $committee->isActive(),
                    // The seat itself is current (the committee may still await approval).
                    'seat_active' => $m->isActive(),
                    'end_reason' => $m->end_reason,
                ];
            })
            // Serving seats first; inside each group the newest term first (the query order).
            ->sortBy(fn (array $row): int => $row['serving'] ? 0 : 1)
            ->values()
            ->all();
    }

    public function openGrievanceCasesOf(User $user, int $limit = 50): array
    {
        if ($user->employee_id === null) {
            return [];
        }
        $employeeId = (string) $user->employee_id;

        return GrievanceStageMember::query()
            ->eligible()
            ->where('employee_id', $employeeId)
            ->whereHas('stage', fn (Builder $stage) => $stage->open()
                ->where('handler_type', GrievanceHandlerType::Committee->value)
                // The complainant and the person complained about never handle the case.
                ->whereHas('grievance', fn (Builder $g) => $g
                    ->where(fn (Builder $q) => $q->whereNull('employee_id')->orWhere('employee_id', '!=', $employeeId))
                    ->where(fn (Builder $q) => $q->whereNull('respondent_employee_id')->orWhere('respondent_employee_id', '!=', $employeeId))))
            ->with(['stage.grievance', 'stage.committee'])
            ->limit($limit)
            ->get()
            ->map(function (GrievanceStageMember $seat): array {
                /** @var GrievanceCaseStage $stage */
                $stage = $seat->stage;
                $grievance = $stage->grievance;
                $role = $seat->role instanceof GrievanceCommitteeRole ? $seat->role->value : (string) $seat->role;

                return [
                    'id' => (string) $grievance->getKey(),
                    'reference_number' => (string) $grievance->reference_number,
                    'status' => $grievance->status?->value,
                    'committee_id' => $stage->committee_id !== null ? (string) $stage->committee_id : null,
                    'committee_name_en' => $stage->committee?->name_en,
                    'committee_name_am' => $stage->committee?->name_am,
                    'role' => $role === 'secretary' ? GrievanceCommitteeRole::Writer->value : $role,
                    'received_at' => $stage->received_at?->toIso8601String(),
                    'due_at' => $stage->due_at?->toIso8601String(),
                ];
            })
            ->sortBy(fn (array $row): string => $row['due_at'] ?? '9999')
            ->values()
            ->all();
    }

    public function flush(): void
    {
        $this->resolved = new WeakMap;
    }

    /** @return Builder<GrievanceCommitteeMember> */
    private function servingSeats(string $employeeId): Builder
    {
        return GrievanceCommitteeMember::query()
            ->where('employee_id', $employeeId)
            ->servingOn(now())
            ->whereHas('committee', fn (Builder $c) => $c->where('status', 'active')
                ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', now()->toDateString())))
            ->with('committee:id,committee_type,status,effective_to');
    }
}
