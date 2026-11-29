<?php

declare(strict_types=1);

use App\Actions\Employees\RegisterEmployeeAction;
use App\Enums\AssignmentStatus;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Position;
use App\Models\User;
use App\Services\Employees\EmployeeDuplicateChecker;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

/*
 * One person, one record: registration refuses a phone, an e-mail address, or
 * the full name with the date of birth that an employee already has, whatever
 * the way in (form, Excel import, card request), so "Duplicate Risk" does not
 * arise in the first place.
 */

beforeEach(function (): void {
    $type = OrganizationType::query()->create(['code' => 'RD-T', 'name_en' => 'Registration type']);
    $this->organization = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'RD-ORG', 'name_en' => 'Registration bureau', 'status' => 'active']);
    $position = Position::query()->create(['organization_id' => $this->organization->id, 'job_position_code' => 'RD-P', 'title_en' => 'Officer', 'is_active' => true]);

    $this->existing = Employee::query()->create([
        'employee_number' => 'RD-1', 'first_name' => 'አበበ', 'middle_name' => 'ከበደ', 'last_name' => 'ተሰማ', 'full_name' => 'አበበ ከበደ ተሰማ',
        'date_of_birth' => '1990-05-04', 'phone' => '+251911000555', 'email' => 'abebe@example.test', 'status' => EmployeeStatus::Active->value,
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $this->existing->id, 'organization_id' => $this->organization->id, 'position_id' => $position->id,
        'is_current' => true, 'assignment_status' => AssignmentStatus::Active->value, 'effective_from' => '2025-03-01',
    ]);
    $this->existing->forceFill(['current_assignment_id' => $assignment->id])->save();

    $this->other = Employee::query()->create([
        'employee_number' => 'RD-2', 'first_name' => 'ሰላም', 'last_name' => 'ገብሬ', 'full_name' => 'ሰላም ገብሬ',
        'date_of_birth' => '1992-01-01', 'phone' => '0922000666', 'status' => EmployeeStatus::Active->value,
    ]);
    $this->other->forceFill(['current_assignment_id' => EmployeeAssignment::query()->create([
        'employee_id' => $this->other->id, 'organization_id' => $this->organization->id,
        'is_current' => true, 'assignment_status' => AssignmentStatus::Active->value, 'effective_from' => '2025-03-01',
    ])->id])->save();

    Permission::findOrCreate('employees.manage', 'web');
    Permission::findOrCreate('employees.view', 'web');
    $this->editor = User::factory()->create();
    $this->editor->givePermissionTo(['employees.view', 'employees.manage']);
});

function registerDuplicate(array $employee): void
{
    app(RegisterEmployeeAction::class)->execute(array_merge([
        'first_name' => 'ሌላ', 'last_name' => 'ሰው', 'full_name' => 'ሌላ ሰው', 'status' => EmployeeStatus::Active->value,
    ], $employee), ['organization_id' => test()->organization->id, 'effective_from' => '2026-01-01'], test()->editor);
}

it('refuses to register a phone another employee holds, however it is written', function (string $written): void {
    expect(fn () => registerDuplicate(['phone' => $written]))
        ->toThrow(ValidationException::class);

    expect(Employee::query()->count())->toBe(2);
})->with(['+251911000555', '0911000555', '911 000 555']);

it('refuses to register an e-mail address another employee holds', function (): void {
    try {
        registerDuplicate(['email' => 'ABEBE@example.test']);
        $this->fail('The duplicate e-mail was accepted.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('email')
            ->and($e->errors()['email'][0])->toContain('RD-1');
    }
});

it('refuses to register the same full name with the same date of birth', function (): void {
    try {
        registerDuplicate(['first_name' => 'አበበ', 'middle_name' => 'ከበደ', 'last_name' => 'ተሰማ', 'full_name' => 'አበበ  ከበደ ተሰማ', 'date_of_birth' => '1990-05-04']);
        $this->fail('The duplicate person was accepted.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('date_of_birth');
    }
});

it('lets the same name through with another date of birth', function (): void {
    $conflicts = app(EmployeeDuplicateChecker::class)->conflicts([
        'full_name' => 'አበበ ከበደ ተሰማ', 'date_of_birth' => '1991-05-04', 'phone' => '0933000777',
    ]);

    expect($conflicts)->toBe([]);
});

it('refuses on the edit form to give an employee another person’s name and date of birth', function (): void {
    $this->actingAs($this->editor)->patch(route('employees.update', $this->other), [
        'first_name' => 'አበበ', 'middle_name' => 'ከበደ', 'last_name' => 'ተሰማ', 'date_of_birth' => '1990-05-04',
        'phone' => '0922000666', 'status' => 'active',
    ])->assertSessionHasErrors('date_of_birth');

    expect($this->other->fresh()->full_name)->toBe('ሰላም ገብሬ');
});

it('keeps an employee editable with their own name and date of birth', function (): void {
    $this->actingAs($this->editor)->patch(route('employees.update', $this->existing), [
        'first_name' => 'አበበ', 'middle_name' => 'ከበደ', 'last_name' => 'ተሰማ', 'date_of_birth' => '1990-05-04',
        'phone' => '+251911000555', 'email' => 'abebe@example.test', 'status' => 'active', 'address' => 'Arada',
    ])->assertSessionDoesntHaveErrors('date_of_birth');
});
