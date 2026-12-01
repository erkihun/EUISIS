<?php

declare(strict_types=1);

use App\Enums\AssignmentStatus;
use App\Models\EmployeeAssignment;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Court\Application\Services\WorkUnit\CourtWorkUnitService;
use Modules\Court\Contracts\CourtWorkUnitSeats;
use Modules\Court\Domain\Models\CourtStaffMember;
use Modules\Court\Domain\Models\CourtWorkUnit;
use Modules\Court\Domain\Models\CourtWorkUnitMember;
use Tests\Support\GrievanceScenario as Scenario;

/*
| ADR 0049: the court is a work unit of its institution. An existing unit is
| chosen as the court, and employees placed in it are assigned a court
| responsibility that gives their account the matching court permissions.
*/

beforeEach(function (): void {
    $type = OrganizationType::query()->firstOrCreate(['code' => 'CRTT'], ['name_en' => 'Test type']);
    $this->institution = Scenario::org($type, 'Public Service Bureau');
    $this->courtUnit = Scenario::unit($this->institution, 'directorate', 'Administrative Court');
    $this->registry = Scenario::unit($this->institution, 'team', 'Court Registry', $this->courtUnit);
    $this->otherUnit = Scenario::unit($this->institution, 'directorate', 'Finance');

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::query()->firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));

    $this->service = app(CourtWorkUnitService::class);
    $this->seats = app(CourtWorkUnitSeats::class);
});

function courtUnitDesignated(object $test): CourtWorkUnit
{
    return $test->service->designate($test->admin, (string) $test->courtUnit->id);
}

it('chooses an existing work unit as the court and creates nothing in the structure', function (): void {
    $before = OrganizationUnit::query()->count();

    $this->actingAs($this->admin)->post(route('court.work-unit.store'), [
        'organization_id' => $this->institution->id, 'organization_unit_id' => $this->courtUnit->id,
    ])->assertRedirect(route('court.work-unit.index'));

    $designation = CourtWorkUnit::query()->sole();
    expect($designation->organization_unit_id)->toBe($this->courtUnit->id)
        ->and($designation->organization_id)->toBe($this->institution->id)
        ->and($designation->status)->toBe('active')
        ->and(OrganizationUnit::query()->count())->toBe($before);
});

it('refuses a work unit of another institution than the one chosen', function (): void {
    $type = OrganizationType::query()->firstOrCreate(['code' => 'CRTT'], ['name_en' => 'Test type']);
    $elsewhere = Scenario::unit(Scenario::org($type, 'Another Bureau'), 'team', 'Somewhere');

    $this->actingAs($this->admin)->post(route('court.work-unit.store'), [
        'organization_id' => $this->institution->id, 'organization_unit_id' => $elsewhere->id,
    ])->assertSessionHasErrors('organization_unit_id');

    expect(CourtWorkUnit::query()->count())->toBe(0);
});

it('assigns only employees placed in the work unit or beneath it', function (): void {
    $designation = courtUnitDesignated($this);
    $judge = Scenario::employee($this->institution, $this->courtUnit);
    $clerk = Scenario::employee($this->institution, $this->registry);
    $outsider = Scenario::employee($this->institution, $this->otherUnit);

    $this->service->assign($designation, $this->admin, ['employee_id' => $judge->id, 'responsibility' => 'judge']);
    $this->service->assign($designation, $this->admin, ['employee_id' => $clerk->id, 'responsibility' => 'registrar']);

    expect($designation->members()->where('status', 'active')->count())->toBe(2)
        ->and(fn () => $this->service->assign($designation, $this->admin, ['employee_id' => $outsider->id, 'responsibility' => 'judge']))
        ->toThrow(ValidationException::class, __('court::work_unit.errors.outside_unit'))
        ->and(fn () => $this->service->assign($designation, $this->admin, ['employee_id' => $judge->id, 'responsibility' => 'information_verifier']))
        ->toThrow(ValidationException::class, __('court::work_unit.errors.already_assigned'));
});

