<?php

declare(strict_types=1);

use App\Actions\Employees\DeleteMistakenEmployeeAction;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\PersonnelFiles\Application\Services\PersonnelFileAccess;
use Modules\PersonnelFiles\Application\Services\PersonnelFileService;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileRoles;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileStatus;
use Modules\PersonnelFiles\Contracts\EmployeePersonnelFiles;
use Modules\PersonnelFiles\Domain\Models\PersonnelFile;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileDocument;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileDocumentType;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileMovement;
use Modules\PersonnelFiles\Domain\Models\PersonnelFileSetting;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Personnel files (ADR 0059, Modules/PersonnelFiles/README.md)
|--------------------------------------------------------------------------
|
| Three institutions: the Civil Service Bureau runs the central records unit,
| the Health and Education bureaus keep their own employees' files. Employee
| A serves Health, B serves Health, C serves the Bureau itself.
*/

/** @param array<int, string> $permissions */
function pfUser(string $role, array $permissions, ?Organization $scope, ?string $employeeId = null): User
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

function pfEmployee(string $number, Organization $org, array $attributes = []): Employee
{
    $employee = Employee::query()->create([
        'employee_number' => $number, 'first_name' => $number, 'last_name' => 'Employee', 'full_name' => "{$number} ሠራተኛ", 'name_en' => "{$number} Employee",
        'email' => strtolower($number).'@pf.test', 'status' => 'active', 'gender' => 'female', 'service_start_date' => '2018-01-01', ...$attributes,
    ]);
    pfAssign($employee, $org);

    return $employee->fresh();
}

function pfAssign(Employee $employee, Organization $org): void
{
    EmployeeAssignment::query()->where('employee_id', $employee->id)->update(['is_current' => false]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $org->id, 'organization_unit_id' => test()->units[$org->id],
        'assignment_status' => 'active', 'effective_from' => now()->toDateString(), 'is_current' => true,
    ]);
    $employee->forceFill(['current_assignment_id' => $assignment->id])->save();
}

function pfOpen(User $user, Employee $employee): PersonnelFile
{
    test()->actingAs($user)->post(route('personnel-files.open', $employee))->assertRedirect()->assertSessionHasNoErrors();

    return PersonnelFile::query()->where('employee_id', $employee->id)->firstOrFail();
}

function pfType(string $code = 'appointment'): string
{
    return (string) PersonnelFileDocumentType::query()->where('code', $code)->value('id');
}

/** A PDF upload whose content differs from every other, so duplicate checks pass. */
function pfPdf(string $name, int $kilobytes = 10): UploadedFile
{
    $body = str_repeat(bin2hex(random_bytes(16)), max(1, intdiv($kilobytes * 1024, 32)));

    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n{$body}\n%%EOF");
}

function pfUpload(User $user, PersonnelFile $file, int $count = 1): void
{
    $files = [];
    for ($i = 1; $i <= $count; $i++) {
        $files[] = pfPdf("scan-{$i}.pdf", 120);
    }
    test()->actingAs($user)->post(route('personnel-files.documents.store', $file), [
        'files' => $files, 'document_type_id' => pfType(), 'document_date' => '2018-01-01', 'reference_number' => 'HR/12/2010',
    ])->assertRedirect(route('personnel-files.show', $file))->assertSessionHasNoErrors();
}

beforeEach(function (): void {
    Storage::fake('local');

    $type = OrganizationType::query()->create(['code' => 'PF-TYPE', 'name_en' => 'Bureau']);
    $this->bureau = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'PF-CSB', 'name_en' => 'Civil Service Bureau', 'name_am' => 'ሲቪል ሰርቪስ ቢሮ', 'status' => 'active']);
    $this->health = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'PF-HB', 'name_en' => 'Health Bureau', 'name_am' => 'ጤና ቢሮ', 'status' => 'active']);
    $this->education = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'PF-EB', 'name_en' => 'Education Bureau', 'name_am' => 'ትምህርት ቢሮ', 'status' => 'active']);
    $this->units = [];
    foreach ([$this->bureau, $this->health, $this->education] as $org) {
        $this->units[$org->id] = OrganizationUnit::query()->create(['organization_id' => $org->id, 'code' => $org->code.'-HR', 'name_en' => 'HR', 'unit_type' => 'directorate', 'status' => 'active'])->id;
    }

    $this->employeeA = pfEmployee('PF-A', $this->health);
    $this->employeeB = pfEmployee('PF-B', $this->health);
    $this->employeeC = pfEmployee('PF-C', $this->bureau);

    $this->healthRecords = pfUser(PersonnelFileRoles::RECORDS_ROLE, PersonnelFileRoles::RECORDS_PERMISSIONS, $this->health);
    $this->educationRecords = pfUser('PF Education Records', PersonnelFileRoles::RECORDS_PERMISSIONS, $this->education);
    // The central officer works in the Bureau's records unit, the central unit (owner 2026-12-07).
    $this->centralStaff = pfEmployee('PF-R', $this->bureau);
    $this->central = pfUser(PersonnelFileRoles::CENTRAL_ROLE, PersonnelFileRoles::CENTRAL_PERMISSIONS, $this->bureau, (string) $this->centralStaff->id);
    $this->healthHead = pfUser('PF Health Head', PersonnelFileRoles::ORGANIZATIONAL_ADMIN_PERMISSIONS, $this->health);

    pfSettings(['central_organization_id' => $this->bureau->id, 'central_unit_id' => $this->units[$this->bureau->id]]);
    app(OrganizationScopeService::class)->clearCache();
});

// ── Opening files ───────────────────────────────────────────────────────────

