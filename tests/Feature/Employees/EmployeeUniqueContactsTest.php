<?php

declare(strict_types=1);

use App\Enums\AssignmentStatus;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Position;
use App\Models\User;
use Spatie\Permission\Models\Permission;

/*
 * A phone number and an e-mail address belong to one employee. The check runs
 * for a new or changed value only, so a record that still carries a shared
 * placeholder stays editable.
 */

beforeEach(function (): void {
    $type = OrganizationType::query()->create(['code' => 'UQ-T', 'name_en' => 'Unique type']);
    $organization = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'UQ-ORG', 'name_en' => 'Unique bureau', 'status' => 'active']);
    $position = Position::query()->create(['organization_id' => $organization->id, 'job_position_code' => 'UQ-P', 'title_en' => 'Officer', 'is_active' => true]);

    $make = function (string $number, ?string $phone, ?string $email) use ($organization, $position): Employee {
        $employee = Employee::query()->create([
            'employee_number' => $number, 'first_name' => 'Abeba', 'last_name' => $number, 'full_name' => 'Abeba '.$number,
            'phone' => $phone, 'email' => $email, 'status' => EmployeeStatus::Active->value,
        ]);
        $assignment = EmployeeAssignment::query()->create([
            'employee_id' => $employee->id, 'organization_id' => $organization->id, 'position_id' => $position->id,
            'is_current' => true, 'assignment_status' => AssignmentStatus::Active->value, 'effective_from' => '2025-03-01',
        ]);
        $employee->forceFill(['current_assignment_id' => $assignment->id])->save();

        return $employee;
    };

    $this->first = $make('UQ-1', '+251911000111', 'first@example.test');
    $this->second = $make('UQ-2', '0922000222', 'second@example.test');
    // Imported records that share one placeholder number and address.
    $this->placeholderA = $make('UQ-3', '912345678', 'shared@example.test');
    $this->placeholderB = $make('UQ-4', '912345678', 'shared@example.test');

    Permission::findOrCreate('employees.manage', 'web');
    Permission::findOrCreate('employees.view', 'web');
    $this->editor = User::factory()->create();
    $this->editor->givePermissionTo(['employees.view', 'employees.manage']);
});

function contactPatch(Employee $employee, array $values)
{
    return test()->actingAs(test()->editor)->patch(route('employees.update', $employee), array_merge([
        'first_name' => 'Abeba', 'last_name' => 'Kebede', 'status' => 'active',
    ], $values));
}

it('refuses a phone number another employee holds, whatever way it is written', function (string $written): void {
    contactPatch($this->second, ['phone' => $written, 'email' => 'second@example.test'])->assertSessionHasErrors('phone');

    expect($this->second->fresh()->phone)->toBe('0922000222');
})->with(['+251911000111', '0911000111', '251 911 000 111', '911000111']);

it('refuses an email address another employee holds, without regard to case', function (): void {
    contactPatch($this->second, ['phone' => '0922000222', 'email' => 'FIRST@example.test'])->assertSessionHasErrors('email');
});

it('saves a phone number and an email address nobody else holds', function (): void {
    contactPatch($this->second, ['phone' => '0933000333', 'email' => 'new@example.test'])->assertSessionHasNoErrors();

    expect($this->second->fresh()->phone)->toBe('0933000333')->and($this->second->fresh()->email)->toBe('new@example.test');
});

it('keeps a record editable while it still carries a shared placeholder', function (): void {
    contactPatch($this->placeholderA, ['phone' => '912345678', 'email' => 'shared@example.test', 'address' => 'Arada'])->assertSessionHasNoErrors();

    expect($this->placeholderA->fresh()->address)->toBe('Arada');
});

it('lets an employee keep their own number written another way', function (): void {
    contactPatch($this->first, ['phone' => '0911000111', 'email' => 'first@example.test'])->assertSessionHasNoErrors();
});