it('keeps one president and lets nobody assign themselves', function (): void {
    $designation = courtUnitDesignated($this);
    $first = Scenario::employee($this->institution, $this->courtUnit);
    $second = Scenario::employee($this->institution, $this->courtUnit);
    $this->service->assign($designation, $this->admin, ['employee_id' => $first->id, 'responsibility' => 'presiding_judge']);

    expect(fn () => $this->service->assign($designation, $this->admin, ['employee_id' => $second->id, 'responsibility' => 'presiding_judge']))
        ->toThrow(ValidationException::class, __('court::work_unit.errors.president_taken'));

    $administrator = Scenario::user(Scenario::employee($this->institution, $this->courtUnit), ['court.work-unit.manage']);
    expect(fn () => $this->service->assign($designation, $administrator, ['employee_id' => $administrator->employee_id, 'responsibility' => 'presiding_judge']))
        ->toThrow(ValidationException::class, __('court::work_unit.errors.own_assignment'));
});

it('gives the assigned employee the court permissions of the responsibility, and the court opens', function (): void {
    $designation = courtUnitDesignated($this);
    $account = Scenario::user(Scenario::employee($this->institution, $this->courtUnit), []);

    $this->actingAs($account)->get(route('court.cases.index'))->assertForbidden();

    $this->service->assign($designation, $this->admin, ['employee_id' => $account->employee_id, 'responsibility' => 'judge']);

    expect($this->seats->permissionsFor($account))->toContain('court.judge', 'court.cases.view', 'court.bench-notes.create')
        ->not->toContain('dashboard.view', 'court.work-unit.manage', 'court.decision.approve')
        ->and($account->can('court.judge'))->toBeTrue()
        ->and($account->can('court.decision.approve'))->toBeFalse()
        // The court lists its staff from their court records: made at once, not on the first visit.
        ->and(CourtStaffMember::query()->whereKey($account->id)->exists())->toBeTrue();

    $this->actingAs($account)->get(route('court.cases.index'))->assertOk();
    $member = CourtStaffMember::query()->findOrFail($account->id);
    expect($member->hasPermission('cases.view'))->toBeTrue()
        ->and($member->hasRole('judge'))->toBeTrue()
        ->and($member->hasPermission('work-unit.manage'))->toBeFalse();
    // No right to manage the work unit comes with the bench.
    $this->actingAs($account)->get(route('court.work-unit.index'))->assertRedirect(route('court.dashboard'));
});

it('ends the permissions the day the employee is transferred out, and closes the assignment', function (): void {
    $designation = courtUnitDesignated($this);
    $account = Scenario::user(Scenario::employee($this->institution, $this->courtUnit), []);
    $this->service->assign($designation, $this->admin, ['employee_id' => $account->employee_id, 'responsibility' => 'registrar']);
    expect($this->seats->permissionsFor($account))->not->toBeEmpty();

    EmployeeAssignment::query()->where('employee_id', $account->employee_id)->update(['organization_unit_id' => $this->otherUnit->id]);
    $this->seats->flush();

    expect($this->seats->permissionsFor($account->fresh()))->toBe([])
        ->and($this->service->endAssignmentsOfThoseWhoLeft($designation))->toBe(1);
    $member = CourtWorkUnitMember::query()->sole();
    expect($member->status)->toBe('ended')
        ->and($member->end_reason)->toBe('left_unit')
        ->and($member->effective_to?->toDateString())->toBe(now()->toDateString());
});

it('gives nothing while the work unit is set aside or after the assignment is ended', function (): void {
    $designation = courtUnitDesignated($this);
    $account = Scenario::user(Scenario::employee($this->institution, $this->courtUnit), []);
    $member = $this->service->assign($designation, $this->admin, ['employee_id' => $account->employee_id, 'responsibility' => 'information_verifier']);

    $this->service->setStatus($designation, 'inactive');
    expect($this->seats->permissionsFor($account))->toBe([]);

    $this->service->setStatus($designation, 'active');
    expect($this->seats->permissionsFor($account))->toContain('court.create.inspections');

    $this->actingAs($this->admin)->post(route('court.work-unit.members.end', $member->id))->assertRedirect(route('court.work-unit.index'));
    $this->seats->flush();
    expect($this->seats->permissionsFor($account))->toBe([])
        ->and($member->fresh()->status)->toBe('ended')
        ->and(CourtWorkUnitMember::query()->count())->toBe(1);
});