test('a records officer opens files for the employees of their own institution only', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);

    expect($file->file_number)->toBe('PF-000001')
        ->and($file->status)->toBe(PersonnelFileStatus::ACTIVE)
        ->and((string) $file->custodian_organization_id)->toBe((string) $this->health->id)
        ->and($file->holder_name)->toBe('PF-A ሠራተኛ');
    // Opening again gives the same file.
    $this->actingAs($this->healthRecords)->post(route('personnel-files.open', $this->employeeA))->assertRedirect(route('personnel-files.show', $file));
    expect(PersonnelFile::query()->count())->toBe(1);
    // Another institution's employee.
    $this->actingAs($this->healthRecords)->post(route('personnel-files.open', $this->employeeC))->assertForbidden();

    // The rest of the institution at once: B only (C is the Bureau's).
    $this->actingAs($this->healthRecords)->post(route('personnel-files.open-missing'))->assertSessionHasNoErrors();
    expect(PersonnelFile::query()->pluck('employee_id')->map(fn ($id) => (string) $id)->sort()->values()->all())
        ->toBe(collect([$this->employeeA->id, $this->employeeB->id])->map(fn ($id) => (string) $id)->sort()->values()->all())
        ->and(AuditLog::query()->where('event_type', 'personnel_files.opened')->count())->toBe(2);
});

test('opening the missing files stops at the limit, and the command opens the rest as the named officer', function (): void {
    $files = app(PersonnelFileService::class);

    expect($files->openMissing($this->healthRecords, 1))->toBe(1)
        ->and(PersonnelFile::query()->count())->toBe(1);

    $this->artisan('personnel-files:open-missing')->assertFailed();
    $this->artisan('personnel-files:open-missing', ['--as' => $this->healthRecords->email])->assertSuccessful();
    expect(PersonnelFile::query()->count())->toBe(2);
    // The Bureau's employee was outside the Health officer's scope.
    expect(PersonnelFile::query()->where('employee_id', $this->employeeC->id)->exists())->toBeFalse();
});

