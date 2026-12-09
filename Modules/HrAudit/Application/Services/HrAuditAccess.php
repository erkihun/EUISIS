<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Services;

use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Database\Eloquent\Builder;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditEngagement;
use Modules\HrAudit\Domain\Models\HrAuditEngagementMember;
use Modules\HrAudit\Domain\Models\HrAuditFinding;
use Modules\HrAudit\Domain\Models\HrAuditSetting;

/**
 * Who may see and do what in the human resource audit (ADR 0070).
 *
 * Two sides, never mixed:
 *
 *  - The audit side. Its powers (view, conduct, manage) belong only to the
 *    staff of the audit work unit: a user whose employee record is placed
 *    now in the unit chosen in the settings, or in a unit under it. The
 *    permission alone opens nothing, and with no unit chosen nobody holds
 *    the powers (fails closed). Working on one audit also needs a seat on
 *    its team, or the head's power.
 *
 *  - The institution side. It reads and answers the findings issued to the
 *    institutions in the user's organization scope (ADR 0003, fails closed).
 *    It never sees a draft, a checklist, a sample or an observation.
 *
 * Nobody handles a finding about themselves, and an auditor on the team of
 * an audit never answers it for the institution.
 */
class HrAuditAccess
{
    private ?HrAuditSetting $settings = null;

    /** @var array<int, bool> audit-unit staff, by user id, for the request */
    private array $auditStaff = [];

    /** @var array<int, string>|null the audit unit and the units under it */
    private ?array $auditUnitIds = null;

    /** @var array<string, bool> team seats, by "engagement:user", for the request */
    private array $seats = [];

    public function __construct(private readonly OrganizationScopeService $scope) {}

    /** The settings row, read once per request. */
    public function settings(): HrAuditSetting
    {
        return $this->settings ??= HrAuditSetting::current();
    }

    public function forgetSettings(): void
    {
        $this->settings = null;
        $this->auditStaff = [];
        $this->auditUnitIds = null;
        $this->seats = [];
    }

    public function unitChosen(): bool
    {
        return $this->settings()->audit_organization_id !== null && $this->settings()->audit_unit_id !== null;
    }

    /** Works in the audit unit: the user's employee is placed now in it, or in a unit under it. */
    public function isAuditStaff(User $user): bool
    {
        return $this->auditStaff[$user->id] ??= $this->resolveAuditStaff($user);
    }

    /** A power of the audit side: the permission, held by a member of the audit unit. */
    public function auditPower(User $user, string $permission): bool
    {
        return $user->can($permission) && $this->isAuditStaff($user);
    }

    /** Reads the audit side: plans, audits, working papers, drafts, observations. */
    public function seesAuditWork(User $user): bool
    {
        return $this->auditPower($user, 'hr_audit.view');
    }

    public function canConduct(User $user): bool
    {
        return $this->auditPower($user, 'hr_audit.conduct');
    }

    public function canManage(User $user): bool
    {
        return $this->auditPower($user, 'hr_audit.manage');
    }

    /** Holds an audit permission but is not placed in the audit unit: the powers are off for this user. */
    public function auditRoleIdle(User $user): bool
    {
        return ($user->can('hr_audit.view') || $user->can('hr_audit.conduct') || $user->can('hr_audit.manage')) && ! $this->isAuditStaff($user);
    }

    public function isTeamMember(User $user, HrAuditEngagement $engagement): bool
    {
        return $this->seats[$engagement->id.':'.$user->id] ??= HrAuditEngagementMember::query()
            ->where('engagement_id', $engagement->id)->where('user_id', $user->id)->exists();
    }

    public function isTeamLead(User $user, HrAuditEngagement $engagement): bool
    {
        return HrAuditEngagementMember::query()->where('engagement_id', $engagement->id)
            ->where('user_id', $user->id)->where('is_lead', true)->exists();
    }

    /** Fill the checklist, review the sample, write findings, follow them up: the team, or the head. */
    public function canWorkOn(User $user, HrAuditEngagement $engagement): bool
    {
        return $this->canManage($user) || ($this->canConduct($user) && $this->isTeamMember($user, $engagement));
    }

    /** Start the fieldwork, issue the findings: the team's lead, or the head. */
    public function canLead(User $user, HrAuditEngagement $engagement): bool
    {
        return $this->canManage($user) || ($this->canConduct($user) && $this->isTeamLead($user, $engagement));
    }

    public function inScope(User $user, ?string $organizationId): bool
    {
        return $organizationId !== null && $this->scope->canAccessOrganization($user, $organizationId);
    }

    /** The finding is about this user's own employee record. */
    public function isSubject(User $user, HrAuditFinding $finding): bool
    {
        return $finding->employee_id !== null && $user->employee_id !== null && (string) $user->employee_id === (string) $finding->employee_id;
    }