it('moves the court to another work unit: staff placed there stay, the rest end', function (): void {
    $designation = courtUnitDesignated($this);
    $stays = Scenario::employee($this->institution, $this->registry);
    $leaves = Scenario::employee($this->institution, $this->courtUnit);
    $this->service->assign($designation, $this->admin, ['employee_id' => $stays->id, 'responsibility' => 'registrar']);
    $this->service->assign($designation, $this->admin, ['employee_id' => $leaves->id, 'responsibility' => 'judge']);

    $moved = $this->service->designate($this->admin, (string) $this->registry->id);

    expect($designation->fresh()->status)->toBe('inactive')
        ->and($moved->status)->toBe('active')
        ->and(CourtWorkUnit::query()->where('status', 'active')->count())->toBe(1)
        ->and($moved->members()->where('status', 'active')->pluck('employee_id')->all())->toBe([$stays->id])
        ->and(CourtWorkUnitMember::query()->where('employee_id', $leaves->id)->value('end_reason'))->toBe('unit_changed');
});

it('shows the work unit, its staff and the employees still to assign', function (): void {
    $designation = courtUnitDesignated($this);
    $judge = Scenario::employee($this->institution, $this->courtUnit);
    $unassigned = Scenario::employee($this->institution, $this->registry);
    Scenario::employee($this->institution, $this->otherUnit);
    $this->service->assign($designation, $this->admin, ['employee_id' => $judge->id, 'responsibility' => 'judge']);

    $this->actingAs($this->admin)->get(route('court.work-unit.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Court/WorkUnit/Index')
            ->where('work_unit.unit.id', $this->courtUnit->id)
            ->where('work_unit.staff_in_unit', 2)
            ->has('members', 1)
            ->where('members.0.employee.id', $judge->id)
            ->where('members.0.responsibility', 'judge')
            ->where('members.0.has_account', false)
            ->where('can.designate', true)
            ->where('options.responsibilities', CourtWorkUnitMember::responsibilities()));

    $this->actingAs($this->admin)->getJson(route('court.work-unit.candidates'))
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $unassigned->id);

    $this->actingAs($this->admin)->getJson(route('court.work-unit.units', ['organization_id' => $this->institution->id]))
        ->assertOk()->assertJsonCount(3)
        ->assertJsonFragment(['id' => $this->registry->id, 'parent_en' => 'Administrative Court']);
});

it('changes a responsibility over HTTP and keeps the page for those who may manage it', function (): void {
    $designation = courtUnitDesignated($this);
    $employee = Scenario::employee($this->institution, $this->courtUnit);
    $member = $this->service->assign($designation, $this->admin, ['employee_id' => $employee->id, 'responsibility' => 'judge']);

    $this->actingAs($this->admin)->patch(route('court.work-unit.members.update', $member->id), ['responsibility' => 'presiding_judge'])
        ->assertRedirect(route('court.work-unit.index'));
    expect($member->fresh()->responsibility)->toBe('presiding_judge');

    $this->actingAs($this->admin)->patch(route('court.work-unit.members.update', $member->id), ['responsibility' => 'chief'])
        ->assertSessionHasErrors('responsibility');

    // A court account without the permission is sent back to the court dashboard.
    $role = Role::query()->create(['name' => 'Court reader '.uniqid(), 'guard_name' => 'web', 'scope_type' => 'global']);
    $role->givePermissionTo(['court.cases.view']);
    $reader = User::factory()->create();
    $reader->assignRole($role);
    $this->actingAs($reader)->get(route('court.work-unit.index'))->assertRedirect(route('court.dashboard'));
    $this->actingAs($reader)->post(route('court.work-unit.members.store', $designation->id), ['employee_id' => $employee->id, 'responsibility' => 'judge'])
        ->assertRedirect(route('court.dashboard'));
});

it('counts an assignment only while the employee is in active service', function (): void {
    $designation = courtUnitDesignated($this);
    $account = Scenario::user(Scenario::employee($this->institution, $this->courtUnit), []);
    $this->service->assign($designation, $this->admin, ['employee_id' => $account->employee_id, 'responsibility' => 'judge']);

    EmployeeAssignment::query()->where('employee_id', $account->employee_id)->update(['assignment_status' => AssignmentStatus::Closed->value, 'is_current' => false]);
    $this->seats->flush();

    expect($this->seats->permissionsFor($account->fresh()))->toBe([]);
});

/*
| The positions are those of the court's approved structure study (Megabit 2017 E.C.):
| the bench, the bench services team and the information and technology team.
*/