test('the list shows each institution its own files, and the central unit every file', function (): void {
    pfOpen($this->healthRecords, $this->employeeA);
    pfOpen($this->central, $this->employeeC);

    $this->actingAs($this->healthRecords)->get(route('personnel-files.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('modules/personnel-files/Index', false)
            ->has('personnelFiles.data', 1)->where('personnelFiles.data.0.employee_number', 'PF-A')
            ->where('personnelMissingCount', 1));
    $this->actingAs($this->healthHead)->get(route('personnel-files.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('personnelFiles.data', 1)->where('personnelCan.open_missing', false));
    $this->actingAs($this->central)->get(route('personnel-files.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('personnelFiles.data', 2));
    $this->actingAs($this->educationRecords)->get(route('personnel-files.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('personnelFiles.data', 0));
});

// ── Documents ───────────────────────────────────────────────────────────────

test('scans are stored privately, every opening is audited, and other institutions cannot read them', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);
    pfUpload($this->healthRecords, $file, 3);

    $documents = PersonnelFileDocument::query()->where('personnel_file_id', $file->id)->get();
    expect($documents)->toHaveCount(3)
        ->and($documents->first()->title)->toBe('scan-1')
        ->and($documents->first()->sha256)->toHaveLength(64)
        ->and((string) $documents->first()->organization_id)->toBe((string) $this->health->id);
    Storage::disk('local')->assertExists($documents->first()->path);

    $this->actingAs($this->healthRecords)->get(route('personnel-files.documents.view', $documents->first()))->assertOk();
    $this->actingAs($this->central)->get(route('personnel-files.documents.view', [$documents->first(), 'download' => 1]))->assertOk()->assertDownload();
    $this->actingAs($this->healthHead)->get(route('personnel-files.documents.view', $documents->first()))->assertOk();
    $this->actingAs($this->educationRecords)->get(route('personnel-files.documents.view', $documents->first()))->assertForbidden();
    $this->actingAs($this->educationRecords)->get(route('personnel-files.show', $file))->assertForbidden();
    expect(AuditLog::query()->where('event_type', 'personnel_files.document_viewed')->count())->toBe(3);

    // Read-only for the head and for the central unit: neither scans into another institution's file.
    $this->actingAs($this->healthHead)->get(route('personnel-files.documents.create', $file))->assertForbidden();
    $this->actingAs($this->central)->post(route('personnel-files.documents.store', $file), [
        'files' => [pfPdf('x.pdf', 10)], 'document_type_id' => pfType(),
    ])->assertForbidden();
});

test('only PDF, JPG and PNG scans are accepted, checked by content', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);

    $this->actingAs($this->healthRecords)->post(route('personnel-files.documents.store', $file), [
        'files' => [UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')], 'document_type_id' => pfType(),
    ])->assertSessionHasErrors('files.0');
    $this->actingAs($this->healthRecords)->post(route('personnel-files.documents.store', $file), [
        'files' => [pfPdf('scan.pdf', 10)],
    ])->assertSessionHasErrors('document_type_id');
    // An inactive type is refused.
    PersonnelFileDocumentType::query()->where('code', 'other')->update(['is_active' => false]);
    $this->actingAs($this->healthRecords)->post(route('personnel-files.documents.store', $file), [
        'files' => [pfPdf('scan.pdf', 10)], 'document_type_id' => pfType('other'),
    ])->assertSessionHasErrors('document_type_id');
    expect(PersonnelFileDocument::query()->count())->toBe(0);
});

test('a replaced or removed document stays in the history and only records staff can open it', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);
    pfUpload($this->healthRecords, $file, 2);
    $first = PersonnelFileDocument::query()->where('personnel_file_id', $file->id)->oldest('created_at')->first();
    $second = PersonnelFileDocument::query()->where('personnel_file_id', $file->id)->whereKeyNot($first->id)->first();

    $this->actingAs($this->healthRecords)->post(route('personnel-files.documents.replace', $first), [
        'file' => pfPdf('better.pdf', 50),
    ])->assertSessionHasErrors('reason');
    $this->actingAs($this->healthRecords)->post(route('personnel-files.documents.replace', $first), [
        'file' => pfPdf('better.pdf', 50), 'reason' => 'Clearer scan',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->healthRecords)->post(route('personnel-files.documents.remove', $second), ['reason' => 'Belongs to another person'])->assertSessionHasNoErrors();

    $first->refresh();
    $second->refresh();
    expect($first->superseded_by_id)->not->toBeNull()
        ->and($second->removed_at)->not->toBeNull()->and($second->removal_reason)->toBe('Belongs to another person')
        ->and(PersonnelFileDocument::query()->current()->where('personnel_file_id', $file->id)->count())->toBe(1)
        ->and(PersonnelFileDocument::query()->count())->toBe(3);
    // A replaced document cannot be replaced or removed again.
    $this->actingAs($this->healthRecords)->post(route('personnel-files.documents.remove', $first), ['reason' => 'x'])->assertSessionHasErrors('reason');

    $this->actingAs($this->healthRecords)->get(route('personnel-files.documents.view', $second))->assertOk();
    $this->actingAs($this->healthHead)->get(route('personnel-files.documents.view', $second))->assertForbidden();
    $this->actingAs($this->healthHead)->get(route('personnel-files.show', [$file, 'history' => 1]))->assertOk()
        ->assertInertia(fn ($page) => $page->has('personnelFile.documents', 1)->where('personnelShowHistory', false));
    $this->actingAs($this->healthRecords)->get(route('personnel-files.show', [$file, 'history' => 1]))->assertOk()
        ->assertInertia(fn ($page) => $page->has('personnelFile.documents', 3)->where('personnelShowHistory', true));
});

test('nobody keeps their own file', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);
    $selfOfficer = pfUser('PF Self Records', PersonnelFileRoles::RECORDS_PERMISSIONS, $this->health, (string) $this->employeeA->id);

    $this->actingAs($selfOfficer)->get(route('personnel-files.documents.create', $file))->assertForbidden();
    $this->actingAs($selfOfficer)->get(route('personnel-files.close.edit', $file))->assertForbidden();
});

// ── Movements ───────────────────────────────────────────────────────────────

test('when an employee moves to another institution the same file follows them and stays active', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);
    pfUpload($this->healthRecords, $file);
    pfAssign($this->employeeA, $this->education);

    $this->actingAs($this->healthRecords)->get(route('personnel-files.index', ['duty' => 'to_send']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('personnelFiles.data', 1)->where('personnelFiles.data.0.to_send', true)->where('personnelDutyCounts.to_send', 1));
    // The new institution already sees the file of its employee, read only.
    $this->actingAs($this->educationRecords)->get(route('personnel-files.show', $file))->assertOk()
        ->assertInertia(fn ($page) => $page->where('personnelFile.can.edit', false));

    $this->actingAs($this->healthRecords)->post(route('personnel-files.send', $file), ['dispatch_reference' => 'HB/567/19'])->assertSessionHasNoErrors();
    $movement = PersonnelFileMovement::query()->sole();
    expect($movement->kind)->toBe(PersonnelFileStatus::MOVEMENT_TRANSFER)->and($movement->status)->toBe(PersonnelFileStatus::IN_TRANSIT)
        ->and((string) $movement->to_organization_id)->toBe((string) $this->education->id);

    // On its way: read only for everyone, and it cannot be sent twice.
    $this->actingAs($this->healthRecords)->get(route('personnel-files.documents.create', $file))->assertForbidden();
    $this->actingAs($this->healthRecords)->post(route('personnel-files.send', $file))->assertForbidden();
    // Only the destination receives.
    $this->actingAs($this->healthRecords)->post(route('personnel-files.movements.receive', $movement))->assertForbidden();
    $this->actingAs($this->educationRecords)->get(route('personnel-files.movements.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('personnelMovements.data', 1)->where('personnelMovements.data.0.can_receive', true));
    $this->actingAs($this->educationRecords)->post(route('personnel-files.movements.receive', $movement), ['location_room' => 'R-2'])->assertSessionHasNoErrors();

    $file->refresh();
    expect((string) $file->custodian_organization_id)->toBe((string) $this->education->id)
        ->and($file->status)->toBe(PersonnelFileStatus::ACTIVE)
        ->and($movement->refresh()->status)->toBe(PersonnelFileStatus::RECEIVED);
    $this->actingAs($this->educationRecords)->get(route('personnel-files.documents.create', $file))->assertOk();
    $this->actingAs($this->healthRecords)->get(route('personnel-files.show', $file))->assertForbidden();
});

test('the sender may cancel a sending, with a reason', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);
    pfAssign($this->employeeA, $this->education);
    $this->actingAs($this->healthRecords)->post(route('personnel-files.send', $file))->assertSessionHasNoErrors();
    $movement = PersonnelFileMovement::query()->sole();

    $this->actingAs($this->educationRecords)->post(route('personnel-files.movements.cancel', $movement), ['reason' => 'x'])->assertForbidden();
    $this->actingAs($this->healthRecords)->post(route('personnel-files.movements.cancel', $movement))->assertSessionHasErrors('reason');
    $this->actingAs($this->healthRecords)->post(route('personnel-files.movements.cancel', $movement), ['reason' => 'Wrong institution'])->assertSessionHasNoErrors();

    expect($movement->refresh()->status)->toBe(PersonnelFileStatus::CANCELLED)
        ->and((string) $file->refresh()->custodian_organization_id)->toBe((string) $this->health->id);
    $this->actingAs($this->educationRecords)->post(route('personnel-files.movements.receive', $movement))->assertForbidden();
});

