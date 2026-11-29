<?php

declare(strict_types=1);

use App\Actions\Employees\RefreshDuplicateFlagsAction;
use App\Models\Employee;
use App\Models\EmployeeDuplicateFlag;

/**
 * "Duplicate Risk" must go down once the records are corrected: a flag is
 * rechecked whenever a matched detail changes, and resolved when nothing
 * matches any more.
 */
function refreshEmployee(string $number, ?string $phone, string $name = 'ሙከራ ሠራተኛ', ?string $birth = null): Employee
{
    return Employee::query()->create(['employee_number' => $number, 'first_name' => 'ሙከራ', 'last_name' => 'ሠራተኛ', 'full_name' => $name, 'phone' => $phone, 'date_of_birth' => $birth, 'status' => 'active']);
}

function refreshFlag(Employee $employee, Employee $match, array $fields): EmployeeDuplicateFlag
{
    return EmployeeDuplicateFlag::query()->create(['employee_id' => $employee->id, 'matched_employee_id' => $match->id, 'risk_score' => 90, 'matched_fields' => $fields, 'status' => 'flagged']);
}

test('correcting the shared phone resolves the warning on both sides', function (): void {
    $original = refreshEmployee('RF-001', '+251911111111');
    $copy = refreshEmployee('RF-002', '+251911111111');
    $flag = refreshFlag($copy, $original, ['phone']);

    $original->update(['phone' => '+251922222222']);

    expect($flag->fresh()->status)->toBe(RefreshDuplicateFlagsAction::RESOLVED);
});

test('a warning stays open while another detail still matches', function (): void {
    $original = refreshEmployee('RF-011', '+251911111112', 'አበበ ከበደ', '1990-01-01');
    $copy = refreshEmployee('RF-012', '+251911111112', 'አበበ ከበደ', '1990-01-01');
    $flag = refreshFlag($copy, $original, ['phone', 'full_name/date_of_birth']);

    $copy->update(['phone' => '+251933333333']);

    expect($flag->fresh()->status)->toBe(RefreshDuplicateFlagsAction::OPEN);

    $copy->update(['date_of_birth' => '1991-02-02']);

    expect($flag->fresh()->status)->toBe(RefreshDuplicateFlagsAction::RESOLVED);
});

test('an unrelated change does not touch the warning', function (): void {
    $original = refreshEmployee('RF-021', '+251911111113');
    $copy = refreshEmployee('RF-022', '+251911111113');
    $flag = refreshFlag($copy, $original, ['phone']);

    $copy->update(['first_name' => 'ሌላ']);

    expect($flag->fresh()->status)->toBe(RefreshDuplicateFlagsAction::OPEN);
});

test('the cleanup command resolves warnings that were already stale', function (): void {
    $original = refreshEmployee('RF-031', '+251911111114');
    $stale = refreshFlag(refreshEmployee('RF-032', '912345678'), $original, ['phone']);
    $real = refreshFlag(refreshEmployee('RF-033', '+251911111114'), $original, ['phone']);

    $this->artisan('employees:refresh-duplicate-flags')->assertSuccessful();

    expect($stale->fresh()->status)->toBe(RefreshDuplicateFlagsAction::RESOLVED)
        ->and($real->fresh()->status)->toBe(RefreshDuplicateFlagsAction::OPEN);
});
