<?php

declare(strict_types=1);

namespace Modules\Grievance\Contracts;

use App\Models\User;
use Modules\Grievance\Contracts\Data\CommitteeType;

/**
 * An employee's seats on committees (ADR 0043): what they are a member of,
 * and the working rights a serving seat on an active committee gives them.
 *
 * A seat makes the member ELIGIBLE for the committee role's work, the same
 * as holding the matching system role; every case still needs the member's
 * own seat on that case's panel (GrievanceCaseAccessService,
 * DisciplinaryCaseAccess). Nothing here widens organization scope.
 */
interface CommitteeSeats
{
    /**
     * Permissions the user's serving seats give them, for the gate.
     *
     * @return list<string>
     */
    public function permissionsFor(User $user): array;

    /**
     * Another module states what a seat on its committee type allows
     * (Discipline: its committee member permissions), by committee role.
     *
     * @param  array<string, list<string>>  $permissionsByRole  role value (chairperson, writer, member) or '*' => permissions
     */
    public function grantForType(CommitteeType $type, array $permissionsByRole): void;

    /**
     * The employee's memberships, serving first, then past terms (newest first).
     *
     * @return list<array{id: string, committee_id: string, committee_name_en: string, committee_name_am: ?string, committee_type: string, committee_status: string, organization_name_en: ?string, organization_name_am: ?string, role: string, selection_source: ?string, term_number: ?int, effective_from: ?string, effective_to: ?string, appointment_reference: ?string, approved_at: ?string, serving: bool, seat_active: bool, end_reason: ?string}>
     */
    public function membershipsOf(string $employeeId, int $limit = 50): array;

    /**
     * Open grievance cases now before a committee panel the user sits on.
     *
     * @return list<array{id: string, reference_number: string, status: ?string, committee_id: ?string, committee_name_en: ?string, committee_name_am: ?string, role: string, received_at: ?string, due_at: ?string}>
     */
    public function openGrievanceCasesOf(User $user, int $limit = 50): array;

    /** Forget what was worked out for this process (after a membership change). */
    public function flush(): void;
}