test('a closed file of another institution goes to the central unit, which shelves it', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);
    pfUpload($this->healthRecords, $file);
    $this->employeeA->forceFill(['status' => 'retired'])->save();

    $this->actingAs($this->healthRecords)->get(route('personnel-files.index', ['duty' => 'to_close']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('personnelFiles.data', 1)->where('personnelFiles.data.0.to_close', true));
    $this->actingAs($this->healthRecords)->get(route('personnel-files.close.edit', $file))->assertOk()
        ->assertInertia(fn ($page) => $page->where('personnelSuggestedReason', 'retired')->where('personnelGoesToCentral', true));

    $this->actingAs($this->healthRecords)->post(route('personnel-files.close', $file), ['closure_reason' => 'retired', 'closed_on' => '2099-01-01'])
        ->assertSessionHasErrors('closed_on');
    $this->actingAs($this->healthRecords)->post(route('personnel-files.close', $file), [
        'closure_reason' => 'retired', 'closed_on' => now()->toDateString(), 'closure_note' => 'Retired at 60',
    ])->assertSessionHasNoErrors();

    $file->refresh();
    $movement = PersonnelFileMovement::query()->sole();
    expect($file->status)->toBe(PersonnelFileStatus::CLOSED)->and($file->closure_reason)->toBe('retired')
        ->and((string) $file->last_organization_id)->toBe((string) $this->health->id)
        ->and($movement->kind)->toBe(PersonnelFileStatus::MOVEMENT_ARCHIVE)
        ->and((string) $movement->to_organization_id)->toBe((string) $this->bureau->id);

    // An archive movement is received by the central unit only.
    $bureauRecords = pfUser('PF Bureau Records', PersonnelFileRoles::RECORDS_PERMISSIONS, $this->bureau);
    $this->actingAs($bureauRecords)->post(route('personnel-files.movements.receive', $movement))->assertForbidden();
    $this->actingAs($this->central)->post(route('personnel-files.movements.receive', $movement), [
        'location_room' => 'Archive 1', 'location_shelf' => 'S-14', 'location_box' => 'B-203',
    ])->assertSessionHasNoErrors();

    $file->refresh();
    expect((string) $file->custodian_organization_id)->toBe((string) $this->bureau->id)
        ->and($file->location_shelf)->toBe('S-14')
        ->and(AuditLog::query()->where('event_type', 'personnel_files.received')->count())->toBe(1);
    // The central unit keeps scanning the old papers into it. Health, the last institution, still reads
    // it (it writes the work-experience certificate of those who left) but changes nothing.
    $this->actingAs($this->central)->get(route('personnel-files.documents.create', $file))->assertOk();
    $this->actingAs($this->healthRecords)->get(route('personnel-files.show', $file))->assertOk()
        ->assertInertia(fn ($page) => $page->where('personnelFile.can.edit', false)->where('personnelFile.can.close', false));
    $this->actingAs($this->healthRecords)->get(route('personnel-files.documents.create', $file))->assertForbidden();
});

test('a file closed at the central institution stays there without a movement', function (): void {
    $file = pfOpen($this->central, $this->employeeC);
    $this->actingAs($this->central)->post(route('personnel-files.close', $file), ['closure_reason' => 'resigned', 'closed_on' => now()->toDateString()])
        ->assertSessionHasNoErrors();

    expect($file->refresh()->status)->toBe(PersonnelFileStatus::CLOSED)->and(PersonnelFileMovement::query()->count())->toBe(0);
    $this->actingAs($this->central)->post(route('personnel-files.close', $file), ['closure_reason' => 'resigned', 'closed_on' => now()->toDateString()])->assertForbidden();
});

test('closing needs the central institution to be chosen first', function (): void {
    pfSettings(['central_organization_id' => null]);
    $file = pfOpen($this->healthRecords, $this->employeeA);

    $this->actingAs($this->healthRecords)->post(route('personnel-files.close', $file), ['closure_reason' => 'retired', 'closed_on' => now()->toDateString()])
        ->assertSessionHasErrors('closure_reason');
    expect($file->refresh()->status)->toBe(PersonnelFileStatus::ACTIVE);
});

// ── The central archive ─────────────────────────────────────────────────────

test('the central unit registers the files of people who left before the system', function (): void {
    $this->actingAs($this->healthRecords)->get(route('personnel-files.archive.create'))->assertForbidden();
    $this->actingAs($this->central)->get(route('personnel-files.archive.create'))->assertOk();

    $this->actingAs($this->central)->post(route('personnel-files.archive.store'), [
        'holder_name' => 'አበበ በቀለ', 'holder_name_en' => 'Abebe Bekele', 'holder_employee_number' => 'OLD-1975',
        'last_organization_id' => $this->health->id, 'closure_reason' => 'retired', 'closed_on' => '2005-07-07',
        'location_room' => 'Archive 2', 'location_shelf' => 'S-1', 'location_box' => 'B-9',
    ])->assertSessionHasNoErrors();
    $file = PersonnelFile::query()->where('holder_employee_number', 'OLD-1975')->sole();
    expect($file->employee_id)->toBeNull()->and($file->status)->toBe(PersonnelFileStatus::CLOSED)
        ->and((string) $file->custodian_organization_id)->toBe((string) $this->bureau->id)
        ->and(Employee::query()->where('employee_number', 'OLD-1975')->exists())->toBeFalse();

    // A serving employee's number is refused; a separated one's links the file.
    $this->actingAs($this->central)->post(route('personnel-files.archive.store'), [
        'holder_name' => 'x', 'holder_employee_number' => 'PF-B', 'last_organization_id' => $this->health->id, 'closure_reason' => 'retired',
    ])->assertSessionHasErrors('holder_employee_number');
    $this->employeeB->forceFill(['status' => 'deceased'])->save();
    $this->actingAs($this->central)->post(route('personnel-files.archive.store'), [
        'holder_name' => 'PF-B', 'holder_employee_number' => 'PF-B', 'last_organization_id' => $this->health->id, 'closure_reason' => 'deceased',
    ])->assertSessionHasNoErrors();
    expect((string) PersonnelFile::query()->where('holder_employee_number', 'PF-B')->value('employee_id'))->toBe((string) $this->employeeB->id);
    $this->actingAs($this->central)->post(route('personnel-files.archive.store'), [
        'holder_name' => 'PF-B', 'holder_employee_number' => 'PF-B', 'last_organization_id' => $this->health->id, 'closure_reason' => 'deceased',
    ])->assertSessionHasErrors('holder_employee_number');
});

