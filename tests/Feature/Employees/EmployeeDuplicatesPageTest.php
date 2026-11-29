<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeDuplicateFlag;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

/**
 * Employees/Duplicates — the detail behind the dashboard's "Duplicate Risk"
 * count: which record each flagged employee matched and on what.
 */
function duplicatesUser(?Organization $organization = null): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('employees.view', 'web'));

    if ($organization) {
        $user->organizationScopes()->create(['organization_id' => $organization->id, 'scope_type' => 'self', 'is_active' => true]);
    }

    return $user;
}

function duplicatesEmployee(Organization $organization, string $number, string $phone): Employee
{
    $employee = Employee::query()->create(['employee_number' => $number, 'first_name' => 'ሙከራ', 'last_name' => 'ሠራተኛ', 'full_name' => 'ሙከራ ሠራተኛ '.$number, 'name_en' => 'Duplicate '.$number, 'phone' => $phone, 'status' => 'active']);
    $assignment = EmployeeAssignment::query()->create(['employee_id' => $employee->id, 'organization_id' => $organization->id, 'assignment_status' => 'active', 'effective_from' => now()->toDateString(), 'is_current' => true]);
    $employee->update(['current_assignment_id' => $assignment->id]);

    return $employee;
}

beforeEach(function (): void {
    $type = OrganizationType::query()->create(['code' => 'DUP', 'name_en' => 'Duplicate type']);
    $this->own = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'DUP-A', 'name_en' => 'Duplicate A', 'status' => 'active']);
    $this->outside = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'DUP-B', 'name_en' => 'Duplicate B', 'status' => 'active']);

    $this->first = duplicatesEmployee($this->own, 'DUP-001', '+251911000001');
    $this->second = duplicatesEmployee($this->own, 'DUP-002', '+251911000002');
    $this->stranger = duplicatesEmployee($this->outside, 'DUP-900', '+251911000900');
    $this->strangerFlagged = duplicatesEmployee($this->outside, 'DUP-901', '+251911000901');

    EmployeeDuplicateFlag::query()->create(['employee_id' => $this->second->id, 'matched_employee_id' => $this->first->id, 'risk_score' => 90, 'matched_fields' => ['phone'], 'status' => 'flagged']);
    EmployeeDuplicateFlag::query()->create(['employee_id' => $this->first->id, 'matched_employee_id' => $this->stranger->id, 'risk_score' => 90, 'matched_fields' => ['employee_number'], 'status' => 'flagged']);
    EmployeeDuplicateFlag::query()->create(['employee_id' => $this->strangerFlagged->id, 'matched_employee_id' => $this->stranger->id, 'risk_score' => 90, 'matched_fields' => ['phone'], 'status' => 'flagged']);
});

test('a scoped user sees their flags, what matched and both values', function (): void {
    $this->actingAs(duplicatesUser($this->own))
        ->get(route('employees.duplicates'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Employees/Duplicates')
            ->where('duplicateSummary.total', 2)
            ->where('duplicateSummary.by_field.phone', 1)
            ->where('duplicateSummary.by_field.employee_number', 1)
            ->has('duplicateFlags', 2));

    $flags = collect($this->actingAs(duplicatesUser($this->own))
        ->get(route('employees.duplicates'))
        ->viewData('page')['props']['duplicateFlags'])->keyBy(fn (array $flag): string => $flag['employee']['employee_number']);

    expect($flags['DUP-002']['matched_fields'])->toBe(['phone'])
        ->and($flags['DUP-002']['employee']['phone'])->toBe('+251911000002')
        ->and($flags['DUP-002']['matched_employee']['phone'])->toBe('+251911000001')
        ->and($flags['DUP-002']['matched_employee']['in_scope'])->toBeTrue();

    // The matched record in another organization keeps its name and number, never its details or link.
    expect($flags['DUP-001']['matched_employee']['employee_number'])->toBe('DUP-900')
        ->and($flags['DUP-001']['matched_employee']['in_scope'])->toBeFalse()
        ->and($flags['DUP-001']['matched_employee']['id'])->toBeNull()
        ->and($flags['DUP-001']['matched_employee']['phone'])->toBeNull();
});

test('the list filters by what matched', function (): void {
    $this->actingAs(duplicatesUser($this->own))
        ->get(route('employees.duplicates', ['field' => 'phone']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('duplicateFilters.field', 'phone')
            ->has('duplicateFlags', 1)
            ->where('duplicateFlags.0.employee.employee_number', 'DUP-002'));
});

test('the page needs the employee view permission', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('employees.duplicates'))
        ->assertForbidden();
});
