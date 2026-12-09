<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Models\UserOrganizationScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\HrAudit\Application\Notifications\HrAuditNotification;
use Modules\HrAudit\Application\Rules\AuditRule;
use Modules\HrAudit\Application\Rules\PastRetirementAgeRule;
use Modules\HrAudit\Application\Services\FollowUpService;
use Modules\HrAudit\Application\Services\HrAuditAccess;
use Modules\HrAudit\Application\Services\ObservationService;
use Modules\HrAudit\Contracts\Data\HrAuditRoles;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditAttachment;
use Modules\HrAudit\Domain\Models\HrAuditChecklistItem;
use Modules\HrAudit\Domain\Models\HrAuditEngagement;
use Modules\HrAudit\Domain\Models\HrAuditFinding;
use Modules\HrAudit\Domain\Models\HrAuditFindingEvent;
use Modules\HrAudit\Domain\Models\HrAuditObservation;
use Modules\HrAudit\Domain\Models\HrAuditPlan;
use Modules\HrAudit\Domain\Models\HrAuditSample;
use Modules\HrAudit\Domain\Models\HrAuditSetting;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Human resource audit (ADR 0070, Modules/HrAudit/README.md)
|--------------------------------------------------------------------------
|
| The Civil Service Bureau has an Audit directorate (with a team under it)
| and an HR directorate. The Health and Education bureaus are audited. The
| head and two auditors are placed in the audit unit; an "outsider" holds the
| auditor role but is placed in the Bureau's HR directorate.
*/