/**
 * Changes the settings row directly. The access service keeps the row for the
 * request (scoped binding); a test runs many requests in one application, so
 * the kept copy is dropped here.
 *
 * @param  array<string, mixed>  $values
 */
function pfSettings(array $values): void
{
    PersonnelFileSetting::current()->forceFill($values)->save();
    app(PersonnelFileAccess::class)->forgetSettings();
}

/** @param array<string, mixed> $overrides */
function pfRules(array $overrides = []): array
{
    return [
        'max_upload_mb' => 1, 'max_files_per_upload' => 20, 'allowed_formats' => ['pdf', 'jpeg', 'png'],
        'reject_duplicate_scans' => true, 'require_page_count' => false, 'require_dispatch_reference' => false,
        'transit_overdue_days' => 14, 'require_documents_to_close' => false, 'require_required_types_to_close' => false,
        ...$overrides,
    ];
}

/** @param array<string, mixed> $overrides */
function pfTypeData(array $overrides = []): array
{
    return [
        'name_en' => 'Medical certificate', 'name_am' => 'የሕክምና ማስረጃ', 'sort_order' => 50, 'is_active' => true,
        'is_required' => false, 'is_confidential' => false, 'requires_reference' => false, 'requires_date' => false,
        ...$overrides,
    ];
}

test('only the staff of the central unit, or of a unit under it, hold the central powers', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);
    pfUpload($this->healthRecords, $file);
    $this->employeeA->forceFill(['status' => 'retired'])->save();
    $this->actingAs($this->healthRecords)->post(route('personnel-files.close', $file), ['closure_reason' => 'retired', 'closed_on' => now()->toDateString()])->assertSessionHasNoErrors();
    $movement = PersonnelFileMovement::query()->sole();
    // An active file of Health: outside the Bureau's scope, seen only by the central unit.
    $healthFile = pfOpen($this->healthRecords, $this->employeeB);
    $archiveData = ['holder_name' => 'የቀድሞ ሠራተኛ', 'holder_name_en' => 'Former Worker', 'holder_employee_number' => 'OLD-1', 'last_organization_id' => $this->health->id, 'closure_reason' => 'retired', 'closed_on' => '2010-01-01'];

    // Same role, same institution, but another unit: nothing beyond an ordinary officer.
    $otherUnit = OrganizationUnit::query()->create(['organization_id' => $this->bureau->id, 'code' => 'PF-CSB-FIN', 'name_en' => 'Finance', 'unit_type' => 'directorate', 'status' => 'active']);
    $outsider = pfEmployee('PF-X', $this->bureau);
    EmployeeAssignment::query()->whereKey($outsider->current_assignment_id)->update(['organization_unit_id' => $otherUnit->id]);
    $idle = pfUser(PersonnelFileRoles::CENTRAL_ROLE, PersonnelFileRoles::CENTRAL_PERMISSIONS, $this->bureau, (string) $outsider->id);
    $access = app(PersonnelFileAccess::class);
    expect($access->isCentralStaff($idle))->toBeFalse()->and($access->isCentralStaff($this->central))->toBeTrue();
    $this->actingAs($idle)->get(route('personnel-files.show', $healthFile))->assertForbidden();
    $this->actingAs($idle)->post(route('personnel-files.movements.receive', $movement))->assertForbidden();
    $this->actingAs($idle)->post(route('personnel-files.archive.store'), $archiveData)->assertForbidden();
    $this->actingAs($idle)->get(route('personnel-files.index'))->assertInertia(fn ($page) => $page->where('personnelCentralRoleIdle', true));
    // A central-role user with no employee record at all is refused the same way.
    $noEmployee = pfUser(PersonnelFileRoles::CENTRAL_ROLE, PersonnelFileRoles::CENTRAL_PERMISSIONS, $this->bureau);
    $this->actingAs($noEmployee)->get(route('personnel-files.show', $healthFile))->assertForbidden();

    // A team under the central unit counts.
    $team = OrganizationUnit::query()->create(['organization_id' => $this->bureau->id, 'parent_unit_id' => $this->units[$this->bureau->id], 'code' => 'PF-CSB-ARC', 'name_en' => 'Archive team', 'unit_type' => 'team', 'status' => 'active']);
    EmployeeAssignment::query()->whereKey($outsider->current_assignment_id)->update(['organization_unit_id' => $team->id]);
    $access->forgetSettings();
    expect($access->isCentralStaff($idle))->toBeTrue();
    $this->actingAs($idle)->get(route('personnel-files.index'))->assertInertia(fn ($page) => $page->where('personnelCentralRoleIdle', false));
    $this->actingAs($idle)->get(route('personnel-files.show', $healthFile))->assertOk();
    $this->actingAs($idle)->post(route('personnel-files.movements.receive', $movement))->assertSessionHasNoErrors();

    // With no central unit chosen, no one holds the central powers (fails closed).
    pfSettings(['central_unit_id' => null]);
    expect($access->isCentralStaff($this->central))->toBeFalse();
    $this->actingAs($this->central)->post(route('personnel-files.archive.store'), $archiveData)->assertForbidden();
});

