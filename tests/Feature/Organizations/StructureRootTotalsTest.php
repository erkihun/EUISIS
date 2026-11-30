<?php

declare(strict_types=1);

use App\Enums\AssignmentStatus;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\HierarchyVersion;
use App\Models\Organization;
use App\Models\OrganizationEdge;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Services\Dashboard\DashboardScopeService;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
| ADR 0045: the first institution of a structure version shows the total of
| every institution under it, and a draft version is used until one is
| approved, with a warning that it must be approved.
*/

beforeEach(function (): void {
    foreach (['organizations.view', 'organizations.viewAny'] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    Role::findOrCreate('SR Viewer', 'web')->givePermissionTo(['organizations.view', 'organizations.viewAny']);

    $type = OrganizationType::query()->create(['code' => 'SR-TYPE', 'name_en' => 'Root Totals Type']);
    $make = fn (string $code, string $name): Organization => Organization::query()->create([
        'organization_type_id' => $type->id, 'code' => $code, 'name_en' => $name, 'status' => 'active',
    ]);

    $this->city = $make('SR-CITY', 'City Administration');
    $this->bureau = $make('SR-BUR', 'Health Bureau');
    $this->subcity = $make('SR-SUB', 'Sub-city');
    $this->woreda = $make('SR-WOR', 'Woreda 01');
    $this->outsider = $make('SR-OUT', 'Not In The Structure');

    $this->draft = HierarchyVersion::query()->create([
        'version_name' => 'SR draft', 'status' => 'draft', 'effective_from' => now()->toDateString(),
    ]);

    foreach ([[$this->city, $this->bureau], [$this->city, $this->subcity], [$this->subcity, $this->woreda]] as [$parent, $child]) {
        OrganizationEdge::query()->create([
            'hierarchy_version_id' => $this->draft->id,
            'parent_organization_id' => $parent->id,
            'child_organization_id' => $child->id,
            'relationship_type' => 'reports_to',
        ]);
    }

    // One employee in a held position at the bureau, one at the woreda, one outside the structure.
    $n = 0;
    foreach ([$this->bureau, $this->woreda, $this->outsider] as $organization) {
        $n++;
        $unit = OrganizationUnit::query()->create([
            'organization_id' => $organization->id, 'code' => "SR-U{$n}", 'name_en' => "Unit {$n}", 'unit_type' => 'department', 'status' => 'active',
        ]);
        $position = Position::query()->create([
            'organization_id' => $organization->id, 'organization_unit_id' => $unit->id, 'job_position_code' => "SR-P{$n}", 'title_en' => "Position {$n}", 'is_active' => true,
        ]);
        $employee = Employee::query()->create([
            'employee_number' => "SR-EMP-{$n}", 'first_name' => 'A', 'last_name' => 'B', 'full_name' => "Employee {$n}", 'status' => EmployeeStatus::Active->value,
        ]);
        $assignment = EmployeeAssignment::query()->create([
            'employee_id' => $employee->id, 'organization_id' => $organization->id, 'organization_unit_id' => $unit->id,
            'position_id' => $position->id, 'is_current' => true, 'assignment_status' => AssignmentStatus::Active->value,
            'effective_from' => now()->toDateString(),
        ]);
        $employee->forceFill(['current_assignment_id' => $assignment->id])->save();
    }
});

function srViewer(): User
{
    $user = User::factory()->create();
    $user->assignRole('SR Viewer');
    $user->organizationScopes()->create(['organization_id' => null, 'scope_type' => 'citywide', 'is_active' => true]);

    return $user->fresh();
}

it('shows the first institution of a draft version as the total of everything under it, with an approval warning', function (): void {
    $this->actingAs(srViewer())
        ->get(route('organizations.show', $this->city))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Organizations/Show')
            ->where('isStructureRoot', true)
            ->where('structureVersion.published', false)
            ->where('structureVersion.version_name', 'SR draft')
            ->where('statistics.consolidated', true)
            ->where('statistics.child_organizations', 3)
            ->where('statistics.units.total', 2)
            ->where('statistics.positions.total', 2)
            ->where('statistics.positions.occupied', 2)
            ->where('statistics.employees.total', 2)
            ->has('statistics.employees_by_institution', 2)
            ->where('descendants.0.descendant_organization_id', $this->city->id)
            ->has('descendants', 4)
        );
});

