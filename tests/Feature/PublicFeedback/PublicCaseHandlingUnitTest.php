<?php

declare(strict_types=1);

use App\Enums\AssignmentStatus;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\OrganizationUnit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserOrganizationScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Feedback\Application\Services\PublicFeedbackNotifier;
use Modules\Feedback\Domain\Models\EmployeeServiceFeedback;
use Modules\Feedback\Domain\Models\PublicCaseHandlingUnit;
use Modules\Feedback\Domain\Models\PublicCaseHandlingUnitMember;
use Modules\Feedback\Domain\Models\PublicFeedbackRoutingRule;
use Tests\Support\PublicFeedbackScenario;

/*
 * ADR 0034: an institution picks its own work unit to handle public Tip-offs
 * and complaints, names the staff who serve in it and registers a signature
 * for each; cases assigned to the unit reach those members.
 */

beforeEach(function (): void {
    app()->setLocale('en');
    Storage::fake('local');
    foreach (['service_feedback.view', 'service_feedback.tip_offs.view', 'service_feedback.complaints.view', 'service_feedback.view_employee_target', 'service_feedback.view_organization_target', 'service_feedback.assign', 'service_feedback.reassign', 'service_feedback.review', 'service_feedback.tip_offs.review', 'service_feedback.complaints.review', 'service_feedback.manage_routing'] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    $this->role = Role::findOrCreate('Super Admin', 'web');
    $this->role->syncPermissions(Permission::all());
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');

    $this->s = PublicFeedbackScenario::employeeTarget('HDU');
    RateLimiter::clear('sf-submit:'.$this->s->token->token.'|127.0.0.1');
    RateLimiter::clear('sf-submit-ip:127.0.0.1');

    // The complaints office of the institution, and a team beneath it.
    $this->office = OrganizationUnit::query()->create(['organization_id' => $this->s->organization->id, 'code' => 'HDU-CO', 'name_en' => 'Complaints Office', 'unit_type' => 'department', 'status' => 'active']);
    $this->team = OrganizationUnit::query()->create(['organization_id' => $this->s->organization->id, 'parent_unit_id' => $this->office->id, 'code' => 'HDU-CT', 'name_en' => 'Complaints Team', 'unit_type' => 'team', 'status' => 'active']);
    $this->officer = handlingStaff($this->s, $this->team, 'HDU-EMP-2', 'Abebe Kebede');
    $this->officerUser = User::factory()->create(['employee_id' => $this->officer->id]);
    $this->officerUser->assignRole('Super Admin');
});

function handlingStaff(object $s, OrganizationUnit $unit, string $number, string $name): Employee
{
    $employee = Employee::query()->create(['employee_number' => $number, 'first_name' => explode(' ', $name)[0], 'last_name' => explode(' ', $name)[1], 'full_name' => $name, 'status' => EmployeeStatus::Active->value]);
    $assignment = EmployeeAssignment::query()->create(['employee_id' => $employee->id, 'organization_id' => $s->organization->id, 'organization_unit_id' => $unit->id, 'position_id' => $s->position->id, 'is_current' => true, 'assignment_status' => AssignmentStatus::Active->value, 'effective_from' => now()->toDateString()]);
    $employee->forceFill(['current_assignment_id' => $assignment->id])->save();

    return $employee;
}

it('designates an institution unit and registers members with their signatures', function (): void {
    $this->actingAs($this->admin)->get(route('public-complaints.units.unit-options', ['organization_id' => $this->s->organization->id]))
        ->assertOk()->assertJsonFragment(['name' => 'Complaints Office']);

    $this->actingAs($this->admin)->post(route('public-complaints.units.store'), ['organization_id' => $this->s->organization->id, 'organization_unit_id' => $this->office->id, 'case_type' => 'complaint'])->assertSessionHasNoErrors();
    $unit = PublicCaseHandlingUnit::query()->sole();
    $this->actingAs($this->admin)->post(route('public-complaints.units.store'), ['organization_id' => $this->s->organization->id, 'organization_unit_id' => $this->office->id, 'case_type' => 'complaint'])->assertSessionHasErrors('organization_unit_id');

    $store = route('public-complaints.units.members.store', $unit);
    $member = ['employee_id' => $this->officer->id, 'responsibility' => 'head', 'effective_from' => now()->toDateString()];

    // A signature is required, and a member must be the unit's own staff.
    $this->actingAs($this->admin)->post($store, $member)->assertSessionHasErrors('signature');
    $this->actingAs($this->admin)->post($store, [...$member, 'employee_id' => $this->s->employee->id, 'signature' => UploadedFile::fake()->image('sig.png', 300, 100)])->assertSessionHasErrors('employee_id');

    $this->actingAs($this->admin)->post($store, [...$member, 'signature' => UploadedFile::fake()->image('sig.png', 300, 100)])->assertSessionHasNoErrors();
    $row = PublicCaseHandlingUnitMember::query()->sole();
    expect($row->signature_sha256)->toHaveLength(64);
    Storage::disk('local')->assertExists($row->signature_path);

    // One head only.
    $second = handlingStaff($this->s, $this->office, 'HDU-EMP-3', 'Sara Tesfaye');
    $this->actingAs($this->admin)->post($store, ['employee_id' => $second->id, 'responsibility' => 'head', 'effective_from' => now()->toDateString(), 'signature' => UploadedFile::fake()->image('s.png')])->assertSessionHasErrors('responsibility');

    // ADR 0042: a complaint body tied to a work unit is a complaint team, on the teams page.
    $this->actingAs($this->admin)->get(route('public-complaints.teams.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ServiceFeedback/HandlingUnits/Index')->where('kind', 'team')->has('units', 1)->where('units.0.kind', 'team')
            ->where('units.0.members.0.name', 'Abebe Kebede')->where('units.0.members.0.responsibility', 'head')->where('units.0.problems', []));
    $this->actingAs($this->admin)->get(route('public-complaints.units.members.signature', [$unit, $row]))->assertOk();

    // Ending a term keeps the row; the unit then has no members.
    $this->actingAs($this->admin)->post(route('public-complaints.units.members.end', [$unit, $row]), ['reason' => 'Transferred.'])->assertSessionHasNoErrors();
    expect($row->fresh()->status)->toBe('inactive');
    $this->actingAs($this->admin)->get(route('public-complaints.teams.index'))
        ->assertInertia(fn (Assert $page) => $page->has('units.0.members', 0)->where('units.0.problems', fn ($p) => collect($p)->contains('No members serve in the unit.')));
});

it('assigns cases to the handling unit and reaches its members, and offers only designated units', function (): void {
    $this->actingAs($this->admin)->post(route('public-complaints.units.store'), ['organization_id' => $this->s->organization->id, 'organization_unit_id' => $this->office->id, 'case_type' => 'complaint']);
    $unit = PublicCaseHandlingUnit::query()->sole();
    $this->actingAs($this->admin)->post(route('public-complaints.units.members.store', $unit), ['employee_id' => $this->officer->id, 'responsibility' => 'head', 'effective_from' => now()->toDateString(), 'signature' => UploadedFile::fake()->image('sig.png')])->assertSessionHasNoErrors();

    // Only the designated unit is offered, and another unit is refused.
    $this->actingAs($this->admin)->get(route('public-complaints.routing-rules.handlers', ['organization_id' => $this->s->organization->id]))
        ->assertOk()->assertJsonPath('units.0.id', $this->office->id)->assertJsonCount(1, 'units');
    $this->actingAs($this->admin)->post(route('public-complaints.routing-rules.store'), ['organization_id' => $this->s->organization->id, 'submission_type' => 'complaint', 'handler_type' => 'organization_unit', 'handler_id' => $this->s->unit->id])
        ->assertSessionHasErrors('handler_id');

    PublicFeedbackRoutingRule::query()->create(['organization_id' => $this->s->organization->id, 'submission_type' => 'complaint', 'handler_type' => 'organization_unit', 'handler_id' => $this->office->id, 'priority' => 1, 'is_active' => true, 'created_by' => $this->admin->id]);
    $this->post('/service-feedback/'.$this->s->token->token.'/complaint', pfComplete('complaint', ['message' => 'Complaint.']))->assertSessionHasNoErrors();
    $complaint = EmployeeServiceFeedback::query()->where('type', 'complaint')->sole();
    $assignment = $complaint->currentAssignment()->sole();
    expect($assignment->handler_id)->toBe($this->office->id);

    // The member placed in the team beneath the office receives it; the unit's other placed staff do not.
    $placedOnly = handlingStaff($this->s, $this->office, 'HDU-EMP-4', 'Liya Alemu');
    $placedUser = User::factory()->create(['employee_id' => $placedOnly->id]);
    $placedUser->assignRole('Super Admin');
    $recipients = collect(app(PublicFeedbackNotifier::class)->handlerUsers($complaint, $assignment))->pluck('id')->all();
    expect($recipients)->toBe([$this->officerUser->id]);

    $this->actingAs($this->officerUser)->get(route('public-complaints.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('figures.mine', 1));
    $this->actingAs($placedUser)->get(route('public-complaints.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('figures.mine', 0));
});

it('lets only routing administrators of the institution manage handling units', function (): void {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('service_feedback.complaints.view');
    $this->actingAs($viewer)->get(route('public-complaints.units.index'))->assertForbidden();
    $this->actingAs($viewer)->post(route('public-complaints.units.store'), ['organization_id' => $this->s->organization->id, 'organization_unit_id' => $this->office->id, 'case_type' => 'complaint'])->assertForbidden();
    expect(PublicCaseHandlingUnit::query()->count())->toBe(0);
});

it('hands a Tip-off no rule claimed to the staff of the Tip-off unit, corruption included, and the waiting ones once a unit exists', function (): void {
    $org = $this->s->organization;
    $post = fn (string $tipType, string $message) => $this->post(pfOrgTipUrl($org), pfComplete('suggestion', ['message' => $message, 'tip_type' => $tipType]))->assertSessionHasNoErrors();

    // No unit yet: nobody is named, so the Tip-off waits unrouted.
    $post('IMPROPER_PRACTICE', 'Received before the unit existed.');
    $waiting = EmployeeServiceFeedback::query()->where('type', 'suggestion')->sole();
    expect($waiting->status->value)->toBe('unrouted')->and($waiting->currentAssignment()->exists())->toBeFalse();

    // Designating the unit hands the waiting Tip-off to it (ADR 0052).
    $this->actingAs($this->admin)->post(route('tip-offs.units.store'), ['organization_id' => $org->id, 'organization_unit_id' => $this->office->id, 'case_type' => 'suggestion'])->assertSessionHasNoErrors();
    $unit = PublicCaseHandlingUnit::query()->sole();
    expect($waiting->refresh()->status->value)->toBe('assigned')
        ->and($waiting->currentAssignment()->sole()->handler_id)->toBe($this->office->id);
    $this->actingAs($this->admin)->post(route('tip-offs.units.members.store', $unit), ['employee_id' => $this->officer->id, 'responsibility' => 'head', 'effective_from' => now()->toDateString(), 'signature' => UploadedFile::fake()->image('sig.png')])->assertSessionHasNoErrors();
    auth()->logout();

    // New Tip-offs of either type reach the unit on arrival, with no routing rule at all.
    expect(PublicFeedbackRoutingRule::query()->count())->toBe(0);
    $post('CORRUPTION', 'A corruption Tip-off.');
    $post('IMPROPER_PRACTICE', 'An improper practice Tip-off.');
    $tips = EmployeeServiceFeedback::query()->where('type', 'suggestion')->get();
    expect($tips)->toHaveCount(3);
    foreach ($tips as $tip) {
        expect($tip->status->value)->toBe('assigned')
            ->and($tip->currentAssignment()->sole()->handler_id)->toBe($this->office->id);
    }

    // The case list names the staff who serve in the unit as the handler.
    $this->actingAs($this->admin)->get(route('tip-offs.cases.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('entries.total', 3)
        ->where('entries.data.0.handler', 'Complaints Office')
        ->where('entries.data.0.handler_staff', ['Abebe Kebede']));
    // The serving member sees them as theirs.
    $this->actingAs($this->officerUser)->get(route('tip-offs.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('figures.mine', 3));

    // Nothing is left for the catch-up command, and it is safe to run again.
    $this->artisan('tip-offs:route-waiting')->assertSuccessful();
    expect(EmployeeServiceFeedback::query()->where('type', 'suggestion')->where('status', 'unrouted')->count())->toBe(0);
});

it('keeps Tip-off and complaint handling units apart', function (): void {
    // The office receives Tip-offs; complaints have their own unit.
    $tipDesk = OrganizationUnit::query()->create(['organization_id' => $this->s->organization->id, 'code' => 'HDU-TD', 'name_en' => 'Tip-off Desk', 'unit_type' => 'department', 'status' => 'active']);
    $org = $this->s->organization->id;
    $this->actingAs($this->admin)->post(route('tip-offs.units.store'), ['organization_id' => $org, 'organization_unit_id' => $tipDesk->id, 'case_type' => 'suggestion'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('public-complaints.units.store'), ['organization_id' => $org, 'organization_unit_id' => $this->office->id, 'case_type' => 'complaint'])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('tip-offs.routing-rules.handlers', ['organization_id' => $org]))
        ->assertJsonCount(1, 'units')->assertJsonPath('units.0.id', $tipDesk->id);
    $this->actingAs($this->admin)->get(route('public-complaints.routing-rules.handlers', ['organization_id' => $org]))
        ->assertJsonCount(1, 'units')->assertJsonPath('units.0.id', $this->office->id);

    // A Tip-off rule cannot name the complaints unit, and the reverse.
    $this->actingAs($this->admin)->post(route('tip-offs.routing-rules.store'), ['organization_id' => $org, 'submission_type' => 'suggestion', 'handler_type' => 'organization_unit', 'handler_id' => $this->office->id])->assertSessionHasErrors('handler_id');
    $this->actingAs($this->admin)->post(route('public-complaints.routing-rules.store'), ['organization_id' => $org, 'submission_type' => 'complaint', 'handler_type' => 'organization_unit', 'handler_id' => $tipDesk->id])->assertSessionHasErrors('handler_id');
    $this->actingAs($this->admin)->post(route('tip-offs.routing-rules.store'), ['organization_id' => $org, 'submission_type' => 'suggestion', 'handler_type' => 'organization_unit', 'handler_id' => $tipDesk->id])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('tip-offs.units.index'))
        ->assertInertia(fn (Assert $page) => $page->has('units', 1)->where('units.0.case_type', 'suggestion'));
});

it('shows each module its unit board, and keeps the member details for the popups', function (): void {
    $this->actingAs($this->admin)->post(route('tip-offs.units.store'), ['organization_id' => $this->s->organization->id, 'organization_unit_id' => $this->office->id])
        ->assertRedirect(route('tip-offs.units.index'));
    $unit = PublicCaseHandlingUnit::query()->sole();
    $this->actingAs($this->admin)->post(route('tip-offs.units.members.store', $unit), ['employee_id' => $this->officer->id, 'responsibility' => 'head', 'effective_from' => now()->toDateString(), 'signature' => UploadedFile::fake()->image('sig.png')])
        ->assertRedirect(route('tip-offs.units.index'));
    $member = PublicCaseHandlingUnitMember::query()->sole();
    $old = $member->signature_sha256;

    $this->actingAs($this->admin)->get(route('tip-offs.units.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ServiceFeedback/HandlingUnits/Index')->where('caseType', 'suggestion')
            ->where('summary', ['units' => 1, 'members' => 1, 'attention' => 0])
            ->where('units.0.members.0.name', 'Abebe Kebede')->where('units.0.members.0.position', 'Licensing Officer')->where('units.0.members.0.placed_unit', 'Complaints Team')
            ->where('can.designate', true));
    $this->actingAs($this->admin)->get(route('tip-offs.units.index', ['search' => 'nothing-like-this']))->assertInertia(fn (Assert $page) => $page->has('units', 0));
    $this->actingAs($this->admin)->get(route('tip-offs.units.index', ['status' => 'inactive']))->assertInertia(fn (Assert $page) => $page->has('units', 0));

    $this->actingAs($this->admin)->post(route('tip-offs.units.members.update', [$unit, $member]), ['responsibility' => 'officer', 'signature' => UploadedFile::fake()->image('new.png', 400, 120)])->assertSessionHasNoErrors();
    expect($member->fresh()->responsibility)->toBe('officer')->and($member->fresh()->signature_sha256)->not->toBe($old);
    $this->actingAs($this->admin)->patch(route('tip-offs.units.update', $unit), ['description_am' => 'የጥቆማ መቀበያ'])->assertSessionHasNoErrors();
    expect($unit->fresh()->description_am)->toBe('የጥቆማ መቀበያ');
});
it('shows Tip-off units and complaint units on separate pages', function (): void {
    $tipDesk = OrganizationUnit::query()->create(['organization_id' => $this->s->organization->id, 'code' => 'HDU-TD2', 'name_en' => 'Tip-off Desk', 'unit_type' => 'department', 'status' => 'active']);
    $this->actingAs($this->admin)->post(route('tip-offs.units.store'), ['organization_id' => $this->s->organization->id, 'organization_unit_id' => $tipDesk->id, 'case_type' => 'suggestion'])
        ->assertRedirect(route('tip-offs.units.index'));
    $this->actingAs($this->admin)->post(route('public-complaints.units.store'), ['organization_id' => $this->s->organization->id, 'organization_unit_id' => $this->office->id, 'case_type' => 'complaint'])
        ->assertRedirect(route('public-complaints.teams.index'));

    $this->actingAs($this->admin)->get(route('tip-offs.units.index'))
        ->assertInertia(fn (Assert $page) => $page->where('caseType', 'suggestion')->has('units', 1)->where('units.0.unit', 'Tip-off Desk'));
    $this->actingAs($this->admin)->get(route('public-complaints.teams.index'))
        ->assertInertia(fn (Assert $page) => $page->where('caseType', 'complaint')->has('units', 1)->where('units.0.unit', 'Complaints Office'));
    $this->actingAs($this->admin)->get('/feedback-admin/handling-units')->assertRedirect('/tip-off-admin/units');
});

it('gives each module its own unit address, and a unit answers only at its own', function (): void {
    expect(route('service-feedback.units.index', [], false))->toBe('/feedback-admin/units')
        ->and(route('tip-offs.units.index', [], false))->toBe('/tip-off-admin/units')
        ->and(route('public-complaints.units.index', [], false))->toBe('/complaint-admin/units');

    $this->actingAs($this->admin)->post(route('service-feedback.units.store'), ['organization_id' => $this->s->organization->id, 'organization_unit_id' => $this->office->id])
        ->assertRedirect(route('service-feedback.units.index'));
    $feedbackUnit = PublicCaseHandlingUnit::query()->sole();
    expect($feedbackUnit->case_type)->toBe('feedback');
    $this->actingAs($this->admin)->get(route('service-feedback.units.index'))
        ->assertInertia(fn (Assert $page) => $page->where('caseType', 'feedback')->has('units', 1));
    $this->actingAs($this->admin)->get(route('tip-offs.units.index'))->assertInertia(fn (Assert $page) => $page->has('units', 0));

    // The feedback unit is not reachable through the Tip-off or complaint address.
    $member = ['employee_id' => $this->officer->id, 'responsibility' => 'head', 'effective_from' => now()->toDateString(), 'signature' => UploadedFile::fake()->image('sig.png')];
    $this->actingAs($this->admin)->post(route('tip-offs.units.members.store', $feedbackUnit), $member)->assertNotFound();
    $this->actingAs($this->admin)->patch(route('public-complaints.units.update', $feedbackUnit), ['status' => 'inactive'])->assertNotFound();
    $this->actingAs($this->admin)->post(route('service-feedback.units.members.store', $feedbackUnit), $member)->assertRedirect(route('service-feedback.units.index'));

    // A feedback unit never receives routed Tip-offs or complaints.
    $this->actingAs($this->admin)->get(route('public-complaints.routing-rules.handlers', ['organization_id' => $this->s->organization->id]))
        ->assertJsonCount(3, 'units');
});

it('lists the selected unit staff, including units beneath it, for the add-member popup', function (): void {
    $this->actingAs($this->admin)->post(route('public-complaints.units.store'), ['organization_id' => $this->s->organization->id, 'organization_unit_id' => $this->office->id]);
    $unit = PublicCaseHandlingUnit::query()->sole();
    $inOffice = handlingStaff($this->s, $this->office, 'HDU-EMP-5', 'Meron Haile');

    // The office's own staff and the team's beneath it; never the employee of another unit.
    $this->actingAs($this->admin)->get(route('public-complaints.units.staff', $unit))->assertOk()
        ->assertJsonPath('data', fn ($rows) => collect($rows)->pluck('name')->sort()->values()->all() === ['Abebe Kebede', 'Meron Haile'])
        ->assertJsonFragment(['position' => 'Licensing Officer', 'unit' => 'Complaints Team']);

    // A member is no longer offered.
    $this->actingAs($this->admin)->post(route('public-complaints.units.members.store', $unit), ['employee_id' => $inOffice->id, 'responsibility' => 'head', 'effective_from' => now()->toDateString(), 'signature' => UploadedFile::fake()->image('sig.png')])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->get(route('public-complaints.units.staff', $unit))->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Abebe Kebede');
    $this->actingAs($this->admin)->get(route('tip-offs.units.staff', $unit))->assertNotFound();
});

it('lets only the unit members work its case, and its head hand the case to one member', function (): void {
    foreach (['service_feedback.resolve'] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    $handler = Role::findOrCreate('Public Feedback Handler', 'web');
    $handler->syncPermissions(['service_feedback.view', 'service_feedback.tip_offs.view', 'service_feedback.complaints.view', 'service_feedback.complaints.review', 'service_feedback.resolve', 'service_feedback.view_employee_target', 'service_feedback.view_organization_target']);
    $org = $this->s->organization->id;
    $scoped = function (Employee $employee) use ($handler, $org): User {
        $user = User::factory()->create(['employee_id' => $employee->id]);
        $user->assignRole($handler);
        UserOrganizationScope::query()->create(['user_id' => $user->id, 'organization_id' => $org, 'scope_type' => 'self', 'is_active' => true]);

        return $user;
    };
    $officerEmployee = handlingStaff($this->s, $this->office, 'HDU-EMP-6', 'Kebede Alemu');
    $outsiderEmployee = handlingStaff($this->s, $this->office, 'HDU-EMP-7', 'Tigist Bekele');
    $head = $this->officerUser;
    $head->syncRoles([$handler]);
    UserOrganizationScope::query()->create(['user_id' => $head->id, 'organization_id' => $org, 'scope_type' => 'self', 'is_active' => true]);
    $officer = $scoped($officerEmployee);
    $outsider = $scoped($outsiderEmployee);

    $this->actingAs($this->admin)->post(route('public-complaints.units.store'), ['organization_id' => $org, 'organization_unit_id' => $this->office->id]);
    $unit = PublicCaseHandlingUnit::query()->sole();
    foreach ([[$this->officer, 'head'], [$officerEmployee, 'officer']] as [$employee, $responsibility]) {
        $this->actingAs($this->admin)->post(route('public-complaints.units.members.store', $unit), ['employee_id' => $employee->id, 'responsibility' => $responsibility, 'effective_from' => now()->toDateString(), 'signature' => UploadedFile::fake()->image('s.png')])->assertSessionHasNoErrors();
    }
    PublicFeedbackRoutingRule::query()->create(['organization_id' => $org, 'submission_type' => 'complaint', 'handler_type' => 'organization_unit', 'handler_id' => $this->office->id, 'priority' => 1, 'is_active' => true, 'created_by' => $this->admin->id]);
    $this->post('/service-feedback/'.$this->s->token->token.'/complaint', pfComplete('complaint', ['message' => 'Complaint.']))->assertSessionHasNoErrors();
    $complaint = EmployeeServiceFeedback::query()->where('type', 'complaint')->sole();
    $show = route('public-complaints.cases.show', ['submission' => $complaint->id]);
    $transition = route('public-complaints.cases.transition', ['submission' => $complaint->id]);

    // A colleague who is not a member neither sees it in any list nor opens or works it.
    $this->actingAs($outsider)->get(route('public-complaints.cases.index'))->assertInertia(fn (Assert $page) => $page->where('entries.total', 0));
    $this->actingAs($outsider)->get(route('public-complaints.dashboard'))->assertInertia(fn (Assert $page) => $page->where('figures.total', 0));
    $this->actingAs($outsider)->get(route('public-complaints.unrouted'))->assertInertia(fn (Assert $page) => $page->where('entries.total', 0));
    $this->actingAs($outsider)->get($show)->assertForbidden();
    $this->actingAs($outsider)->post($transition, ['status' => 'under_review'])->assertForbidden();
    // The unit's members do see it.
    $this->actingAs($officer)->get(route('public-complaints.cases.index'))->assertInertia(fn (Assert $page) => $page->where('entries.total', 1));

    // The head sees the members to hand it to, and hands it to the officer; level and deadline stay.
    $this->actingAs($head)->get($show)->assertInertia(fn (Assert $page) => $page->where('delegateOptions', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([(string) $head->id, (string) $officer->id])->sort()->values()->all()));
    $assign = route('public-complaints.cases.assign', ['submission' => $complaint->id]);
    $this->actingAs($head)->post($assign, ['handler_type' => 'user', 'handler_id' => (string) $outsider->id])->assertForbidden();
    $this->actingAs($head)->post($assign, ['handler_type' => 'user', 'handler_id' => (string) $officer->id])->assertSessionHasNoErrors();
    $current = $complaint->currentAssignment()->sole();
    expect($current->handler_id)->toBe((string) $officer->id)->and($current->level)->toBe(1);

    // Handed over, it stays in the head's list and the officer's; never the outsider's.
    $this->actingAs($head)->get(route('public-complaints.cases.index'))->assertInertia(fn (Assert $page) => $page->where('entries.total', 1));
    $this->actingAs($officer)->get(route('public-complaints.dashboard'))->assertInertia(fn (Assert $page) => $page->where('figures.total', 1)->where('figures.mine', 1));

    // Now the officer works it; the head can still follow; the outsider cannot.
    $this->actingAs($outsider)->post($transition, ['status' => 'under_review'])->assertForbidden();
    $this->actingAs($officer)->post($transition, ['status' => 'under_review'])->assertSessionHasNoErrors();
    $this->actingAs($head)->post($transition, ['status' => 'resolved', 'reason' => 'Done.'])->assertSessionHasNoErrors();
    expect($complaint->fresh()->status->value)->toBe('resolved');
});

it('sets up complaint committees, teams and the directorate on their own pages, one directorate per institution', function (): void {
    // ADR 0042 (owner 2026-11-29): some institutions hear complaints through a committee, some a team, some a directorate.
    $org = $this->s->organization->id;
    $directorate = OrganizationUnit::query()->create(['organization_id' => $org, 'code' => 'HDU-DIR', 'name_en' => 'Complaint Directorate', 'unit_type' => 'department', 'status' => 'active']);
    $other = OrganizationUnit::query()->create(['organization_id' => $org, 'code' => 'HDU-DIR2', 'name_en' => 'Second Directorate', 'unit_type' => 'department', 'status' => 'active']);
    $store = route('public-complaints.units.store');

    $this->actingAs($this->admin)->post($store, ['organization_id' => $org, 'kind' => 'committee', 'name_am' => 'ቅሬታ ሰሚ ኮሚቴ'])->assertRedirect(route('public-complaints.units.index'));
    $this->actingAs($this->admin)->post($store, ['organization_id' => $org, 'kind' => 'team', 'organization_unit_id' => $this->office->id])->assertRedirect(route('public-complaints.teams.index'));
    // A team or directorate needs a work unit; a committee never takes one.
    $this->actingAs($this->admin)->post($store, ['organization_id' => $org, 'kind' => 'directorate'])->assertSessionHasErrors('organization_unit_id');
    $this->actingAs($this->admin)->post($store, ['organization_id' => $org, 'kind' => 'directorate', 'organization_unit_id' => $directorate->id])->assertRedirect(route('public-complaints.directorate.index'));
    $this->actingAs($this->admin)->post($store, ['organization_id' => $org, 'kind' => 'directorate', 'organization_unit_id' => $other->id])->assertSessionHasErrors('organization_unit_id');
    $this->actingAs($this->admin)->post($store, ['organization_id' => $org, 'kind' => 'board', 'organization_unit_id' => $other->id])->assertSessionHasErrors('kind');
    // Tip-off units have no kind.
    $this->actingAs($this->admin)->post(route('tip-offs.units.store'), ['organization_id' => $org, 'kind' => 'team', 'organization_unit_id' => $other->id])->assertSessionHasErrors('kind');

    $directorateRow = PublicCaseHandlingUnit::query()->where('kind', 'directorate')->sole();
    expect($directorateRow->stage)->toBe('first_instance')
        ->and(PublicCaseHandlingUnit::query()->where('kind', 'committee')->sole()->organization_unit_id)->toBeNull();

    $this->actingAs($this->admin)->get(route('public-complaints.units.index'))
        ->assertInertia(fn (Assert $page) => $page->where('kind', 'committee')->has('units', 1)->where('units.0.kind', 'committee')->where('units.0.unit', 'ቅሬታ ሰሚ ኮሚቴ'));
    $this->actingAs($this->admin)->get(route('public-complaints.teams.index'))
        ->assertInertia(fn (Assert $page) => $page->where('kind', 'team')->has('units', 1)->where('units.0.unit', 'Complaints Office')->where('stageGaps', []));
    $this->actingAs($this->admin)->get(route('public-complaints.directorate.index'))
        ->assertInertia(fn (Assert $page) => $page->where('kind', 'directorate')->has('units', 1)->where('units.0.unit', 'Complaint Directorate'));
    expect(route('public-complaints.teams.index', [], false))->toBe('/complaint-admin/teams')
        ->and(route('public-complaints.directorate.index', [], false))->toBe('/complaint-admin/directorate');

    // The routing rules of complaints offer the team and the directorate as handlers, and the committee.
    $this->actingAs($this->admin)->get(route('public-complaints.routing-rules.handlers', ['organization_id' => $org]))
        ->assertJsonCount(2, 'units')->assertJsonCount(1, 'committees');

    // Switching the directorate off frees the place; a second one cannot be switched back on beside a new one.
    $this->actingAs($this->admin)->patch(route('public-complaints.units.update', $directorateRow), ['status' => 'inactive'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post($store, ['organization_id' => $org, 'kind' => 'directorate', 'organization_unit_id' => $other->id])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->patch(route('public-complaints.units.update', $directorateRow), ['status' => 'active'])->assertSessionHasErrors('status');
});