    /** The institution's reading of a finding: issued or later, and the institution in scope. */
    public function institutionSees(User $user, HrAuditFinding $finding): bool
    {
        return $user->can('hr_audit.findings.view')
            && in_array($finding->status, HrAuditStatus::FINDING_VISIBLE_TO_INSTITUTION, true)
            && $this->inScope($user, (string) $finding->organization_id);
    }

    public function canViewFinding(User $user, HrAuditFinding $finding): bool
    {
        return $this->seesAuditWork($user) || $this->institutionSees($user, $finding);
    }

    /** Write or change a draft, review an answer, confirm a correction, withdraw. */
    public function canAuditFinding(User $user, HrAuditFinding $finding): bool
    {
        return $finding->engagement !== null && $this->canWorkOn($user, $finding->engagement) && ! $this->isSubject($user, $finding);
    }

    /** Answer for the institution: never the subject, never an auditor of that audit. */
    public function canRespond(User $user, HrAuditFinding $finding): bool
    {
        return $user->can('hr_audit.findings.respond')
            && in_array($finding->status, HrAuditStatus::FINDING_VISIBLE_TO_INSTITUTION, true)
            && $this->inScope($user, (string) $finding->organization_id)
            && ! $this->isSubject($user, $finding)
            && ! ($finding->engagement !== null && $this->isTeamMember($user, $finding->engagement));
    }

    /** Opens the findings list at all, on either side. */
    public function canListFindings(User $user): bool
    {
        return $this->seesAuditWork($user) || $user->can('hr_audit.findings.view');
    }

    /**
     * Findings the user may see: all of them for the audit side; for the
     * institution side the issued ones of the institutions in scope.
     */
    public function constrainFindings(Builder $query, User $user): Builder
    {
        if ($this->seesAuditWork($user)) {
            return $query;
        }
        if (! $user->can('hr_audit.findings.view')) {
            return $query->whereRaw('1 = 0');
        }
        $query->whereIn('hr_audit_findings.status', HrAuditStatus::FINDING_VISIBLE_TO_INSTITUTION);
        if ($this->scope->isUnrestricted($user)) {
            return $query;
        }

        return $query->whereIn('hr_audit_findings.organization_id', $this->scope->allowedOrganizationIds($user));
    }

    /**
     * The staff of the audit unit who may sit on a team: active users whose
     * employee is placed now in the unit or under it. Whether each one holds
     * the conduct permission is checked when the team is saved.
     *
     * @return Builder<User>
     */
    public function auditStaffUsers(): Builder
    {
        $units = $this->auditUnitIds();

        return User::query()->where('users.status', 'active')->whereNotNull('users.employee_id')
            ->whereIn('users.employee_id', Employee::query()->select('employees.id')
                ->whereIn('employees.current_assignment_id', EmployeeAssignment::query()->select('id')
                    ->where('organization_id', $this->settings()->audit_organization_id)
                    ->whereIn('organization_unit_id', $units === [] ? ['00000000-0000-0000-0000-000000000000'] : $units)));
    }

    /** An employee of the audited institution: serving there now, or having served there. */
    public function employeeBelongsTo(string $employeeId, string $organizationId): bool
    {
        return EmployeeAssignment::query()->where('employee_id', $employeeId)->where('organization_id', $organizationId)->exists();
    }

    private function resolveAuditStaff(User $user): bool
    {
        $organization = $this->settings()->audit_organization_id;
        $unit = $this->settings()->audit_unit_id;
        if ($organization === null || $unit === null || $user->employee_id === null) {
            return false;
        }
        $assignment = EmployeeAssignment::query()
            ->whereKey(Employee::query()->whereKey($user->employee_id)->value('current_assignment_id'))
            ->first(['id', 'organization_id', 'organization_unit_id']);
        if ($assignment === null || (string) $assignment->organization_id !== (string) $organization || $assignment->organization_unit_id === null) {
            return false;
        }

        return in_array((string) $assignment->organization_unit_id, $this->auditUnitIds(), true);
    }

    /** @return array<int, string> the audit unit and every unit under it (in the same institution) */
    private function auditUnitIds(): array
    {
        if ($this->auditUnitIds !== null) {
            return $this->auditUnitIds;
        }
        $unit = $this->settings()->audit_unit_id;
        if ($unit === null) {
            return $this->auditUnitIds = [];
        }
        $ids = [(string) $unit];
        $frontier = $ids;
        // Walk down level by level; the depth guard stops a broken parent loop.
        for ($depth = 0; $frontier !== [] && $depth < 20; $depth++) {
            $frontier = OrganizationUnit::query()->whereIn('parent_unit_id', $frontier)
                ->where('organization_id', $this->settings()->audit_organization_id)
                ->pluck('id')->map(fn ($id): string => (string) $id)->diff($ids)->values()->all();
            $ids = [...$ids, ...$frontier];
        }

        return $this->auditUnitIds = $ids;
    }
}