it('offers the positions of the approved structure, each with permissions that exist', function (): void {
    expect(CourtWorkUnitMember::responsibilities())->toBe([
        'presiding_judge', 'bench_chair', 'judge',
        'bench_service_lead', 'registrar', 'court_clerk', 'bench_assistant', 'reception',
        'information_lead', 'information_verifier', 'records_officer', 'data_encoder',
    ]);

    $known = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
    foreach (CourtWorkUnitMember::responsibilities() as $position) {
        $permissions = CourtWorkUnitMember::permissionsOf($position);
        expect($permissions)->not->toBeEmpty($position)
            ->and(array_values(array_diff($permissions, $known)))->toBe([], "{$position} names an unknown permission")
            ->and(__("court::work_unit.responsibilities.{$position}"))->not->toStartWith('court::')
            ->and(__("court::work_unit.duties.{$position}"))->not->toStartWith('court::');
    }
    expect(CourtWorkUnitMember::permissionsOf('nobody'))->toBe([]);
});

it('gives each position what its duties in the structure need and no more', function (): void {
    $of = fn (string $position): array => CourtWorkUnitMember::permissionsOf($position);

    // The presiding judge leads the court and assigns its staff; a bench chair gives cases to the bench's judges.
    expect($of('presiding_judge'))->toContain('court.judge', 'court.decision.approve', 'court.cases.assign', 'court.work-unit.manage')
        ->and($of('bench_chair'))->toContain('court.judge', 'court.cases.assign.member')->not->toContain('court.decision.approve', 'court.work-unit.manage')
        ->and($of('judge'))->toContain('court.judge', 'court.decision.create')->not->toContain('court.cases.assign.member')
        // The registry opens files; the clerk prepares letters; neither sits on the bench.
        ->and($of('registrar'))->toContain('court.cases.create', 'court.cases.review')->not->toContain('court.judge', 'court.decision.create')
        ->and($of('bench_service_lead'))->toEqualCanonicalizing($of('registrar'))
        ->and($of('court_clerk'))->toContain('court.letters.create', 'court.file.create')->not->toContain('court.cases.create', 'court.letters.approve', 'court.judge')
        // Reading only.
        ->and(array_values(array_diff($of('reception'), ['court.cases.view', 'court.hearing.view', 'court.applicants.view'])))->toBe([])
        ->and(array_filter($of('bench_assistant'), fn (string $p): bool => ! str_ends_with($p, '.view') && ! str_contains($p, '.view.') && $p !== 'dashboard.view'))->toBe([])
        // The information and technology team.
        ->and($of('information_verifier'))->toContain('court.create.inspections', 'court.inspection-findings.manage')->not->toContain('court.judge')
        ->and($of('information_lead'))->toContain('court.settings.manage', 'court.cases.types', 'court.work-unit.manage')->not->toContain('court.judge')
        ->and($of('data_encoder'))->toContain('court.cases.create', 'court.cases.edit')->not->toContain('court.cases.delete', 'court.decision.create')
        ->and($of('records_officer'))->toContain('court.file.create')->not->toContain('court.cases.create');
});

it('lets the presiding judge assign the staff and counts the bench chairs among the judges', function (): void {
    $designation = courtUnitDesignated($this);
    $presiding = Scenario::user(Scenario::employee($this->institution, $this->courtUnit), []);
    $this->service->assign($designation, $this->admin, ['employee_id' => $presiding->employee_id, 'responsibility' => 'presiding_judge']);
    expect($this->service->problems($designation))->toContain('court::work_unit.problems.few_judges', 'court::work_unit.problems.no_registrar');

    $chair = Scenario::employee($this->institution, $this->courtUnit);
    $judge = Scenario::employee($this->institution, $this->courtUnit);
    $lead = Scenario::employee($this->institution, $this->registry);
    // The presiding judge, through the assignment alone, opens the page and assigns the others.
    foreach ([[$chair, 'bench_chair'], [$judge, 'judge'], [$lead, 'bench_service_lead']] as [$employee, $position]) {
        $this->actingAs($presiding)->post(route('court.work-unit.members.store', $designation->id), ['employee_id' => $employee->id, 'responsibility' => $position])
            ->assertRedirect(route('court.work-unit.index'))->assertSessionHasNoErrors();
    }

    expect($this->service->problems($designation))->toBe([]);
    $this->actingAs($presiding)->get(route('court.work-unit.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('members.0.responsibility', 'presiding_judge')
            ->where('members.0.is_self', true)
            ->where('members.1.responsibility', 'bench_chair')
            ->where('options.position_groups.bench', ['presiding_judge', 'bench_chair', 'judge'])
            ->has('options.position_groups.bench_services', 5)
            ->has('options.position_groups.information', 4));
});