it('rolls each branch up under the institution directly below the first one', function (): void {
    $this->actingAs(srViewer())
        ->get(route('organizations.show', $this->city))
        ->assertInertia(function (Assert $page): void {
            $rows = collect($page->toArray()['props']['statistics']['employees_by_institution'])->keyBy('id');

            expect($rows[$this->subcity->id]['institutions_count'])->toBe(2)
                ->and($rows[$this->subcity->id]['employees_count'])->toBe(1)
                ->and($rows[$this->bureau->id]['institutions_count'])->toBe(1)
                ->and($rows[$this->bureau->id]['employees_count'])->toBe(1);
        });
});

it('keeps an institution under the first one to its own figures and finds its parent in the draft', function (): void {
    $this->actingAs(srViewer())
        ->get(route('organizations.show', $this->subcity))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isStructureRoot', false)
            ->where('parentOrganizationId', $this->city->id)
            ->where('statistics.consolidated', false)
            ->where('statistics.employees.total', 0)
            ->has('descendants', 2)
        );
});

it('drops the warning once the version is approved', function (): void {
    $this->draft->update(['status' => 'published', 'approval_date' => now()]);

    $this->actingAs(srViewer())
        ->get(route('organizations.show', $this->city))
        ->assertInertia(fn (Assert $page) => $page
            ->where('structureVersion.published', true)
            ->where('statistics.employees.total', 2)
        );
});

it('counts the whole branch on the dashboard from a draft and flags the draft', function (): void {
    $user = srViewer();
    $user->givePermissionTo(Permission::findOrCreate('dashboard.view', 'web'));

    $scope = app(DashboardScopeService::class)->resolve($user, ['organization_id' => $this->city->id]);

    expect($scope['organization_ids'])->toEqualCanonicalizing([$this->city->id, $this->bureau->id, $this->subcity->id, $this->woreda->id])
        ->and($scope['unpublished_structure_version']['id'])->toBe($this->draft->id)
        ->and(collect($scope['organization_options'])->pluck('id'))->toContain($this->city->id);
});

it('lists every position and employee under the first institution when the lists are filtered by it', function (): void {
    $viewer = srViewer();
    $viewer->givePermissionTo([
        Permission::findOrCreate('positions.viewAny', 'web'), Permission::findOrCreate('positions.view', 'web'),
        Permission::findOrCreate('employees.view', 'web'), Permission::findOrCreate('employees.viewAny', 'web'),
    ]);
    $this->actingAs($viewer);

    $positions = collect($this->get(route('positions.index', ['organization_id' => $this->city->id]))->assertOk()->inertiaProps('positions'))
        ->pluck('job_position_code')->sort()->values()->all();
    $employees = collect($this->get(route('employees.index', ['organization_id' => $this->city->id]))->assertOk()->inertiaProps('employees'))
        ->pluck('employee_number')->sort()->values()->all();
    $woredaOnly = collect($this->get(route('positions.index', ['organization_id' => $this->subcity->id]))->assertOk()->inertiaProps('positions'))
        ->pluck('job_position_code')->all();

    // The outsider (SR-P3 / SR-EMP-3) is not in the structure; a sub-city keeps to its own records.
    expect($positions)->toBe(['SR-P1', 'SR-P2'])
        ->and($employees)->toBe(['SR-EMP-1', 'SR-EMP-2'])
        ->and($woredaOnly)->toBe([]);
});

it('never lets the draft tree widen a scoped viewer beyond their own institutions', function (): void {
    $user = User::factory()->create();
    $user->assignRole('SR Viewer');
    $user->organizationScopes()->create(['organization_id' => $this->subcity->id, 'scope_type' => 'self', 'is_active' => true]);

    $scope = app(DashboardScopeService::class)->resolve($user->fresh(), ['organization_id' => $this->subcity->id]);

    expect($scope['organization_ids'])->toBe([$this->subcity->id]);
});