test('the central unit is an active work unit of an active institution, and the institution holds while closed files are on their way', function (): void {
    pfSettings(['central_unit_id' => null]);
    $this->actingAs($this->healthRecords)->get(route('personnel-files.settings'))->assertForbidden();
    $this->actingAs($this->healthRecords)->getJson(route('personnel-files.settings.units', ['organization' => $this->education->id]))->assertForbidden();
    $this->actingAs($this->central)->get(route('personnel-files.settings'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('modules/personnel-files/Settings', false)
            ->where('personnelSettings.central_organization_id', (string) $this->bureau->id)
            ->where('personnelSettings.central_unit_id', null)
            ->where('personnelSettings.allowed_formats', ['pdf', 'jpeg', 'png'])
            ->where('personnelCentralBusy', 0)
            ->has('personnelLimits.server_max_mb')
            ->has('personnelDocumentTypes.0.documents_count'));

    // The picker lists the active units of the chosen institution only, each with the unit above it.
    $educationHr = (string) $this->units[$this->education->id];
    $archive = OrganizationUnit::query()->create(['organization_id' => $this->education->id, 'parent_unit_id' => $educationHr, 'code' => 'PF-EB-ARC', 'name_en' => 'Records and archive', 'name_am' => 'ሪከርድና ማህደር', 'unit_type' => 'team', 'status' => 'active']);
    $retiredUnit = OrganizationUnit::query()->create(['organization_id' => $this->education->id, 'code' => 'PF-EB-OLD', 'name_en' => 'Old registry', 'unit_type' => 'team', 'status' => 'inactive']);
    $units = $this->actingAs($this->central)->getJson(route('personnel-files.settings.units', ['organization' => $this->education->id]))->assertOk()->json('units');
    expect(collect($units)->pluck('id')->all())->toContain((string) $archive->id, $educationHr)->not->toContain((string) $retiredUnit->id)
        ->and(collect($units)->firstWhere('id', (string) $archive->id)['parent']['id'])->toBe($educationHr);

    $put = fn (array $data) => $this->actingAs($this->central)->put(route('personnel-files.settings.update'), $data);
    $closed = Organization::query()->create(['organization_type_id' => $this->bureau->organization_type_id, 'code' => 'PF-OLD', 'name_en' => 'Old Office', 'name_am' => 'የቀድሞ ጽ/ቤት', 'status' => 'inactive']);
    $put(['central_organization_id' => $closed->id, 'central_unit_id' => $educationHr])->assertSessionHasErrors(['central_organization_id', 'central_unit_id']);
    $put(['central_organization_id' => $this->education->id])->assertSessionHasErrors('central_unit_id');
    // A unit of another institution, or one out of use, is refused.
    $put(['central_organization_id' => $this->education->id, 'central_unit_id' => $this->units[$this->health->id]])->assertSessionHasErrors('central_unit_id');
    $put(['central_organization_id' => $this->education->id, 'central_unit_id' => $retiredUnit->id])->assertSessionHasErrors('central_unit_id');

    // A closed file on its way to the present central institution holds the institution, not the unit inside it.
    $file = pfOpen($this->healthRecords, $this->employeeA);
    $this->employeeA->forceFill(['status' => 'retired'])->save();
    $this->actingAs($this->healthRecords)->post(route('personnel-files.close', $file), ['closure_reason' => 'retired', 'closed_on' => now()->toDateString()])->assertSessionHasNoErrors();
    $this->actingAs($this->central)->get(route('personnel-files.settings'))->assertInertia(fn ($page) => $page->where('personnelCentralBusy', 1));
    $put(['central_organization_id' => $this->education->id, 'central_unit_id' => $archive->id])->assertSessionHasErrors('central_organization_id');
    $put(['central_organization_id' => $this->bureau->id, 'central_unit_id' => $this->units[$this->bureau->id]])->assertSessionHasNoErrors();
    expect((string) PersonnelFileSetting::current()->central_unit_id)->toBe((string) $this->units[$this->bureau->id]);

    $this->actingAs($this->central)->post(route('personnel-files.movements.receive', PersonnelFileMovement::query()->sole()))->assertSessionHasNoErrors();
    $put(['central_organization_id' => $this->education->id, 'central_unit_id' => $archive->id])->assertSessionHasNoErrors();
    $settings = PersonnelFileSetting::current();
    expect((string) $settings->central_organization_id)->toBe((string) $this->education->id)
        ->and((string) $settings->central_unit_id)->toBe((string) $archive->id)
        ->and(AuditLog::query()->where('event_type', 'personnel_files.settings_changed')->count())->toBe(2);
    // The officer works in the Bureau, so the central powers left with the unit; settings stay theirs.
    $this->actingAs($this->central)->get(route('personnel-files.index'))
        ->assertInertia(fn ($page) => $page->where('personnelCentralRoleIdle', true));
    $this->actingAs($this->central)->get(route('personnel-files.settings'))->assertOk();

    // The close form names the unit.
    $other = pfOpen($this->healthRecords, $this->employeeB);
    $this->actingAs($this->healthRecords)->get(route('personnel-files.close.edit', $other))->assertOk()
        ->assertInertia(fn ($page) => $page->where('personnelCentralUnit.id', (string) $archive->id));
});

test('the rules are checked before they are saved, and every change is audited', function (): void {
    $put = fn (array $overrides) => $this->actingAs($this->central)->put(route('personnel-files.settings.rules.update'), pfRules($overrides));

    $put(['max_upload_mb' => 0])->assertSessionHasErrors('max_upload_mb');
    $put(['max_upload_mb' => 51])->assertSessionHasErrors('max_upload_mb');
    $put(['max_files_per_upload' => 51])->assertSessionHasErrors('max_files_per_upload');
    $put(['transit_overdue_days' => 0])->assertSessionHasErrors('transit_overdue_days');
    $put(['transit_overdue_days' => 91])->assertSessionHasErrors('transit_overdue_days');
    $put(['allowed_formats' => []])->assertSessionHasErrors('allowed_formats');
    $put(['allowed_formats' => ['pdf', 'exe']])->assertSessionHasErrors('allowed_formats.1');
    $put(['allowed_formats' => ['pdf', 'pdf']])->assertSessionHasErrors('allowed_formats.0');
    // Closing cannot ask for the required documents while no type is required.
    $put(['require_required_types_to_close' => true])->assertSessionHasErrors('require_required_types_to_close');
    expect(AuditLog::query()->where('event_type', 'personnel_files.settings_changed')->count())->toBe(0);

    $put(['allowed_formats' => ['png', 'pdf'], 'max_files_per_upload' => 5, 'require_dispatch_reference' => true, 'transit_overdue_days' => 7])
        ->assertSessionHasNoErrors()->assertSessionHas('success');
    $settings = PersonnelFileSetting::current();
    expect($settings->formats())->toBe(['pdf', 'png'])
        ->and($settings->max_files_per_upload)->toBe(5)
        ->and($settings->require_dispatch_reference)->toBeTrue()
        ->and($settings->transit_overdue_days)->toBe(7);
    $audit = AuditLog::query()->where('event_type', 'personnel_files.settings_changed')->sole();
    expect($audit->old_values['max_files_per_upload'] ?? null)->toBe(20)->and($audit->new_values['max_files_per_upload'] ?? null)->toBe(5);
});

test('document types are kept on their own page, with names checked and used types protected', function (): void {
    $this->actingAs($this->central)->get(route('personnel-files.settings.types.create'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('modules/personnel-files/TypeForm', false)->where('personnelDocumentType', null));

    $store = fn (array $overrides) => $this->actingAs($this->central)->post(route('personnel-files.settings.types.store'), pfTypeData($overrides));
    $store(['name_am' => 'Medical'])->assertSessionHasErrors('name_am');
    $store(['name_en' => 'የሕክምና'])->assertSessionHasErrors('name_en');
    $store(['name_en' => 'x'])->assertSessionHasErrors('name_en');
    $store(['sort_order' => -1])->assertSessionHasErrors('sort_order');
    $store(['is_required' => true, 'is_active' => false])->assertSessionHasErrors('is_active');
    $store(['name_en' => '  Medical   certificate ', 'is_confidential' => true])->assertRedirect(route('personnel-files.settings'))->assertSessionHasNoErrors();
    $type = PersonnelFileDocumentType::query()->where('code', 'medical_certificate')->sole();
    expect($type->name_en)->toBe('Medical certificate')->and($type->is_confidential)->toBeTrue();
    // The same name in other letter case is the same name.
    $store(['name_en' => 'MEDICAL CERTIFICATE', 'name_am' => 'ሌላ ስም'])->assertSessionHasErrors('name_en');
    $store(['name_en' => 'Another one'])->assertSessionHasErrors('name_am');

    // The last required type cannot stop being required while closing asks for the required documents.
    $this->actingAs($this->central)->put(route('personnel-files.settings.types.update', $type), pfTypeData(['is_required' => true]))->assertSessionHasNoErrors();
    $this->actingAs($this->central)->put(route('personnel-files.settings.rules.update'), pfRules(['require_required_types_to_close' => true]))->assertSessionHasNoErrors();
    $this->actingAs($this->central)->put(route('personnel-files.settings.types.update', $type), pfTypeData(['is_required' => false]))->assertSessionHasErrors('is_required');
    $this->actingAs($this->central)->delete(route('personnel-files.settings.types.destroy', $type))->assertSessionHasErrors('type');
    $this->actingAs($this->central)->put(route('personnel-files.settings.rules.update'), pfRules())->assertSessionHasNoErrors();

    // A type with documents is taken out of use, never deleted; an unused one is deleted.
    $used = PersonnelFileDocumentType::query()->where('code', 'appointment')->sole();
    pfUpload($this->healthRecords, pfOpen($this->healthRecords, $this->employeeA));
    $this->actingAs($this->central)->get(route('personnel-files.settings.types.edit', $used))->assertOk()
        ->assertInertia(fn ($page) => $page->where('personnelTypeUsed', 1));
    $this->actingAs($this->central)->delete(route('personnel-files.settings.types.destroy', $used))->assertSessionHasErrors('type');
    $this->actingAs($this->central)->delete(route('personnel-files.settings.types.destroy', $type))->assertRedirect(route('personnel-files.settings'))->assertSessionHasNoErrors();
    expect(PersonnelFileDocumentType::query()->whereKey($type->id)->exists())->toBeFalse()
        ->and(PersonnelFileDocumentType::query()->whereKey($used->id)->exists())->toBeTrue();
});

test('scanning follows the rules: formats, count, duplicates and what each type asks for', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);
    $store = fn (array $data) => $this->actingAs($this->healthRecords)->post(route('personnel-files.documents.store', $file), ['document_type_id' => pfType('other'), ...$data]);

    // Only the chosen formats.
    pfSettings(['allowed_formats' => ['pdf'], 'max_files_per_upload' => 2]);
    $store(['files' => [UploadedFile::fake()->image('scan.png')]])->assertSessionHasErrors('files.0');
    $store(['files' => [pfPdf('a.pdf'), pfPdf('b.pdf'), pfPdf('c.pdf')]])->assertSessionHasErrors('files');

    // The same scan twice: in one upload, then again later.
    $same = "%PDF-1.4\nsame content\n%%EOF";
    $store(['files' => [UploadedFile::fake()->createWithContent('one.pdf', $same), UploadedFile::fake()->createWithContent('two.pdf', $same)]])->assertSessionHasErrors('files');
    $store(['files' => [UploadedFile::fake()->createWithContent('one.pdf', $same)]])->assertSessionHasNoErrors();
    $store(['files' => [UploadedFile::fake()->createWithContent('again.pdf', $same)]])->assertSessionHasErrors('files');
    // Turned off, the same scan is accepted.
    pfSettings(['reject_duplicate_scans' => false]);
    $store(['files' => [UploadedFile::fake()->createWithContent('again.pdf', $same)]])->assertSessionHasNoErrors();

    // What the type asks for, and the page count when the rule is on.
    PersonnelFileDocumentType::query()->where('code', 'other')->update(['requires_reference' => true, 'requires_date' => true]);
    pfSettings(['require_page_count' => true]);
    $store(['files' => [pfPdf('c.pdf')]])->assertSessionHasErrors(['reference_number', 'document_date', 'page_count']);
    $store(['files' => [pfPdf('c.pdf')], 'reference_number' => 'HR/1/2019', 'document_date' => '2019-01-01', 'page_count' => 3])->assertSessionHasNoErrors();
    expect(PersonnelFileDocument::query()->where('personnel_file_id', $file->id)->count())->toBe(3);
});