/** @param array<int, string> $permissions */
function haUser(string $role, array $permissions, ?Organization $scope, ?string $employeeId = null): User
{
    $roleModel = Role::findOrCreate($role, 'web');
    foreach ($permissions as $permission) {
        $roleModel->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $user = User::factory()->create(['status' => 'active', 'employee_id' => $employeeId]);
    $user->assignRole($roleModel);
    if ($scope !== null) {
        UserOrganizationScope::query()->create(['user_id' => $user->id, 'organization_id' => $scope->id, 'scope_type' => 'self', 'is_active' => true]);
    }
    $user->forgetCachedPermissions();

    return $user->fresh();
}

function haEmployee(string $number, Organization $org, string $unitId, array $attributes = []): Employee
{
    $employee = Employee::query()->create([
        'employee_number' => $number, 'first_name' => $number, 'last_name' => 'Employee', 'full_name' => "{$number} ሠራተኛ", 'name_en' => "{$number} Employee",
        'email' => strtolower($number).'@ha.test', 'status' => 'active', 'gender' => 'female', 'date_of_birth' => '1990-01-01',
        'service_start_date' => '2018-01-01', ...$attributes,
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $org->id, 'organization_unit_id' => $unitId,
        'assignment_status' => 'active', 'effective_from' => '2018-01-01', 'is_current' => true,
    ]);
    $employee->forceFill(['current_assignment_id' => $assignment->id])->save();

    return $employee->fresh();
}

function haPdf(string $name = 'evidence.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n".bin2hex(random_bytes(64))."\n%%EOF");
}

/** An audit of Health in field work, led by auditor one. */
function haFieldwork(): HrAuditEngagement
{
    $t = test();
    $t->actingAs($t->head)->post(route('hr-audit.engagements.store'), [
        'organization_id' => $t->health->id, 'type' => HrAuditStatus::TYPE_SPECIAL, 'title' => 'Health records audit',
        'areas' => ['records', 'placement'], 'period_from' => '2025-01-01', 'period_to' => '2025-12-31',
        'planned_start' => '2026-01-10', 'planned_end' => '2026-01-20', 'special_reason' => 'Requested by the bureau head',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $engagement = HrAuditEngagement::query()->orderByDesc('number')->firstOrFail();
    $t->actingAs($t->head)->post(route('hr-audit.engagements.team', $engagement), [
        'members' => [$t->auditor->id, $t->auditorTwo->id], 'lead_id' => $t->auditor->id,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $t->actingAs($t->auditor)->post(route('hr-audit.engagements.start', $engagement), [
        'notice_reference' => 'AUD/001/2018', 'notified_on' => now('Africa/Addis_Ababa')->subDay()->toDateString(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    return $engagement->fresh();
}

/** @param array<string, mixed> $overrides */
function haDraft(HrAuditEngagement $engagement, array $overrides = [], ?User $by = null): HrAuditFinding
{
    test()->actingAs($by ?? test()->auditor)->post(route('hr-audit.findings.store', $engagement), [
        'area' => 'records', 'severity' => HrAuditStatus::SEVERITY_HIGH, 'title' => 'Appointment letters missing',
        'condition' => 'Three files hold no appointment letter.', 'recommendation' => 'Complete the files.', ...$overrides,
    ])->assertRedirect()->assertSessionHasNoErrors();

    return HrAuditFinding::query()->where('engagement_id', $engagement->id)->latest('number')->firstOrFail();
}

/** Records every check and reports the audit, issuing its drafts. */
function haReport(HrAuditEngagement $engagement): HrAuditEngagement
{
    $t = test();
    foreach ($engagement->checks as $check) {
        $t->actingAs($t->auditor)->put(route('hr-audit.checks.update', $check), ['result' => HrAuditStatus::CHECK_COMPLIANT])->assertSessionHasNoErrors();
    }
    $t->actingAs($t->auditor)->post(route('hr-audit.engagements.report.store', $engagement), [
        'summary' => 'Records are largely in order.', 'response_due_on' => now('Africa/Addis_Ababa')->addDays(15)->toDateString(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    return $engagement->fresh();
}

function haIssued(): HrAuditFinding
{
    $engagement = haFieldwork();
    $finding = haDraft($engagement);
    haReport($engagement);

    return $finding->fresh();
}

beforeEach(function (): void {
    Storage::fake('local');
    // The page finder knows resources/js/Pages only; the module's pages are checked on disk in the pages test below.
    config(['inertia.testing.ensure_pages_exist' => false]);

    $type = OrganizationType::query()->create(['code' => 'HA-TYPE', 'name_en' => 'Bureau']);
    $this->bureau = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'HA-CSB', 'name_en' => 'Civil Service Bureau', 'name_am' => 'ሲቪል ሰርቪስ ቢሮ', 'status' => 'active']);
    $this->health = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'HA-HB', 'name_en' => 'Health Bureau', 'name_am' => 'ጤና ቢሮ', 'status' => 'active']);
    $this->education = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'HA-EB', 'name_en' => 'Education Bureau', 'name_am' => 'ትምህርት ቢሮ', 'status' => 'active']);
    $unit = fn (Organization $org, string $code, ?string $parent = null): string => (string) OrganizationUnit::query()->create([
        'organization_id' => $org->id, 'code' => $code, 'name_en' => $code, 'unit_type' => 'directorate', 'status' => 'active', 'parent_unit_id' => $parent,
    ])->id;
    $this->auditUnit = $unit($this->bureau, 'HA-AUDIT');
    $this->auditTeam = $unit($this->bureau, 'HA-AUDIT-TEAM', $this->auditUnit);
    $this->bureauHr = $unit($this->bureau, 'HA-CSB-HR');
    $this->healthHr = $unit($this->health, 'HA-HB-HR');
    $this->educationHr = $unit($this->education, 'HA-EB-HR');

    HrAuditSetting::current()->forceFill(['audit_organization_id' => $this->bureau->id, 'audit_unit_id' => $this->auditUnit])->save();
    app(HrAuditAccess::class)->forgetSettings();

    $this->head = haUser('HA Head', HrAuditRoles::HEAD_PERMISSIONS, null, haEmployee('HA-HEAD', $this->bureau, $this->auditUnit)->id);
    $this->auditor = haUser('HA Auditor', HrAuditRoles::AUDITOR_PERMISSIONS, null, haEmployee('HA-AUD1', $this->bureau, $this->auditTeam)->id);
    $this->auditorTwo = haUser('HA Auditor', HrAuditRoles::AUDITOR_PERMISSIONS, null, haEmployee('HA-AUD2', $this->bureau, $this->auditUnit)->id);
    $this->outsider = haUser('HA Auditor', HrAuditRoles::AUDITOR_PERMISSIONS, null, haEmployee('HA-OUT', $this->bureau, $this->bureauHr)->id);
    $this->healthOfficer = haUser('HA HR', HrAuditRoles::HR_PERMISSIONS, $this->health, haEmployee('HA-HR1', $this->health, $this->healthHr)->id);
    $this->educationOfficer = haUser('HA HR', HrAuditRoles::HR_PERMISSIONS, $this->education, haEmployee('HA-HR2', $this->education, $this->educationHr)->id);
    // A leader's role is city-wide: no scope rows, every institution.
    Role::findOrCreate('HA Leader', 'web')->forceFill(['scope_type' => 'global'])->save();
    $this->leader = haUser('HA Leader', ['hr_audit.findings.view'], null);
    $this->nobody = haUser('HA Nobody', ['dashboard.view'], $this->health);

    $this->staffA = haEmployee('HA-A', $this->health, $this->healthHr);
    $this->staffB = haEmployee('HA-B', $this->health, $this->healthHr);
});

// ── Who the reader is ───────────────────────────────────────────────────────

it('gives the audit powers only to staff placed in the audit unit of the structure', function (): void {
    $access = app(HrAuditAccess::class);
    expect($access->canManage($this->head))->toBeTrue()
        ->and($access->canConduct($this->auditor))->toBeTrue()          // placed in a unit under the audit unit
        ->and($access->canConduct($this->auditorTwo))->toBeTrue()
        ->and($access->canConduct($this->outsider))->toBeFalse()        // the role without the placement
        ->and($access->auditRoleIdle($this->outsider))->toBeTrue()
        ->and($access->seesAuditWork($this->healthOfficer))->toBeFalse();

    // The role without the placement: sent to the overview, which says why; nothing is shown or changed.
    $this->actingAs($this->outsider)->get(route('hr-audit.engagements.index'))->assertRedirect(route('hr-audit.index'));
    $this->actingAs($this->outsider)->get(route('hr-audit.observations.index'))->assertRedirect(route('hr-audit.index'));
    $this->actingAs($this->outsider)->post(route('hr-audit.observations.run'))->assertForbidden();
    $this->actingAs($this->healthOfficer)->get(route('hr-audit.engagements.index'))->assertForbidden();
    $this->actingAs($this->nobody)->get(route('hr-audit.index'))->assertForbidden();
    $this->actingAs($this->auditor)->get(route('hr-audit.engagements.index'))->assertOk();
    // The outsider is told why nothing opens, instead of a bare refusal.
    $this->actingAs($this->outsider)->get(route('hr-audit.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/hr-audit/Overview')->where('hrAuditState.role_idle', true)->where('hrAuditCan.audit_side', false));
});

it('fails closed while no audit unit is chosen, and loses the powers when staff leave the unit', function (): void {
    HrAuditSetting::current()->forceFill(['audit_unit_id' => null])->save();
    app(HrAuditAccess::class)->forgetSettings();
    expect(app(HrAuditAccess::class)->canManage($this->head))->toBeFalse();
    $this->actingAs($this->head)->get(route('hr-audit.engagements.index'))->assertRedirect(route('hr-audit.index'));
    // Settings open by the settings permission alone, so the unit can be chosen.
    $this->actingAs($this->head)->get(route('hr-audit.settings'))->assertOk();

    HrAuditSetting::current()->forceFill(['audit_unit_id' => $this->auditUnit])->save();
    $this->app->forgetScopedInstances();
    EmployeeAssignment::query()->where('employee_id', $this->auditor->employee_id)->update(['organization_unit_id' => $this->bureauHr]);
    expect(app(HrAuditAccess::class)->canConduct($this->auditor))->toBeFalse();
});

it('lets only the settings permission change the audit unit, and only to a unit of the chosen institution', function (): void {
    $this->actingAs($this->auditor)->get(route('hr-audit.settings'))->assertForbidden();
    $this->actingAs($this->auditor)->put(route('hr-audit.settings.update'), ['audit_organization_id' => $this->bureau->id, 'audit_unit_id' => $this->bureauHr])->assertForbidden();

    $this->actingAs($this->head)->put(route('hr-audit.settings.update'), ['audit_organization_id' => $this->bureau->id, 'audit_unit_id' => $this->healthHr])
        ->assertSessionHasErrors('audit_unit_id');
    $this->actingAs($this->head)->put(route('hr-audit.settings.update'), ['audit_organization_id' => $this->bureau->id, 'audit_unit_id' => $this->auditTeam])
        ->assertSessionHasNoErrors();
    expect((string) HrAuditSetting::current()->audit_unit_id)->toBe($this->auditTeam)
        ->and(AuditLog::query()->where('event_type', 'hr_audit.settings_changed')->count())->toBe(1);

    $this->actingAs($this->head)->getJson(route('hr-audit.settings.units', ['organization' => $this->bureau->id]))->assertOk()->assertJsonCount(3, 'units');
    $this->actingAs($this->head)->getJson(route('hr-audit.settings.units', ['organization' => 'not-an-id']))->assertOk()->assertJsonCount(0, 'units');
});

it('keeps the limits inside their ceilings and records which checks are switched off', function (): void {
    $rules = ['response_days' => 20, 'reminder_days' => 5, 'escalation_days' => 45, 'retirement_age' => 60, 'minimum_age' => 18, 'max_upload_mb' => 5, 'disabled_rules' => ['records.incomplete_record']];
    $this->actingAs($this->head)->put(route('hr-audit.settings.rules.update'), [...$rules, 'response_days' => 500])->assertSessionHasErrors('response_days');
    $this->actingAs($this->head)->put(route('hr-audit.settings.rules.update'), [...$rules, 'disabled_rules' => ['no.such.rule']])->assertSessionHasErrors('disabled_rules.0');
    $this->actingAs($this->head)->put(route('hr-audit.settings.rules.update'), $rules)->assertSessionHasNoErrors();
    $settings = HrAuditSetting::current();
    expect($settings->response_days)->toBe(20)->and($settings->disabledRules())->toBe(['records.incomplete_record']);
});

// ── Plans and audits ────────────────────────────────────────────────────────

it('keeps one plan per budget year and locks it once approved', function (): void {
    $this->actingAs($this->auditor)->post(route('hr-audit.plans.store'), ['fiscal_year' => 2018, 'title' => 'Plan'])->assertForbidden();
    $this->actingAs($this->head)->post(route('hr-audit.plans.store'), ['fiscal_year' => 2018, 'title' => 'Audit plan 2018'])->assertSessionHasNoErrors();
    $this->actingAs($this->head)->post(route('hr-audit.plans.store'), ['fiscal_year' => 2018, 'title' => 'Again'])->assertSessionHasErrors('fiscal_year');
    $plan = HrAuditPlan::query()->firstOrFail();

    // A regular audit needs an approved plan.
    $audit = ['organization_id' => $this->health->id, 'type' => HrAuditStatus::TYPE_REGULAR, 'title' => 'Regular', 'areas' => ['records'],
        'period_from' => '2025-01-01', 'period_to' => '2025-12-31', 'planned_start' => '2026-01-10', 'planned_end' => '2026-01-20', 'plan_id' => $plan->id];
    $this->actingAs($this->head)->post(route('hr-audit.engagements.store'), $audit)->assertSessionHasErrors('plan_id');

    $this->actingAs($this->head)->post(route('hr-audit.plans.approve', $plan))->assertSessionHasNoErrors();
    $this->actingAs($this->head)->put(route('hr-audit.plans.update', $plan), ['fiscal_year' => 2018, 'title' => 'Changed'])->assertSessionHasErrors();
    $this->actingAs($this->head)->post(route('hr-audit.engagements.store'), $audit)->assertSessionHasNoErrors();
    expect(HrAuditEngagement::query()->firstOrFail()->number)->toBe('HA-000001');
});

it('opens an audit only for the head, with a reason for a special one and dates in order', function (): void {
    $audit = ['organization_id' => $this->health->id, 'type' => HrAuditStatus::TYPE_SPECIAL, 'title' => 'Special', 'areas' => ['records'],
        'period_from' => '2025-01-01', 'period_to' => '2025-12-31', 'planned_start' => '2026-01-10', 'planned_end' => '2026-01-20', 'special_reason' => 'A complaint'];
    $this->actingAs($this->auditor)->post(route('hr-audit.engagements.store'), $audit)->assertForbidden();
    $this->actingAs($this->head)->post(route('hr-audit.engagements.store'), [...$audit, 'special_reason' => ''])->assertSessionHasErrors('special_reason');
    $this->actingAs($this->head)->post(route('hr-audit.engagements.store'), [...$audit, 'period_to' => '2024-01-01'])->assertSessionHasErrors('period_to');
    $this->actingAs($this->head)->post(route('hr-audit.engagements.store'), [...$audit, 'areas' => ['nonsense']])->assertSessionHasErrors('areas.0');
    $this->actingAs($this->head)->post(route('hr-audit.engagements.store'), $audit)->assertSessionHasNoErrors();
    expect(HrAuditEngagement::query()->count())->toBe(1);
});

it('seats only auditors of the audit unit on a team and starts only with a team', function (): void {
    $this->actingAs($this->head)->post(route('hr-audit.engagements.store'), [
        'organization_id' => $this->health->id, 'type' => HrAuditStatus::TYPE_SPECIAL, 'title' => 'Special', 'areas' => ['records'],
        'period_from' => '2025-01-01', 'period_to' => '2025-12-31', 'planned_start' => '2026-01-10', 'planned_end' => '2026-01-20', 'special_reason' => 'A complaint',
    ]);
    $engagement = HrAuditEngagement::query()->firstOrFail();
    $start = ['notice_reference' => 'AUD/1', 'notified_on' => now('Africa/Addis_Ababa')->toDateString()];

    $this->actingAs($this->head)->post(route('hr-audit.engagements.start', $engagement), $start)->assertSessionHasErrors();
    $this->actingAs($this->head)->post(route('hr-audit.engagements.team', $engagement), ['members' => [$this->outsider->id], 'lead_id' => $this->outsider->id])->assertSessionHasErrors();
    $this->actingAs($this->head)->post(route('hr-audit.engagements.team', $engagement), ['members' => [$this->healthOfficer->id], 'lead_id' => $this->healthOfficer->id])->assertSessionHasErrors();
    $this->actingAs($this->head)->post(route('hr-audit.engagements.team', $engagement), ['members' => [$this->auditor->id], 'lead_id' => $this->auditorTwo->id])->assertSessionHasErrors();
    $this->actingAs($this->auditor)->post(route('hr-audit.engagements.team', $engagement), ['members' => [$this->auditor->id], 'lead_id' => $this->auditor->id])->assertForbidden();
    $this->actingAs($this->head)->post(route('hr-audit.engagements.team', $engagement), ['members' => [$this->auditor->id], 'lead_id' => $this->auditor->id])->assertSessionHasNoErrors();

    // An auditor who is not on the team does not start it; the leader does.
    $this->actingAs($this->auditorTwo)->post(route('hr-audit.engagements.start', $engagement), $start)->assertSessionHasErrors();
    $this->actingAs($this->auditor)->post(route('hr-audit.engagements.start', $engagement), $start)->assertSessionHasNoErrors();
    $engagement->refresh();
    expect($engagement->status)->toBe(HrAuditStatus::ENGAGEMENT_FIELDWORK)
        // The checklist rows of the audit's areas were copied in.
        ->and($engagement->checks()->count())->toBe(HrAuditChecklistItem::query()->where('area', 'records')->where('is_active', true)->count())
        ->and($engagement->checks()->count())->toBeGreaterThan(0);
    // After the start the dates can no longer be edited.
    $this->actingAs($this->head)->get(route('hr-audit.engagements.edit', $engagement))->assertForbidden();
});

// ── Field work ──────────────────────────────────────────────────────────────

it('records the checklist with a note where a rule is not complied with', function (): void {
    $engagement = haFieldwork();
    $check = $engagement->checks()->firstOrFail();
    $this->actingAs($this->auditor)->put(route('hr-audit.checks.update', $check), ['result' => HrAuditStatus::CHECK_NON_COMPLIANT])->assertSessionHasErrors();
    $this->actingAs($this->auditor)->put(route('hr-audit.checks.update', $check), ['result' => HrAuditStatus::CHECK_NON_COMPLIANT, 'note' => 'Missing', 'sample_size' => 2, 'exceptions_count' => 5])->assertSessionHasErrors();
    $this->actingAs($this->auditor)->put(route('hr-audit.checks.update', $check), ['result' => HrAuditStatus::CHECK_NON_COMPLIANT, 'note' => 'Missing', 'sample_size' => 5, 'exceptions_count' => 2])->assertSessionHasNoErrors();
    expect($check->fresh()->result)->toBe(HrAuditStatus::CHECK_NON_COMPLIANT)->and((int) $check->fresh()->checked_by)->toBe($this->auditor->id);

    // The head manages every audit; staff outside the team and the institution do not record.
    $this->actingAs($this->healthOfficer)->put(route('hr-audit.checks.update', $check), ['result' => HrAuditStatus::CHECK_COMPLIANT])->assertForbidden();
    $this->actingAs($this->outsider)->get(route('hr-audit.checks.edit', $check))->assertRedirect(route('hr-audit.index'));
    $this->actingAs($this->head)->get(route('hr-audit.checks.edit', $check))->assertOk();
});

it('draws a sample from the audited institution only and logs every look at a sampled record', function (): void {
    $engagement = haFieldwork();
    $this->actingAs($this->auditor)->post(route('hr-audit.samples.draw', $engagement), ['size' => 50])->assertSessionHasNoErrors();
    $samples = HrAuditSample::query()->where('engagement_id', $engagement->id)->get();
    // Health holds three employees: the HR officer and two staff. Nobody from another institution.
    expect($samples)->toHaveCount(3)
        ->and($samples->pluck('employee_number')->sort()->values()->all())->toBe(['HA-A', 'HA-B', 'HA-HR1']);
    // Drawing again adds nobody twice.
    $this->actingAs($this->auditor)->post(route('hr-audit.samples.draw', $engagement), ['size' => 5])->assertSessionHasErrors();

    $sample = $samples->firstWhere('employee_number', 'HA-A');
    $this->actingAs($this->auditor)->get(route('hr-audit.samples.edit', $sample))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/hr-audit/SampleReview')
            ->where('hrAuditEmployee.employee_number', 'HA-A')->missing('hrAuditEmployee.national_id')->missing('hrAuditEmployee.phone'));
    expect(AuditLog::query()->where('event_type', 'hr_audit.employee_record_viewed')->count())->toBe(1);
    $this->actingAs($this->healthOfficer)->get(route('hr-audit.samples.edit', $sample))->assertForbidden();

    $this->actingAs($this->auditor)->put(route('hr-audit.samples.update', $sample), ['outcome' => HrAuditStatus::SAMPLE_EXCEPTION])->assertSessionHasErrors();
    $this->actingAs($this->auditor)->put(route('hr-audit.samples.update', $sample), ['outcome' => HrAuditStatus::SAMPLE_EXCEPTION, 'note' => 'No letter'])->assertSessionHasNoErrors();
    expect($sample->fresh()->outcome)->toBe(HrAuditStatus::SAMPLE_EXCEPTION);
});

it('never lets an auditor audit their own record', function (): void {
    // The Bureau itself is audited; auditor one is its employee.
    $this->actingAs($this->head)->post(route('hr-audit.engagements.store'), [
        'organization_id' => $this->bureau->id, 'type' => HrAuditStatus::TYPE_SPECIAL, 'title' => 'Bureau', 'areas' => ['records'],
        'period_from' => '2025-01-01', 'period_to' => '2025-12-31', 'planned_start' => '2026-01-10', 'planned_end' => '2026-01-20', 'special_reason' => 'Own house',
    ]);
    $engagement = HrAuditEngagement::query()->firstOrFail();
    $this->actingAs($this->head)->post(route('hr-audit.engagements.team', $engagement), ['members' => [$this->auditor->id, $this->auditorTwo->id], 'lead_id' => $this->auditor->id]);
    $this->actingAs($this->auditor)->post(route('hr-audit.engagements.start', $engagement), ['notice_reference' => 'A/1', 'notified_on' => now('Africa/Addis_Ababa')->toDateString()]);
    $this->actingAs($this->auditor)->post(route('hr-audit.samples.draw', $engagement), ['size' => 50])->assertSessionHasNoErrors();
    // Whoever draws is left out of their own draw.
    expect(HrAuditSample::query()->where('employee_id', $this->auditor->employee_id)->exists())->toBeFalse();

    $own = HrAuditSample::query()->where('employee_id', $this->auditorTwo->employee_id)->firstOrFail();
    $this->actingAs($this->auditorTwo)->get(route('hr-audit.samples.edit', $own))->assertForbidden();
    $this->actingAs($this->auditorTwo)->put(route('hr-audit.samples.update', $own), ['outcome' => HrAuditStatus::SAMPLE_CLEAR])->assertSessionHasErrors();
    // A finding about an auditor is not written, read as an auditor's, or handled by that auditor.
    $this->actingAs($this->auditorTwo)->post(route('hr-audit.findings.store', $engagement), [
        'area' => 'records', 'severity' => 'low', 'title' => 'Mine', 'condition' => 'x', 'recommendation' => 'y', 'employee_id' => $this->auditorTwo->employee_id,
    ])->assertSessionHasErrors('employee_id');
    $finding = haDraft($engagement, ['employee_id' => $this->auditorTwo->employee_id]);
    expect(app(HrAuditAccess::class)->canAuditFinding($this->auditorTwo, $finding))->toBeFalse();
    $this->actingAs($this->auditorTwo)->get(route('hr-audit.findings.edit', $finding))->assertForbidden();
});

// ── Findings ────────────────────────────────────────────────────────────────

it('keeps drafts away from the institution and issues them with the report', function (): void {
    Notification::fake();
    $engagement = haFieldwork();
    $finding = haDraft($engagement, ['files' => [haPdf()]]);
    expect($finding->number)->toBe('HF-000001')->and($finding->status)->toBe(HrAuditStatus::FINDING_DRAFT)
        ->and($finding->attachments()->count())->toBe(1);

    // A draft does not exist for the institution or the leaders.
    $this->actingAs($this->healthOfficer)->get(route('hr-audit.findings.show', $finding))->assertNotFound();
    $this->actingAs($this->leader)->get(route('hr-audit.findings.show', $finding))->assertNotFound();
    $this->actingAs($this->healthOfficer)->get(route('hr-audit.findings.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('hrAuditFindings.total', 0));
    $this->actingAs($this->healthOfficer)->get(route('hr-audit.attachments.view', $finding->attachments()->first()))->assertNotFound();
    // The institution never opens the audit's working papers.
    $this->actingAs($this->healthOfficer)->get(route('hr-audit.engagements.show', $engagement))->assertForbidden();

    // Not reported while a check is pending; the due date must lie ahead.
    $this->actingAs($this->auditor)->post(route('hr-audit.engagements.report.store', $engagement), ['summary' => 'S', 'response_due_on' => now()->addDays(10)->toDateString()])->assertSessionHasErrors();
    foreach ($engagement->checks as $check) {
        $this->actingAs($this->auditorTwo)->put(route('hr-audit.checks.update', $check), ['result' => HrAuditStatus::CHECK_COMPLIANT]);
    }
    $this->actingAs($this->auditor)->post(route('hr-audit.engagements.report.store', $engagement), ['summary' => 'S', 'response_due_on' => now('Africa/Addis_Ababa')->toDateString()])->assertSessionHasErrors('response_due_on');
    // A team member who is not the leader does not report.
    $this->actingAs($this->auditorTwo)->post(route('hr-audit.engagements.report.store', $engagement), ['summary' => 'S', 'response_due_on' => now()->addDays(10)->toDateString()])->assertSessionHasErrors();
    haReport($engagement);

    $finding->refresh();
    expect($finding->status)->toBe(HrAuditStatus::FINDING_ISSUED)->and($finding->issued_at)->not->toBeNull()
        ->and($engagement->fresh()->status)->toBe(HrAuditStatus::ENGAGEMENT_REPORTED);
    Notification::assertSentTo($this->healthOfficer, HrAuditNotification::class, fn (HrAuditNotification $n): bool => $n->kind === 'audit_reported' && $n->count === 1);
    Notification::assertNotSentTo($this->educationOfficer, HrAuditNotification::class);

    $this->actingAs($this->healthOfficer)->get(route('hr-audit.findings.show', $finding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('hrAuditFinding.can.respond', true)->where('hrAuditFinding.audit_side', false)
            ->where('hrAuditFinding.source', null)->where('hrAuditFinding.can.edit', false));
    $this->actingAs($this->healthOfficer)->get(route('hr-audit.attachments.view', $finding->attachments()->first()))->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    // Another institution never sees it; a leader with the whole city in scope reads it and changes nothing.
    $this->actingAs($this->educationOfficer)->get(route('hr-audit.findings.show', $finding))->assertNotFound();
    $this->actingAs($this->leader)->get(route('hr-audit.findings.show', $finding))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('hrAuditFinding.can.respond', false));
    // Issued: no longer edited or discarded.
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.update', $finding), ['area' => 'records', 'severity' => 'low', 'title' => 'T', 'condition' => 'c', 'recommendation' => 'r'])->assertSessionHasErrors();
    $this->actingAs($this->auditor)->delete(route('hr-audit.findings.destroy', $finding))->assertSessionHasErrors();
    expect(HrAuditFinding::query()->whereKey($finding->id)->exists())->toBeTrue();
});

it('walks a finding from the answer to the confirmed correction', function (): void {
    Notification::fake();
    $finding = haIssued();
    $due = now('Africa/Addis_Ababa')->addDays(30)->toDateString();

    // Only the institution answers; accepting needs a plan.
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.respond', $finding), ['response_decision' => 'accepted', 'response_text' => 'ok', 'action_plan' => 'p', 'action_owner' => 'o', 'action_due_on' => $due])->assertSessionHasErrors();
    $this->actingAs($this->educationOfficer)->post(route('hr-audit.findings.respond', $finding), ['response_decision' => 'accepted', 'response_text' => 'ok'])->assertNotFound();
    $this->actingAs($this->leader)->post(route('hr-audit.findings.respond', $finding), ['response_decision' => 'disputed', 'response_text' => 'no'])->assertSessionHasErrors();
    $this->actingAs($this->healthOfficer)->post(route('hr-audit.findings.respond', $finding), ['response_decision' => 'accepted', 'response_text' => 'We agree.'])->assertSessionHasErrors('action_plan');
    $this->actingAs($this->healthOfficer)->post(route('hr-audit.findings.respond', $finding), [
        'response_decision' => 'accepted', 'response_text' => 'We agree.', 'action_plan' => 'Collect the letters.', 'action_owner' => 'HR head', 'action_due_on' => $due,
        'files' => [haPdf('plan.pdf')],
    ])->assertSessionHasNoErrors();
    expect($finding->fresh()->status)->toBe(HrAuditStatus::FINDING_RESPONDED);
    Notification::assertSentTo($this->auditor, HrAuditNotification::class, fn (HrAuditNotification $n): bool => $n->kind === 'finding_responded');
    // Answered twice: refused.
    $this->actingAs($this->healthOfficer)->post(route('hr-audit.findings.respond', $finding), ['response_decision' => 'disputed', 'response_text' => 'Changed my mind'])->assertSessionHasErrors();

    // The institution does not review its own answer.
    $this->actingAs($this->healthOfficer)->post(route('hr-audit.findings.review', $finding), ['outcome' => 'accept'])->assertForbidden();
    $this->actingAs($this->auditorTwo)->post(route('hr-audit.findings.review', $finding), ['outcome' => 'accept'])->assertSessionHasNoErrors();
    expect($finding->fresh()->status)->toBe(HrAuditStatus::FINDING_ACTION);

    $this->actingAs($this->auditor)->post(route('hr-audit.findings.implement', $finding), ['note' => 'Done'])->assertSessionHasErrors();
    $this->actingAs($this->healthOfficer)->post(route('hr-audit.findings.implement', $finding), ['note' => 'All letters filed.', 'files' => [haPdf('proof.pdf')]])->assertSessionHasNoErrors();
    expect($finding->fresh()->status)->toBe(HrAuditStatus::FINDING_IMPLEMENTED);

    // Sent back once with a new date, then reported again and confirmed.
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.verify', $finding), ['outcome' => 'return'])->assertSessionHasErrors();
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.verify', $finding), ['outcome' => 'return', 'note' => 'One letter is unsigned.', 'action_due_on' => $due])->assertSessionHasNoErrors();
    expect($finding->fresh()->status)->toBe(HrAuditStatus::FINDING_ACTION);
    $this->actingAs($this->healthOfficer)->post(route('hr-audit.findings.implement', $finding), ['note' => 'Signed now.'])->assertSessionHasNoErrors();
    $this->actingAs($this->healthOfficer)->post(route('hr-audit.findings.verify', $finding), ['outcome' => 'confirm'])->assertForbidden();
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.verify', $finding), ['outcome' => 'confirm', 'note' => 'Seen.'])->assertSessionHasNoErrors();

    $finding->refresh();
    expect($finding->status)->toBe(HrAuditStatus::FINDING_CLOSED)->and((int) $finding->closed_by)->toBe($this->auditor->id)
        ->and($finding->attachments()->count())->toBe(2)
        ->and(HrAuditFindingEvent::query()->where('finding_id', $finding->id)->pluck('event')->all())
        ->toBe(['drafted', 'issued', 'responded', 'plan_accepted', 'implemented', 'correction_returned', 'implemented', 'closed']);
    Notification::assertSentTo($this->healthOfficer, HrAuditNotification::class, fn (HrAuditNotification $n): bool => $n->kind === 'finding_closed');
    foreach (['finding_drafted', 'finding_responded', 'finding_response_reviewed', 'finding_implemented', 'finding_verified', 'attachment_added'] as $event) {
        expect(AuditLog::query()->where('event_type', "hr_audit.{$event}")->exists())->toBeTrue("no audit log for {$event}");
    }

    // With every finding closed the head closes the audit; nothing more is written in it.
    $engagement = $finding->engagement;
    $this->actingAs($this->auditor)->post(route('hr-audit.engagements.close', $engagement))->assertForbidden();
    $this->actingAs($this->head)->post(route('hr-audit.engagements.close', $engagement), ['note' => 'Complete'])->assertSessionHasNoErrors();
    expect($engagement->fresh()->status)->toBe(HrAuditStatus::ENGAGEMENT_CLOSED);
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.store', $engagement), ['area' => 'records', 'severity' => 'low', 'title' => 'Late', 'condition' => 'c', 'recommendation' => 'r'])->assertSessionHasErrors();
});

it('handles a disputed finding: sent back, or withdrawn by the leader with a reason', function (): void {
    $finding = haIssued();
    $this->actingAs($this->healthOfficer)->post(route('hr-audit.findings.respond', $finding), ['response_decision' => 'disputed', 'response_text' => 'The letters are in the archive.'])->assertSessionHasNoErrors();
    // Nothing to accept when the institution disputes.
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.review', $finding), ['outcome' => 'accept'])->assertSessionHasErrors('outcome');
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.review', $finding), ['outcome' => 'return'])->assertSessionHasErrors('note');
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.review', $finding), ['outcome' => 'return', 'note' => 'Show them.'])->assertSessionHasNoErrors();
    expect($finding->fresh()->status)->toBe(HrAuditStatus::FINDING_ISSUED)->and($finding->fresh()->review_note)->toBe('Show them.');

    $this->actingAs($this->healthOfficer)->post(route('hr-audit.findings.respond', $finding), ['response_decision' => 'disputed', 'response_text' => 'Attached.', 'files' => [haPdf()]])->assertSessionHasNoErrors();
    // A team member who is not the leader does not withdraw; the leader does, with the reason.
    $this->actingAs($this->auditorTwo)->post(route('hr-audit.findings.review', $finding), ['outcome' => 'withdraw', 'note' => 'They are right.'])->assertSessionHasErrors();
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.withdraw', $finding), ['note' => ''])->assertSessionHasErrors('note');
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.review', $finding), ['outcome' => 'withdraw', 'note' => 'They are right.'])->assertSessionHasNoErrors();
    $finding->refresh();
    expect($finding->status)->toBe(HrAuditStatus::FINDING_WITHDRAWN)->and($finding->closure_note)->toBe('They are right.');
    // Withdrawn stays on record and is still readable by the institution.
    $this->actingAs($this->healthOfficer)->get(route('hr-audit.findings.show', $finding))->assertOk();
});

it('discards a draft with its files and issues a late finding on its own after the report', function (): void {
    $engagement = haFieldwork();
    $draft = haDraft($engagement, ['files' => [haPdf()]]);
    $path = $draft->attachments()->firstOrFail()->path;
    Storage::disk('local')->assertExists($path);
    $this->actingAs($this->healthOfficer)->delete(route('hr-audit.findings.destroy', $draft))->assertForbidden();
    $this->actingAs($this->auditor)->delete(route('hr-audit.findings.destroy', $draft))->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($path);
    expect(HrAuditFinding::query()->count())->toBe(0)->and(HrAuditAttachment::query()->count())->toBe(0);

    // Before the report a finding is not issued on its own.
    $early = haDraft($engagement);
    $due = now('Africa/Addis_Ababa')->addDays(10)->toDateString();
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.issue', $early), ['response_due_on' => $due])->assertSessionHasErrors();
    haReport($engagement);
    $late = haDraft($engagement, ['title' => 'Found afterwards']);
    expect($late->status)->toBe(HrAuditStatus::FINDING_DRAFT);
    $this->actingAs($this->auditorTwo)->post(route('hr-audit.findings.issue', $late), ['response_due_on' => $due])->assertSessionHasErrors();
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.issue', $late), ['response_due_on' => $due])->assertSessionHasNoErrors();
    expect($late->fresh()->status)->toBe(HrAuditStatus::FINDING_ISSUED);
    // The audit is not closed while findings are open.
    $this->actingAs($this->head)->post(route('hr-audit.engagements.close', $engagement))->assertSessionHasErrors();
});

it('accepts only real PDF, JPEG and PNG files inside the size limit', function (): void {
    $engagement = haFieldwork();
    $base = ['area' => 'records', 'severity' => 'low', 'title' => 'T', 'condition' => 'c', 'recommendation' => 'r'];
    // A script named like a PDF: the content decides.
    $fake = UploadedFile::fake()->createWithContent('evidence.pdf', '<?php echo 1; ?>');
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.store', $engagement), [...$base, 'files' => [$fake]])->assertSessionHasErrors('files');
    $html = UploadedFile::fake()->createWithContent('page.html', '<html><script>alert(1)</script></html>');
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.store', $engagement), [...$base, 'files' => [$html]])->assertSessionHasErrors('files');
    HrAuditSetting::current()->forceFill(['max_upload_mb' => 1])->save();
    app(HrAuditAccess::class)->forgetSettings();
    $big = UploadedFile::fake()->createWithContent('big.pdf', "%PDF-1.4\n".str_repeat('0', 1200 * 1024));
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.store', $engagement), [...$base, 'files' => [$big]])->assertSessionHasErrors();
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.store', $engagement), [...$base, 'files' => array_fill(0, 6, haPdf())])->assertSessionHasErrors('files');
    expect(HrAuditFinding::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);

    $this->actingAs($this->auditor)->post(route('hr-audit.findings.store', $engagement), [...$base, 'files' => [haPdf('../../evil name.pdf')]])->assertSessionHasNoErrors();
    $attachment = HrAuditAttachment::query()->firstOrFail();
    expect($attachment->path)->toStartWith('hr-audit/')->toEndWith('.pdf')->not->toContain('evil')
        ->and($attachment->sha256)->toHaveLength(64);
});

it('marks a finding that repeats one of an earlier audit of the same institution', function (): void {
    $first = haFieldwork();
    $check = $first->checks()->firstOrFail();
    $one = haDraft($first, ['check_id' => $check->id]);
    haReport($first);
    expect($one->fresh()->source_code)->toBe($check->code)->and($one->fresh()->repeat_of_id)->toBeNull();

    $second = haFieldwork();
    $same = $second->checks()->where('code', $check->code)->firstOrFail();
    $two = haDraft($second, ['check_id' => $same->id]);
    expect((string) $two->repeat_of_id)->toBe((string) $one->id);
    // A checklist row of another audit is refused.
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.store', $second), ['area' => 'records', 'severity' => 'low', 'title' => 'T', 'condition' => 'c', 'recommendation' => 'r', 'check_id' => $check->id])
        ->assertSessionHasErrors('check_id');
});

it('shows each side only its own list and figures', function (): void {
    $finding = haIssued();
    haDraft($finding->engagement, ['title' => 'Still a draft']);

    $this->actingAs($this->auditor)->get(route('hr-audit.findings.index'))->assertInertia(fn (Assert $page) => $page->where('hrAuditFindings.total', 2));
    $this->actingAs($this->healthOfficer)->get(route('hr-audit.findings.index'))->assertInertia(fn (Assert $page) => $page->where('hrAuditFindings.total', 1));
    $this->actingAs($this->educationOfficer)->get(route('hr-audit.findings.index'))->assertInertia(fn (Assert $page) => $page->where('hrAuditFindings.total', 0));
    $this->actingAs($this->leader)->get(route('hr-audit.findings.index'))->assertInertia(fn (Assert $page) => $page->where('hrAuditFindings.total', 1));
    $this->actingAs($this->healthOfficer)->get(route('hr-audit.findings.index', ['status' => 'draft']))->assertSessionHasErrors('status');
    $this->actingAs($this->nobody)->get(route('hr-audit.findings.index'))->assertForbidden();

    $this->actingAs($this->healthOfficer)->get(route('hr-audit.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('hrAuditFigures.findings_by_status', ['issued' => 1])->where('hrAuditFigures.engagements_by_status', null)->where('hrAuditFigures.observations_open', null));
    $this->actingAs($this->head)->get(route('hr-audit.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('hrAuditFigures.findings_by_status.draft', 1)->where('hrAuditFigures.engagements_by_status.reported', 1));
    $this->actingAs($this->auditor)->get(route('hr-audit.engagements.report', $finding->engagement))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/hr-audit/Report')->has('hrAuditFindings', 1));
    $this->actingAs($this->healthOfficer)->get(route('hr-audit.engagements.report', $finding->engagement))->assertForbidden();
});

it('cancels an audit before it is reported, with the reason, and never after', function (): void {
    $engagement = haFieldwork();
    $this->actingAs($this->auditor)->post(route('hr-audit.engagements.cancel', $engagement), ['reason' => 'x'])->assertForbidden();
    $this->actingAs($this->head)->post(route('hr-audit.engagements.cancel', $engagement), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->head)->post(route('hr-audit.engagements.cancel', $engagement), ['reason' => 'Postponed'])->assertSessionHasNoErrors();
    expect($engagement->fresh()->status)->toBe(HrAuditStatus::ENGAGEMENT_CANCELLED);

    $reported = haReport(haFieldwork());
    $this->actingAs($this->head)->post(route('hr-audit.engagements.cancel', $reported), ['reason' => 'Too late'])->assertSessionHasErrors();
});

// ── Follow-up ───────────────────────────────────────────────────────────────

it('reminds the institution of a late answer once per interval and escalates once past the limit', function (): void {
    $finding = haIssued();
    Notification::fake();
    $service = fn (): FollowUpService => app(FollowUpService::class);

    expect($service()->run())->toBe(['reminded' => 0, 'escalated' => 0]);   // not late yet

    $this->travel(20)->days();   // 5 days past the 15-day limit
    expect($service()->run())->toBe(['reminded' => 1, 'escalated' => 0]);
    Notification::assertSentTo($this->healthOfficer, HrAuditNotification::class, fn (HrAuditNotification $n): bool => $n->kind === 'response_overdue');
    expect($service()->run())->toBe(['reminded' => 0, 'escalated' => 0]);   // same day: no second reminder

    $this->travel(40)->days();   // 45 days late: past the 30-day escalation limit
    expect($service()->run())->toBe(['reminded' => 1, 'escalated' => 1]);
    Notification::assertSentTo($this->head, HrAuditNotification::class, fn (HrAuditNotification $n): bool => $n->kind === 'finding_escalated');
    Notification::assertNotSentTo($this->auditor, HrAuditNotification::class, fn (HrAuditNotification $n): bool => $n->kind === 'finding_escalated');
    expect($finding->fresh()->escalated_at)->not->toBeNull();
    $this->travel(10)->days();
    expect($service()->run())->toBe(['reminded' => 1, 'escalated' => 0]);   // escalated only once

    $this->artisan('hr-audit:follow-up')->assertSuccessful();
});

it('renders a notice in the reader\'s language without the finding\'s text', function (): void {
    $data = ['module' => 'hr_audit', 'kind' => 'finding_issued', 'reference' => 'HF-000007', 'count' => 1];
    $en = HrAuditNotification::render($data, 'en');
    $am = HrAuditNotification::render($data, 'am');
    expect($en['title'])->toContain('HF-000007')->and($am['title'])->toContain('HF-000007')->and($am['title'])->not->toBe($en['title'])
        ->and($am['message'])->toContain('ግኝት');
    foreach (['audit_reported', 'finding_issued', 'finding_responded', 'plan_accepted', 'response_returned', 'finding_implemented', 'finding_closed',
        'correction_returned', 'finding_withdrawn', 'response_overdue', 'action_overdue', 'finding_escalated'] as $kind) {
        foreach (['en', 'am'] as $locale) {
            $text = HrAuditNotification::render([...$data, 'kind' => $kind], $locale);
            expect($text['title'])->not->toContain('hr_audit::')->and($text['message'])->not->toContain('hr_audit::');
        }
    }
});

// ── Automatic checks ────────────────────────────────────────────────────────

it('notices the cases in the records once, however often the checks run', function (): void {
    $old = haEmployee('HA-OLD', $this->health, $this->healthHr, ['date_of_birth' => '1950-01-01', 'service_start_date' => '1975-01-01']);
    $young = haEmployee('HA-YOUNG', $this->health, $this->healthHr, ['date_of_birth' => '2005-01-01', 'service_start_date' => '2018-01-01']);
    $bare = haEmployee('HA-BARE', $this->education, $this->educationHr, ['gender' => null]);
    $loose = Employee::query()->create([
        'employee_number' => 'HA-LOOSE', 'first_name' => 'Loose', 'last_name' => 'Employee', 'full_name' => 'HA-LOOSE ሠራተኛ', 'name_en' => 'Loose Employee',
        'email' => 'ha-loose@ha.test', 'status' => 'active', 'gender' => 'male', 'date_of_birth' => '1990-01-01', 'service_start_date' => '2018-01-01',
    ]);

    $first = app(ObservationService::class)->run();
    $has = fn (string $rule, Employee $employee): bool => HrAuditObservation::query()->where('rule_code', $rule)->where('employee_id', $employee->id)
        ->where('status', HrAuditStatus::OBSERVATION_OPEN)->exists();

    expect($has('separation.past_retirement_age', $old))->toBeTrue()
        ->and($has('recruitment.underage_at_start', $young))->toBeTrue()
        ->and($has('records.incomplete_record', $bare))->toBeTrue()
        ->and($has('placement.no_assignment', $loose))->toBeTrue()
        ->and($has('placement.no_position', $this->staffA))->toBeTrue()
        ->and($has('separation.past_retirement_age', $this->staffA))->toBeFalse()
        ->and(HrAuditObservation::query()->where('rule_code', 'records.incomplete_record')->where('employee_id', $bare->id)->firstOrFail()->detail['missing'])->toContain('gender')
        ->and(HrAuditObservation::query()->where('rule_code', 'records.incomplete_record')->where('employee_id', $this->staffA->id)->firstOrFail()->detail['missing'])->not->toContain('gender')
        ->and(array_unique(array_column($first, 'state')))->toEqualCanonicalizing(['ran'])
        ->and(array_keys($first))->toEqualCanonicalizing(app(ObservationService::class)->ruleCodes());
    // The case carries the institution it belongs to, so that institution's audit can take it up.
    expect((string) HrAuditObservation::query()->where('rule_code', 'separation.past_retirement_age')->where('employee_id', $old->id)->value('organization_id'))->toBe((string) $this->health->id)
        ->and(HrAuditSetting::current()->checks_run_at)->not->toBeNull();

    $count = HrAuditObservation::query()->count();
    $second = app(ObservationService::class)->run();
    expect(HrAuditObservation::query()->count())->toBe($count)
        ->and(array_sum(array_column($second, 'new')))->toBe(0)
        ->and(array_sum(array_column($second, 'resolved')))->toBe(0);
    $this->artisan('hr-audit:run-checks')->assertSuccessful();
    expect(HrAuditObservation::query()->count())->toBe($count);
});

it('sets a case aside when it is no longer true, raises it again when it returns, and leaves a dismissed one alone', function (): void {
    $old = haEmployee('HA-OLD', $this->health, $this->healthHr, ['date_of_birth' => '1950-01-01', 'service_start_date' => '1975-01-01']);
    $service = app(ObservationService::class);
    $service->run();
    $case = HrAuditObservation::query()->where('rule_code', 'separation.past_retirement_age')->where('employee_id', $old->id)->firstOrFail();

    $old->forceFill(['date_of_birth' => '1990-01-01'])->save();
    $service->run();
    expect($case->fresh()->status)->toBe(HrAuditStatus::OBSERVATION_RESOLVED)->and($case->fresh()->resolved_at)->not->toBeNull();

    $old->forceFill(['date_of_birth' => '1950-01-01'])->save();
    $service->run();
    expect($case->fresh()->status)->toBe(HrAuditStatus::OBSERVATION_OPEN)
        ->and(HrAuditObservation::query()->where('rule_code', 'separation.past_retirement_age')->where('employee_id', $old->id)->count())->toBe(1);

    // Dismissing needs a reason and an auditor of the unit; the institution has no part in it.
    $this->actingAs($this->auditor)->post(route('hr-audit.observations.dismiss', $case), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->healthOfficer)->post(route('hr-audit.observations.dismiss', $case), ['reason' => 'x'])->assertForbidden();
    $this->actingAs($this->outsider)->post(route('hr-audit.observations.dismiss', $case), ['reason' => 'x'])->assertForbidden();
    $this->actingAs($this->auditor)->post(route('hr-audit.observations.dismiss', $case), ['reason' => 'Service extended by a decision on file.'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($case->fresh()->status)->toBe(HrAuditStatus::OBSERVATION_DISMISSED)->and($case->fresh()->decided_by)->toBe($this->auditor->id)
        ->and(AuditLog::query()->where('event_type', 'hr_audit.observation_dismissed')->exists())->toBeTrue();
    $service->run();
    expect($case->fresh()->status)->toBe(HrAuditStatus::OBSERVATION_DISMISSED);
    // A decided case is not decided twice.
    $this->actingAs($this->auditor)->post(route('hr-audit.observations.dismiss', $case), ['reason' => 'again'])->assertSessionHasErrors();

    // Nobody decides a case about their own record.
    $own = HrAuditObservation::query()->where('rule_code', 'placement.no_position')->where('employee_id', $this->auditor->employee_id)->firstOrFail();
    $this->actingAs($this->auditor)->post(route('hr-audit.observations.dismiss', $own), ['reason' => 'mine'])->assertSessionHasErrors();
    $this->actingAs($this->auditor)->get(route('hr-audit.observations.show', $own))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/hr-audit/ObservationAction')->where('hrAuditCanDecide', false));
    expect($own->fresh()->status)->toBe(HrAuditStatus::OBSERVATION_OPEN);
});

it('leaves every earlier case as it was when a check fails, and sets a switched-off check\'s cases aside', function (): void {
    $old = haEmployee('HA-OLD', $this->health, $this->healthHr, ['date_of_birth' => '1950-01-01', 'service_start_date' => '1975-01-01']);
    app(ObservationService::class)->run();
    $case = HrAuditObservation::query()->where('rule_code', 'separation.past_retirement_age')->where('employee_id', $old->id)->firstOrFail();

    $this->app->bind(PastRetirementAgeRule::class, fn () => new class implements AuditRule
    {
        public function code(): string
        {
            return 'separation.past_retirement_age';
        }

        public function area(): string
        {
            return 'separation';
        }

        public function severity(): string
        {
            return HrAuditStatus::SEVERITY_HIGH;
        }

        public function available(): bool
        {
            return true;
        }

        public function detect(HrAuditSetting $settings, string $today): iterable
        {
            throw new RuntimeException('The records could not be read.');
        }
    });
    $summary = app(ObservationService::class)->run();
    expect($summary['separation.past_retirement_age']['state'])->toBe('failed')
        ->and($summary['placement.no_position']['state'])->toBe('ran')
        ->and($case->fresh()->status)->toBe(HrAuditStatus::OBSERVATION_OPEN);
    $this->artisan('hr-audit:run-checks')->assertFailed();
    // The head sees that a check failed, and only the head may run the checks from the page.
    $this->actingAs($this->auditor)->post(route('hr-audit.observations.run'))->assertForbidden();
    $this->actingAs($this->head)->from(route('hr-audit.observations.index'))->post(route('hr-audit.observations.run'))
        ->assertRedirect(route('hr-audit.observations.index'))->assertSessionHas('error');
    $this->actingAs($this->head)->get(route('hr-audit.observations.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/hr-audit/Observations')
            ->where('hrAuditRules', fn ($rules) => collect($rules)->firstWhere('code', 'separation.past_retirement_age')['state'] === 'failed'));

    $this->app->offsetUnset(PastRetirementAgeRule::class);
    HrAuditSetting::current()->forceFill(['disabled_rules' => ['separation.past_retirement_age']])->save();
    app(HrAuditAccess::class)->forgetSettings();
    $summary = app(ObservationService::class)->run();
    expect($summary['separation.past_retirement_age']['state'])->toBe('off')
        ->and($case->fresh()->status)->toBe(HrAuditStatus::OBSERVATION_RESOLVED);
});

it('writes a finding from a case inside an audit of the same institution, and gives the case back when the draft is discarded', function (): void {
    app(ObservationService::class)->run();
    $case = HrAuditObservation::query()->where('rule_code', 'placement.no_position')->where('employee_id', $this->staffA->id)->firstOrFail();
    $elsewhere = HrAuditObservation::query()->where('rule_code', 'placement.no_position')->where('employee_id', $this->educationOfficer->employee_id)->firstOrFail();
    $engagement = haFieldwork();

    $this->actingAs($this->auditor)->get(route('hr-audit.findings.create', ['engagement' => $engagement->id, 'observation' => $case->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/hr-audit/FindingForm')
            ->where('hrAuditPreset.observation.id', (string) $case->id)->where('hrAuditPreset.area', 'placement')->where('hrAuditPreset.employee_id', (string) $this->staffA->id));
    // A case of another institution has no place in this audit.
    $this->actingAs($this->auditor)->get(route('hr-audit.findings.create', ['engagement' => $engagement->id, 'observation' => $elsewhere->id]))->assertNotFound();
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.store', $engagement), [
        'area' => 'placement', 'severity' => HrAuditStatus::SEVERITY_MEDIUM, 'title' => 'x', 'condition' => 'x', 'recommendation' => 'x', 'observation_id' => (string) $elsewhere->id,
    ])->assertNotFound();

    $finding = haDraft($engagement, ['area' => 'placement', 'title' => 'Assignment names no position', 'observation_id' => (string) $case->id, 'employee_id' => (string) $this->staffB->id]);
    expect($finding->source_code)->toBe('placement.no_position')
        ->and((string) $finding->employee_id)->toBe((string) $this->staffA->id)       // the case decides whom it is about
        ->and($case->fresh()->status)->toBe(HrAuditStatus::OBSERVATION_CONVERTED)
        ->and((string) $case->fresh()->finding_id)->toBe((string) $finding->id);
    // The same case does not become two findings.
    $this->actingAs($this->auditor)->post(route('hr-audit.findings.store', $engagement), [
        'area' => 'placement', 'severity' => HrAuditStatus::SEVERITY_MEDIUM, 'title' => 'x', 'condition' => 'x', 'recommendation' => 'x', 'observation_id' => (string) $case->id,
    ])->assertNotFound();
    // A run of the checks does not undo the auditor's decision.
    app(ObservationService::class)->run();
    expect($case->fresh()->status)->toBe(HrAuditStatus::OBSERVATION_CONVERTED);

    $this->actingAs($this->auditor)->delete(route('hr-audit.findings.destroy', $finding))->assertRedirect()->assertSessionHasNoErrors();
    expect(HrAuditFinding::query()->whereKey($finding->id)->exists())->toBeFalse()
        ->and($case->fresh()->status)->toBe(HrAuditStatus::OBSERVATION_OPEN)
        ->and($case->fresh()->finding_id)->toBeNull();
});

it('opens every page of the module for the reader it is meant for', function (): void {
    app(ObservationService::class)->run();
    $finding = haIssued();
    $engagement = $finding->engagement;
    $check = $engagement->checks()->firstOrFail();
    $plan = HrAuditPlan::query()->create(['fiscal_year' => 2018, 'title' => 'Plan', 'status' => HrAuditStatus::PLAN_DRAFT, 'created_by' => $this->head->id]);
    $item = HrAuditChecklistItem::query()->firstOrFail();
    $case = HrAuditObservation::query()->where('status', HrAuditStatus::OBSERVATION_OPEN)->where('employee_id', $this->staffA->id)->firstOrFail();

    $pages = [
        [$this->head, route('hr-audit.index'), 'Overview'],
        [$this->head, route('hr-audit.plans.index'), 'Plans'],
        [$this->head, route('hr-audit.plans.create'), 'PlanForm'],
        [$this->head, route('hr-audit.plans.edit', $plan), 'PlanForm'],
        [$this->head, route('hr-audit.engagements.index'), 'Engagements'],
        [$this->head, route('hr-audit.engagements.create'), 'EngagementForm'],
        [$this->auditor, route('hr-audit.engagements.show', $engagement), 'EngagementShow'],
        [$this->head, route('hr-audit.engagements.action', [$engagement, 'team']), 'EngagementAction'],
        [$this->auditor, route('hr-audit.engagements.report', $engagement), 'Report'],
        [$this->auditor, route('hr-audit.findings.index'), 'Findings'],
        [$this->auditor, route('hr-audit.findings.show', $finding), 'FindingShow'],
        [$this->auditor, route('hr-audit.findings.create', $engagement), 'FindingForm'],
        [$this->healthOfficer, route('hr-audit.findings.index'), 'Findings'],
        [$this->healthOfficer, route('hr-audit.findings.show', $finding), 'FindingShow'],
        [$this->healthOfficer, route('hr-audit.findings.action', [$finding, 'respond']), 'FindingAction'],
        [$this->leader, route('hr-audit.index'), 'Overview'],
        [$this->auditor, route('hr-audit.observations.index'), 'Observations'],
        [$this->auditor, route('hr-audit.observations.show', $case), 'ObservationAction'],
        [$this->head, route('hr-audit.settings'), 'Settings'],
        [$this->head, route('hr-audit.settings.checklist.create'), 'ChecklistItemForm'],
        [$this->head, route('hr-audit.settings.checklist.edit', $item), 'ChecklistItemForm'],
    ];
    foreach ($pages as [$user, $url, $component]) {
        $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component("modules/hr-audit/{$component}"));
    }
    // Every page a controller renders exists on disk, so a page that was never written fails here.
    $rendered = [];
    foreach (glob(base_path('Modules/HrAudit/Http/Controllers/*.php')) ?: [] as $controller) {
        preg_match_all("/Inertia::render\('modules\/hr-audit\/([A-Za-z]+)'/", (string) file_get_contents($controller), $matches);
        $rendered = [...$rendered, ...$matches[1]];
    }
    expect(count(array_unique($rendered)))->toBeGreaterThanOrEqual(18);
    foreach (array_unique($rendered) as $component) {
        expect(file_exists(resource_path("js/modules/hr-audit/pages/{$component}.tsx")))->toBeTrue("no page file for {$component}");
    }
    // A reported audit takes no more checklist results, and its check page stays closed.
    $this->actingAs($this->auditor)->get(route('hr-audit.checks.edit', $check))->assertForbidden();
});

// ── The module's wiring ─────────────────────────────────────────────────────

it('turns every route into a 404 when the feature is switched off', function (): void {
    config(['features.hr_audit' => false]);
    $this->actingAs($this->head)->get(route('hr-audit.index'))->assertNotFound();
    $this->actingAs($this->head)->get(route('hr-audit.settings'))->assertNotFound();
    $this->artisan('hr-audit:run-checks')->assertSuccessful();
});

it('keeps the checklist codes fixed and both languages filled', function (): void {
    expect(HrAuditChecklistItem::query()->count())->toBeGreaterThanOrEqual(20)
        ->and(HrAuditChecklistItem::query()->where(fn ($q) => $q->whereNull('text_am')->orWhere('text_am', '')->orWhere('text_en', ''))->count())->toBe(0);
    foreach (HrAuditStatus::AREAS as $area) {
        expect(HrAuditChecklistItem::query()->where('area', $area)->exists())->toBeTrue("no checklist row for {$area}");
    }
    $item = HrAuditChecklistItem::query()->firstOrFail();
    $this->actingAs($this->head)->put(route('hr-audit.settings.checklist.update', $item), [
        'area' => $item->area, 'code' => 'CHANGED', 'text_en' => 'New text', 'text_am' => 'አዲስ ጽሑፍ', 'legal_reference' => null, 'sort_order' => 5, 'is_active' => false,
    ])->assertSessionHasNoErrors();
    expect($item->fresh()->code)->toBe($item->code)->and($item->fresh()->text_en)->toBe('New text')->and($item->fresh()->is_active)->toBeFalse();
    $this->actingAs($this->head)->post(route('hr-audit.settings.checklist.store'), [
        'area' => 'records', 'code' => $item->code, 'text_en' => 'x', 'text_am' => 'x', 'sort_order' => 1, 'is_active' => true,
    ])->assertSessionHasErrors('code');
    $this->actingAs($this->auditor)->post(route('hr-audit.settings.checklist.store'), [])->assertForbidden();
});
