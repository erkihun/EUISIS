<?php

declare(strict_types=1);

use App\Enums\AssignmentStatus;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use Spatie\Permission\Models\Permission;

/*
| The cards above the employee list describe the place the list shows: they
| follow the chosen institution, and ignore the search, type and status
| filters that only narrow the rows.
*/

beforeEach(function (): void {
    $type = OrganizationType::query()->create(['code' => 'ES-TYPE', 'name_en' => 'Summary Type']);

    $n = 0;
    $place = function (string $code) use ($type, &$n): array {
        $n++;
        $organization = Organization::query()->create([
            'organization_type_id' => $type->id, 'code' => $code, 'name_en' => "Summary {$code}", 'status' => 'active',
        ]);
        $unit = OrganizationUnit::query()->create([
            'organization_id' => $organization->id, 'code' => "ES-U{$n}", 'name_en' => "Unit {$n}", 'unit_type' => 'department', 'status' => 'active',
        ]);

        return [$organization, $unit];
    };

    [$this->bureau, $bureauUnit] = $place('ES-BUR');
    [$this->office, $officeUnit] = $place('ES-OFF');

    $e = 0;
    $hire = function (Organization $organization, OrganizationUnit $unit, string $status, ?string $gender) use (&$e): void {
        $e++;
        $position = Position::query()->create([
            'organization_id' => $organization->id, 'organization_unit_id' => $unit->id, 'job_position_code' => "ES-P{$e}", 'title_en' => "Position {$e}", 'is_active' => true,
        ]);
        $employee = Employee::query()->create([
            'employee_number' => "ES-EMP-{$e}", 'first_name' => 'A', 'last_name' => 'B', 'full_name' => "Employee {$e}",
            'status' => $status, 'gender' => $gender,
        ]);
        $assignment = EmployeeAssignment::query()->create([
            'employee_id' => $employee->id, 'organization_id' => $organization->id, 'organization_unit_id' => $unit->id,
            'position_id' => $position->id, 'is_current' => true, 'assignment_status' => AssignmentStatus::Active->value,
            'effective_from' => now()->toDateString(),
        ]);
        $employee->forceFill(['current_assignment_id' => $assignment->id])->save();
    };

    $hire($this->bureau, $bureauUnit, EmployeeStatus::Active->value, 'female');
    $hire($this->bureau, $bureauUnit, EmployeeStatus::Active->value, 'male');
    $hire($this->bureau, $bureauUnit, EmployeeStatus::Retired->value, 'female');
    $hire($this->office, $officeUnit, EmployeeStatus::Active->value, null);

    $viewer = User::factory()->create();
    $viewer->givePermissionTo([
        Permission::findOrCreate('employees.view', 'web'), Permission::findOrCreate('employees.viewAny', 'web'),
    ]);
    $viewer->organizationScopes()->create(['organization_id' => null, 'scope_type' => 'citywide', 'is_active' => true]);
    $this->actingAs($viewer->fresh());
});

it('counts the people of the institution on the list, with no gender recorded counted in neither group', function (): void {
    $summary = $this->get(route('employees.index', ['organization_id' => $this->office->id]))->assertOk()->inertiaProps('employeeSummary');

    expect($summary)->toBe([
        'total' => 1, 'active' => 1, 'female' => 0, 'male' => 0,
        // Nobody holds a card here, so every active employee is without one.
        'without_card' => 1, 'with_disability' => 0,
    ]);
});

it('counts the people who declared a disability', function (): void {
    Employee::query()->where('employee_number', 'ES-EMP-1')->update(['has_disability' => true]);
    Employee::query()->where('employee_number', 'ES-EMP-2')->update(['has_disability' => false]);

    $summary = $this->get(route('employees.index', ['organization_id' => $this->bureau->id]))->assertOk()->inertiaProps('employeeSummary');

    expect($summary['with_disability'])->toBe(1);
});

it('follows the chosen institution', function (): void {
    $summary = $this->get(route('employees.index', ['organization_id' => $this->bureau->id]))->assertOk()->inertiaProps('employeeSummary');

    expect($summary)->toMatchArray(['total' => 3, 'active' => 2, 'female' => 2, 'male' => 1, 'without_card' => 2]);
});

it('keeps describing the place when the list is narrowed by status or search', function (): void {
    $response = $this->get(route('employees.index', [
        'organization_id' => $this->bureau->id, 'status' => EmployeeStatus::Retired->value, 'search' => 'Employee 3',
    ]))->assertOk();

    expect($response->inertiaProps('employees'))->toHaveCount(1)
        ->and($response->inertiaProps('employeeSummary'))->toMatchArray(['total' => 3, 'active' => 2]);
});