test('sending and closing follow the rules', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);
    pfSettings(['require_dispatch_reference' => true, 'require_documents_to_close' => true]);

    // A transfer needs the dispatch letter number.
    pfAssign($this->employeeA, $this->education);
    $this->actingAs($this->healthRecords)->get(route('personnel-files.send.edit', $file))->assertOk()
        ->assertInertia(fn ($page) => $page->where('personnelRules.require_dispatch_reference', true));
    $this->actingAs($this->healthRecords)->post(route('personnel-files.send', $file))->assertSessionHasErrors('dispatch_reference');
    pfAssign($this->employeeA, $this->health);
    $this->employeeA->forceFill(['status' => 'retired'])->save();

    $close = fn (array $data) => $this->actingAs($this->healthRecords)->post(route('personnel-files.close', $file), [
        'closure_reason' => 'retired', 'closed_on' => now()->toDateString(), 'dispatch_reference' => 'HB/9/19', ...$data,
    ]);
    $close([])->assertSessionHasErrors('closure_reason');
    pfUpload($this->healthRecords, $file);
    $close(['closure_reason' => 'other'])->assertSessionHasErrors('closure_note');
    $close(['closed_on' => '2017-06-01'])->assertSessionHasErrors('closed_on');
    $close(['dispatch_reference' => ''])->assertSessionHasErrors('dispatch_reference');

    // Closing asks for every required document.
    PersonnelFileDocumentType::query()->whereIn('code', ['appointment', 'other'])->update(['is_required' => true]);
    pfSettings(['require_required_types_to_close' => true]);
    $this->actingAs($this->healthRecords)->get(route('personnel-files.index', ['duty' => 'incomplete']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('personnelFiles.data', 1)->where('personnelDutyCounts.incomplete', 1));
    $this->actingAs($this->healthRecords)->get(route('personnel-files.close.edit', $file))->assertOk()
        ->assertInertia(fn ($page) => $page->has('personnelRules.missing_required', 1));
    $close([])->assertSessionHasErrors('closure_reason');
    $this->actingAs($this->healthRecords)->post(route('personnel-files.documents.store', $file), ['files' => [pfPdf('other.pdf')], 'document_type_id' => pfType('other')])
        ->assertSessionHasNoErrors();
    $close([])->assertSessionHasNoErrors();
    expect($file->refresh()->status)->toBe(PersonnelFileStatus::CLOSED)
        ->and(PersonnelFileMovement::query()->sole()->dispatch_reference)->toBe('HB/9/19');

    // A file on its way past the allowed days is late.
    PersonnelFileMovement::query()->update(['sent_at' => now()->subDays(20)]);
    $this->actingAs($this->healthRecords)->get(route('personnel-files.index', ['duty' => 'overdue']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('personnelFiles.data', 1)->where('personnelDutyCounts.overdue', 1));
    $this->actingAs($this->central)->get(route('personnel-files.movements.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('personnelMovements.data.0.overdue', true));
});

test('a confidential document opens only for the records staff and the central unit', function (): void {
    $file = pfOpen($this->healthRecords, $this->employeeA);
    PersonnelFileDocumentType::query()->where('code', 'appointment')->update(['is_confidential' => true]);
    pfUpload($this->healthRecords, $file);
    $document = PersonnelFileDocument::query()->sole();

    $this->actingAs($this->healthRecords)->get(route('personnel-files.documents.view', $document))->assertOk();
    $this->actingAs($this->central)->get(route('personnel-files.documents.view', $document))->assertOk();
    $this->actingAs($this->healthHead)->get(route('personnel-files.documents.view', $document))->assertForbidden();
    $this->actingAs($this->healthHead)->get(route('personnel-files.show', $file))->assertOk()
        ->assertInertia(fn ($page) => $page->where('personnelFile.documents.0.confidential', true)->where('personnelFile.documents.0.can_open', false));
});

// ── Elsewhere ───────────────────────────────────────────────────────────────

test('the employee page card answers only those who may see the file', function (): void {
    $cards = app(EmployeePersonnelFiles::class);
    expect($cards->canOpenFor($this->healthRecords->id, (string) $this->employeeA->id))->toBeTrue()
        ->and($cards->summaryFor($this->healthRecords->id, (string) $this->employeeA->id))->toBeNull();

    $file = pfOpen($this->healthRecords, $this->employeeA);
    pfUpload($this->healthRecords, $file, 2);

    $summary = $cards->summaryFor($this->healthHead->id, (string) $this->employeeA->id);
    expect($summary?->fileNumber)->toBe($file->file_number)->and($summary?->documentCount)->toBe(2)
        ->and($cards->summaryFor($this->educationRecords->id, (string) $this->employeeA->id))->toBeNull()
        ->and($cards->canOpenFor($this->healthRecords->id, (string) $this->employeeA->id))->toBeFalse();
});

test('a mistaken registration with an empty file can still be deleted, one with documents cannot', function (): void {
    $admin = User::factory()->create(['status' => 'active']);
    pfOpen($this->healthRecords, $this->employeeB);
    app(DeleteMistakenEmployeeAction::class)->execute($this->employeeB, 'Registered twice', $admin);
    expect(PersonnelFile::query()->count())->toBe(0);

    $file = pfOpen($this->healthRecords, $this->employeeA);
    pfUpload($this->healthRecords, $file);
    expect(fn () => app(DeleteMistakenEmployeeAction::class)->execute($this->employeeA->fresh(), 'Registered twice', $admin))
        ->toThrow(ValidationException::class);
    expect(PersonnelFile::query()->count())->toBe(1);
});

test('the module answers 404 when its feature is off', function (): void {
    config(['features.personnel_files' => false]);

    $this->actingAs($this->central)->get(route('personnel-files.index'))->assertNotFound();
});
