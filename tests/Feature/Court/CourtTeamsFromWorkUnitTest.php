<?php

declare(strict_types=1);

use App\Models\OrganizationType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Court\Application\Services\WorkUnit\CourtWorkUnitService;
use Modules\Court\Domain\Models\CourtStaffMember;
use Modules\Court\Domain\Models\Team;
use Tests\Support\GrievanceScenario as Scenario;

/*
| A court team is formed from the staff of the court's work unit (ADR 0049)
| and from nobody else: not from another work unit, and not from an account
| that reaches the court only through a role.
*/

beforeEach(function (): void {
    $type = OrganizationType::query()->firstOrCreate(['code' => 'CRTT'], ['name_en' => 'Test type']);
    $this->institution = Scenario::org($type, 'Public Service Bureau');
    $this->courtUnit = Scenario::unit($this->institution, 'directorate', 'Administrative Court');
    $this->otherUnit = Scenario::unit($this->institution, 'directorate', 'Finance');

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::query()->firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));

    $this->service = app(CourtWorkUnitService::class);
    $this->designation = $this->service->designate($this->admin, (string) $this->courtUnit->id);

    $this->judge = Scenario::user(Scenario::employee($this->institution, $this->courtUnit), []);
    $this->registrar = Scenario::user(Scenario::employee($this->institution, $this->courtUnit), []);
    $this->service->assign($this->designation, $this->admin, ['employee_id' => $this->judge->employee_id, 'responsibility' => 'bench_chair']);
    $this->registrarSeat = $this->service->assign($this->designation, $this->admin, ['employee_id' => $this->registrar->employee_id, 'responsibility' => 'registrar']);

    // Someone of another work unit who reaches the court through a role only.
    $role = Role::query()->create(['name' => 'Court reader '.uniqid(), 'guard_name' => 'web', 'scope_type' => 'global']);
    $role->givePermissionTo(['court.cases.view']);
    $this->outsider = Scenario::user(Scenario::employee($this->institution, $this->otherUnit), []);
    $this->outsider->assignRole($role);
    CourtStaffMember::provision($this->outsider);
});

it('offers only the staff of the court work unit, each with the position held there', function (): void {
    $this->actingAs($this->admin)->get(route('court.teams.create'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Court/Teams/Create')
            ->has('users', 2)
            // Listed by name; compared by person.
            ->where('users', fn ($users): bool => collect($users)->pluck('position', 'id')->sortKeys()->all()
                === collect([$this->judge->id => 'bench_chair', $this->registrar->id => 'registrar'])->sortKeys()->all()));

    $this->actingAs($this->admin)->get(route('court.teams.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('staff_count', 2));
});

it('refuses a leader or a member who is not staff of the court work unit', function (): void {
    $this->actingAs($this->admin)->post(route('court.teams.store'), ['name' => 'First bench', 'team_leader_id' => $this->outsider->id])
        ->assertSessionHasErrors(['team_leader_id' => __('court::teams.errors.not_work_unit_staff')]);
    expect(Team::query()->count())->toBe(0);

    $this->actingAs($this->admin)->post(route('court.teams.store'), ['name' => 'First bench', 'team_leader_id' => $this->judge->id])
        ->assertRedirect(route('court.teams.index'))->assertSessionHasNoErrors();
    $team = Team::query()->sole();
    expect($team->users()->pluck('court_staff.id')->all())->toBe([$this->judge->id]);

    $this->actingAs($this->admin)->patch(route('court.teams.users.update', $team), ['users' => [$this->judge->id, $this->outsider->id]])
        ->assertSessionHasErrors(['users' => __('court::teams.errors.not_work_unit_staff')]);
    $this->actingAs($this->admin)->patch(route('court.teams.users.update', $team), ['users' => [$this->judge->id, $this->registrar->id]])
        ->assertSessionHasNoErrors();

    expect($team->users()->orderBy('court_staff.id')->pluck('court_staff.id')->all())->toBe([$this->judge->id, $this->registrar->id]);
});

it('takes a person out of their team, and out of leading it, when they stop being court staff', function (): void {
    $team = Team::query()->create(['name' => 'Registry', 'team_leader_id' => $this->registrar->id]);
    $team->users()->sync([$this->registrar->id, $this->judge->id]);

    $this->service->end($this->registrarSeat, $this->admin);

    expect($team->refresh()->team_leader_id)->toBeNull()
        ->and($team->users()->pluck('court_staff.id')->all())->toBe([$this->judge->id]);

    $this->actingAs($this->admin)->get(route('court.teams.edit', $team))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('users', 1)->where('users.0.id', $this->judge->id));
});

it('keeps teams flat: a team is a group of the staff, not a work unit with a parent', function (): void {
    $bench = Team::query()->create(['name' => 'First bench']);

    $this->actingAs($this->admin)->get(route('court.teams.create'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('teams'));
    $this->actingAs($this->admin)->get(route('court.teams.edit', $bench))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('teams')->missing('team.parent_id'));
    $this->actingAs($this->admin)->get(route('court.teams.show', $bench))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('team.parent_name'));

    // A parent sent anyway is ignored: nothing is stored.
    $this->actingAs($this->admin)->post(route('court.teams.store'), ['name' => 'Registry', 'parent_id' => $bench->id])
        ->assertRedirect(route('court.teams.index'))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->patch(route('court.teams.update', $bench), ['name' => 'First bench', 'parent_id' => Team::query()->where('name', 'Registry')->value('id')])
        ->assertSessionHasNoErrors();

    expect(DB::table('court_teams')->whereNotNull('parent_id')->count())->toBe(0)
        ->and(__('court::teams.labels.parent'))->toBe('court::teams.labels.parent');
});

it('has nobody to form a team from while the court work unit has no assigned staff', function (): void {
    $this->service->setStatus($this->designation, 'inactive');

    $this->actingAs($this->admin)->get(route('court.teams.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('staff_count', 0));
    $this->actingAs($this->admin)->get(route('court.teams.create'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('users', 0));
    $this->actingAs($this->admin)->post(route('court.teams.store'), ['name' => 'Bench', 'team_leader_id' => $this->judge->id])
        ->assertSessionHasErrors('team_leader_id');
});
