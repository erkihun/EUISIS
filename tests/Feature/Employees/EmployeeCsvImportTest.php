<?php

declare(strict_types=1);

use App\Enums\AssignmentStatus;
use App\Enums\CodeRuleEntityType;
use App\Enums\CodeRuleResetFrequency;
use App\Enums\CodeRuleScopeStrategy;
use App\Enums\EmployeeStatus;
use App\Enums\EstablishmentStatus;
use App\Enums\OrganizationScopeType;
use App\Models\CodeRule;
use App\Models\EducationLevel;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeImportBatch;
use App\Models\EmployeeImportBatchRow;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\PositionEstablishment;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Services\Calendar\EthiopianCalendarService;
use App\Services\Employees\EmployeeCsvImportService;
use App\Services\Employees\EmployeeImportFileException;
use App\Support\Security\NationalIdHash;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** An organization with a unit and two vacant positions. */
function importOrg(string $prefix): array
{
    $type = OrganizationType::query()->firstOrCreate(
        ['code' => 'IMP-TYPE'],
        ['name_en' => 'Import Type'],
    );

    $org = Organization::query()->create([
        'organization_type_id' => $type->id,
        'code' => $prefix.'-ORG',
        'name_en' => $prefix.' Organization',
        'status' => 'active',
    ]);

    $unit = OrganizationUnit::query()->create([
        'organization_id' => $org->id,
        'code' => $prefix.'-U1',
        'name_en' => $prefix.' Unit',
        'unit_type' => 'department',
        'status' => 'active',
    ]);

    $positions = [];

    foreach ([1, 2] as $n) {
        $positions[$n] = Position::query()->create([
            'organization_id' => $org->id,
            'organization_unit_id' => $unit->id,
            'job_position_code' => $prefix.'-P'.$n,
            'title_en' => $prefix.' Officer '.$n,
            'is_active' => true,
        ]);
    }

    return compact('org', 'unit', 'positions');
}

/** Build a CSV upload from row arrays keyed by column name. */
function csvUpload(array $rows, string $name = 'employees.csv'): UploadedFile
{
    $columns = EmployeeCsvImportService::COLUMNS;
    $lines = [implode(',', $columns)];

    foreach ($rows as $row) {
        $lines[] = implode(',', array_map(
            static fn (string $column): string => (string) ($row[$column] ?? ''),
            $columns,
        ));
    }

    $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    file_put_contents($path, implode("\n", $lines)."\n");

    return new UploadedFile($path, $name, 'text/csv', null, true);
}

beforeEach(function (): void {
    app()->setLocale('en');

    foreach ([
        'employees.import.view',
        'employees.import.upload',
        'employees.import.confirm',
        'employees.view',
    ] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    Role::findOrCreate('Super Admin', 'web')->syncPermissions(Permission::all());
    Role::findOrCreate('Organizational Admin', 'web')->syncPermissions(Permission::all());
    // Holds no import permission at all — the unauthorised baseline.
    Role::findOrCreate('Employee', 'web');

    /*
     * Employee numbers come from the code-rule engine, which needs an active
     * rule for the Employee entity. Mirrors DatabaseSeeder and the other
     * employee feature tests.
     */
    CodeRule::query()->create([
        'entity_type' => CodeRuleEntityType::Employee->value,
        'scope_type' => null,
        'scope_id' => null,
        'name_en' => 'Employee Number',
        'prefix' => 'EMP',
        'format' => '{PREFIX}-{SEQUENCE}',
        'separator' => '-',
        'sequence_length' => 6,
        'next_number' => 1,
        'initial_sequence_number' => 1,
        'sequence_scope_strategy' => CodeRuleScopeStrategy::Auto,
        'sequence_scope_tokens' => [],
        'reset_frequency' => CodeRuleResetFrequency::Never,
        'year_format' => 'Y',
        'is_active' => true,
        'allow_manual_override' => true,
        'require_approval_for_override' => false,
        'active_scope_key' => CodeRule::buildActiveScopeKey(CodeRuleEntityType::Employee),
    ]);

    $this->alpha = importOrg('ALPHA');
    $this->beta = importOrg('BETA');

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');

    $this->service = app(EmployeeCsvImportService::class);
});

/** A well-formed row for the given context; each row is a different person (own phone and e-mail). */
function importRow(array $ctx, int $position = 1, array $overrides = []): array
{
    static $person = 0;
    $person++;

    return array_merge([
        'employee_number' => '',
        'first_name' => 'Abebe',
        'father_name' => 'Kebede',
        'grandfather_name' => 'Tesfaye',
        'gender' => 'male',
        'phone' => sprintf('0911%06d', $person),
        'email' => "abebe{$person}@example.et",
        'organization_code' => $ctx['org']->code,
        'organization_unit_code' => $ctx['unit']->code,
        'position_code' => $ctx['positions'][$position]->job_position_code,
        'employment_status' => 'active',
        'assignment_start_date' => '2026-01-01',
    ], $overrides);
}

it('opens the csv upload page for an authorised user', function (): void {
    $this->actingAs($this->admin)
        ->get(route('employees.import.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Employees/ImportCsv')
            ->where('can.upload', true)
            ->where('can.confirm', true)
        );
});

it('blocks a user without import permission', function (): void {
    $outsider = User::factory()->create();
    $outsider->assignRole('Employee');

    $this->actingAs($outsider)->get(route('employees.import.create'))->assertForbidden();
    $this->actingAs($outsider)
        ->post(route('employees.import.store'), ['file' => csvUpload([importRow($this->alpha)])])
        ->assertForbidden();
});

it('rejects a file that is not a csv', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'imp').'.pdf';
    file_put_contents($path, '%PDF-1.4');

    $this->actingAs($this->admin)
        ->post(route('employees.import.store'), [
            'file' => new UploadedFile($path, 'employees.pdf', 'application/pdf', null, true),
        ])
        ->assertSessionHasErrors('file');

    expect(Employee::query()->count())->toBe(0);
});

it('serves a csv template with the expected columns', function (): void {
    $response = $this->actingAs($this->admin)
        ->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id]))
        ->assertOk();

    $body = $response->getContent();

    foreach (EmployeeCsvImportService::templateColumns() as $column) {
        expect($body)->toContain($column);
    }

    expect(EmployeeCsvImportService::templateColumns())->not->toContain('employee_number');
});

it('catches rows missing required fields', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['first_name' => '', 'gender' => ''])]),
        $this->admin,
    );

    expect($batch->failed_rows)->toBe(1)
        ->and($batch->valid_rows)->toBe(0)
        ->and($batch->isImportable())->toBeFalse();

    $errors = EmployeeImportBatchRow::query()->firstOrFail()->errors;

    expect($errors)->not->toBeEmpty();
});

it('validates a clean file and writes nothing to employees', function (): void {
    $batch = $this->service->validate(csvUpload([importRow($this->alpha)]), $this->admin);

    expect($batch->status)->toBe(EmployeeImportBatch::STATUS_VALIDATED)
        ->and($batch->valid_rows)->toBe(1)
        ->and($batch->failed_rows)->toBe(0)
        // Validation is a dry run: no employee exists until confirm.
        ->and(Employee::query()->count())->toBe(0);
});

it('imports employees and their assignments', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1), importRow($this->alpha, 2, ['first_name' => 'Bekele'])]),
        $this->admin,
    );

    $result = $this->service->import($batch, $this->admin);

    expect($result['imported'])->toBe(2)
        ->and(Employee::query()->count())->toBe(2);

    $employee = Employee::query()->where('first_name', 'Abebe')->firstOrFail();
    $assignment = EmployeeAssignment::query()->where('employee_id', $employee->id)->firstOrFail();

    expect($assignment->organization_id)->toBe($this->alpha['org']->id)
        ->and($assignment->position_id)->toBe($this->alpha['positions'][1]->id)
        ->and($assignment->is_current)->toBeTrue()
        ->and($employee->full_name)->toBe('Abebe Kebede Tesfaye');
});

it('generates an employee number when the column is blank', function (): void {
    $batch = $this->service->validate(csvUpload([importRow($this->alpha)]), $this->admin);
    $this->service->import($batch, $this->admin);

    $employee = Employee::query()->firstOrFail();

    // The Code Rule supplies one; the row left it empty.
    expect($employee->employee_number)->not->toBeNull()
        ->and($employee->employee_number)->not->toBe('');
});

it('rejects the upload when no employee code rule is active', function (): void {
    CodeRule::query()
        ->where('entity_type', CodeRuleEntityType::Employee->value)
        ->update(['is_active' => false]);

    $batch = $this->service->validate(csvUpload([importRow($this->alpha)]), $this->admin);

    expect($batch->failed_rows)->toBe(1)
        ->and($batch->isImportable())->toBeFalse()
        ->and(implode(' ', EmployeeImportBatchRow::query()->firstOrFail()->errors))
        ->toContain(__('code-rules.no_active_rule'));
});

it('stores a random employee number in preview and uses the same value on confirm', function (): void {
    CodeRule::query()
        ->where('entity_type', CodeRuleEntityType::Employee->value)
        ->update(['format' => 'EMP-{RAND_6}']);

    $batch = $this->service->validate(csvUpload([importRow($this->alpha)]), $this->admin);
    $previewedNumber = $this->service->preview($batch)[0]['employee_number'];

    expect($previewedNumber)->toMatch('/^EMP-\d{6}$/');

    $this->service->import($batch, $this->admin);

    expect(Employee::query()->firstOrFail()->employee_number)->toBe($previewedNumber);
});

it('stores a rand_8 employee number in preview and uses the same value on confirm', function (): void {
    CodeRule::query()
        ->where('entity_type', CodeRuleEntityType::Employee->value)
        ->update(['format' => 'AAC-{RAND_8}']);

    $batch = $this->service->validate(csvUpload([importRow($this->alpha)]), $this->admin);
    $previewedNumber = $this->service->preview($batch)[0]['employee_number'];

    expect($previewedNumber)->toMatch('/^AAC-\d{8}$/');

    $this->service->import($batch, $this->admin);

    // The confirmed import must not roll a second, different number.
    expect(Employee::query()->firstOrFail()->employee_number)->toBe($previewedNumber);
});

it('ignores an employee number supplied in a legacy file and uses the code rule', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['employee_number' => 'CSV-0001'])]),
        $this->admin,
    );

    $this->service->import($batch, $this->admin);

    expect(Employee::query()->firstOrFail()->employee_number)
        ->toBe('EMP-000001')
        ->not->toBe('CSV-0001');
});

it('does not let a legacy csv number collide with an existing employee number', function (): void {
    Employee::query()->create([
        'employee_number' => 'CSV-DUP',
        'first_name' => 'Existing',
        'last_name' => 'Person',
        'full_name' => 'Existing Person',
        'status' => EmployeeStatus::Active->value,
    ]);

    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['employee_number' => 'CSV-DUP'])]),
        $this->admin,
    );

    expect($batch->failed_rows)->toBe(0)
        ->and($batch->isImportable())->toBeTrue();

    $this->service->import($batch, $this->admin);

    expect(Employee::query()->where('employee_number', 'CSV-DUP')->count())->toBe(1)
        ->and(Employee::query()->where('employee_number', 'EMP-000001')->exists())->toBeTrue();
});

it('generates unique numbers when legacy rows contain the same employee number', function (): void {
    $batch = $this->service->validate(
        csvUpload([
            importRow($this->alpha, 1, ['employee_number' => 'CSV-SAME']),
            importRow($this->alpha, 2, ['employee_number' => 'CSV-SAME', 'first_name' => 'Bekele']),
        ]),
        $this->admin,
    );

    expect($batch->valid_rows)->toBe(2)
        ->and($batch->failed_rows)->toBe(0);

    $this->service->import($batch, $this->admin);

    expect(Employee::query()->orderBy('employee_number')->pluck('employee_number')->all())
        ->toBe(['EMP-000001', 'EMP-000002']);
});

it('rejects a position that is already occupied', function (): void {
    $occupant = Employee::query()->create([
        'employee_number' => 'OCC-1',
        'first_name' => 'Sitting',
        'last_name' => 'Tenant',
        'full_name' => 'Sitting Tenant',
        'status' => EmployeeStatus::Active->value,
    ]);

    EmployeeAssignment::query()->create([
        'employee_id' => $occupant->id,
        'organization_id' => $this->alpha['org']->id,
        'organization_unit_id' => $this->alpha['unit']->id,
        'position_id' => $this->alpha['positions'][1]->id,
        'is_current' => true,
        'assignment_status' => AssignmentStatus::Active->value,
        'effective_from' => now()->toDateString(),
    ]);

    $batch = $this->service->validate(csvUpload([importRow($this->alpha, 1)]), $this->admin);

    expect($batch->failed_rows)->toBe(1);

    $template = $this->actingAs($this->admin)->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id]))->assertOk()->getContent();
    expect($template)->not->toContain($this->alpha['positions'][1]->id)
        ->and($template)->toContain($this->alpha['positions'][2]->id);

    $errors = implode(' ', EmployeeImportBatchRow::query()->firstOrFail()->errors);

    expect($errors)->toContain('occupied');
});

it('rejects the same position claimed twice in one file', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1), importRow($this->alpha, 1, ['first_name' => 'Second'])]),
        $this->admin,
    );

    expect($batch->valid_rows)->toBe(1)
        ->and($batch->failed_rows)->toBe(1);
});

it('places one employee on a position whatever number its approved record carries', function (): void {
    // One position, one employee (ADR 0065): a record left with several seats opens one.
    PositionEstablishment::query()->create([
        'establishment_number' => 'EST-IMP-1',
        'organization_id' => $this->alpha['org']->id,
        'position_id' => $this->alpha['positions'][1]->id,
        'approved_slots' => 2,
        'effective_from' => now()->subYear()->toDateString(),
        'status' => EstablishmentStatus::Approved->value,
    ]);

    $batch = $this->service->validate(csvUpload([
        importRow($this->alpha, 1),
        importRow($this->alpha, 1, ['first_name' => 'Second']),
        importRow($this->alpha, 1, ['first_name' => 'Third']),
    ]), $this->admin);

    expect($batch->valid_rows)->toBe(1)
        ->and($batch->failed_rows)->toBe(2);

    $template = $this->actingAs($this->admin)->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id]))->assertOk()->getContent();
    expect($template)->toContain($this->alpha['positions'][1]->id);
});

it('rejects an unknown organization code', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['organization_code' => 'NO-SUCH-ORG'])]),
        $this->admin,
    );

    expect($batch->failed_rows)->toBe(1);
});

it('rejects a position that belongs to another organization', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, [
            'position_code' => $this->beta['positions'][1]->job_position_code,
        ])]),
        $this->admin,
    );

    expect($batch->failed_rows)->toBe(1);
});

it('refuses rows outside an organizational admin scope', function (): void {
    $scoped = User::factory()->create();
    $scoped->assignRole('Organizational Admin');

    UserOrganizationScope::query()->create([
        'user_id' => $scoped->id,
        'organization_id' => $this->alpha['org']->id,
        'scope_type' => OrganizationScopeType::Self,
    ]);

    $batch = $this->service->validate(
        csvUpload([
            importRow($this->alpha, 1),
            // BETA is outside this admin's scope.
            importRow($this->beta, 1, ['first_name' => 'Outside']),
        ]),
        $scoped,
    );

    expect($batch->valid_rows)->toBe(1)
        ->and($batch->failed_rows)->toBe(1);

    $outsideRow = EmployeeImportBatchRow::query()->where('row_number', 3)->firstOrFail();

    expect(implode(' ', $outsideRow->errors))->toContain('outside your organization scope');
});

it('lets an unrestricted admin import across organizations', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1), importRow($this->beta, 1, ['first_name' => 'Bekele'])]),
        $this->admin,
    );

    expect($batch->failed_rows)->toBe(0);

    $this->service->import($batch, $this->admin);

    expect(Employee::query()->count())->toBe(2);
});

it('leaves out a row that turns invalid before confirm and imports the rest', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1), importRow($this->alpha, 2, ['first_name' => 'Bekele'])]),
        $this->admin,
    );

    expect($batch->isImportable())->toBeTrue();

    /*
     * Simulate a race: someone fills the second position between the check
     * and the confirmation. That row is left out with its reason; the first
     * row is still imported, so the importer is never left at a dead end.
     */
    $occupant = Employee::query()->create([
        'employee_number' => 'RACE-1',
        'first_name' => 'Race',
        'last_name' => 'Winner',
        'full_name' => 'Race Winner',
        'status' => EmployeeStatus::Active->value,
    ]);

    EmployeeAssignment::query()->create([
        'employee_id' => $occupant->id,
        'organization_id' => $this->alpha['org']->id,
        'position_id' => $this->alpha['positions'][2]->id,
        'is_current' => true,
        'assignment_status' => AssignmentStatus::Active->value,
        'effective_from' => now()->toDateString(),
    ]);

    $result = $this->service->import($batch, $this->admin);

    expect($result['imported'])->toBe(1)
        ->and($result['failed'])->toBe(1)
        ->and(Employee::query()->where('first_name', 'Abebe')->exists())->toBeTrue()
        ->and(Employee::query()->where('first_name', 'Bekele')->exists())->toBeFalse();

    $leftOut = EmployeeImportBatchRow::query()->where('row_number', 3)->firstOrFail();

    expect($leftOut->status)->toBe(EmployeeImportBatchRow::STATUS_INVALID)
        ->and(implode(' ', $leftOut->errors))->toContain('occupied')
        ->and($batch->fresh()->status)->toBe(EmployeeImportBatch::STATUS_IMPORTED);
});

it('imports the valid rows and keeps the rows with problems for download', function (): void {
    $batch = $this->service->validate(
        csvUpload([
            importRow($this->alpha, 1),
            importRow($this->alpha, 2, ['first_name' => 'Bekele', 'gender' => 'unknown']),
        ]),
        $this->admin,
    );

    expect($batch->valid_rows)->toBe(1)
        ->and($batch->failed_rows)->toBe(1)
        ->and($batch->isImportable())->toBeTrue();

    $result = $this->service->import($batch, $this->admin);

    expect($result['imported'])->toBe(1)
        ->and($result['failed'])->toBe(1)
        ->and(Employee::query()->count())->toBe(1);

    $lines = array_map('str_getcsv', array_filter(explode("\n", ltrim($this->service->failedRowsCsv($batch->fresh()), "\xEF\xBB\xBF"))));

    expect($lines)->toHaveCount(2)
        ->and($lines[0])->toBe([...EmployeeCsvImportService::COLUMNS, 'errors'])
        ->and($lines[1][1])->toBe('Bekele')
        ->and(end($lines[1]))->toContain('gender');
});

it('lets only the uploader download the rows that were left out', function (): void {
    $batch = $this->service->validate(csvUpload([importRow($this->alpha, 1, ['first_name' => ''])]), $this->admin);

    $this->actingAs($this->admin)
        ->get(route('employees.import.errors', $batch->id))
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename="employee-import-rows-to-fix.csv"');

    $other = User::factory()->create();
    $other->assignRole('Organizational Admin');

    $this->actingAs($other)
        ->get(route('employees.import.errors', $batch->id))
        ->assertForbidden();
});

it('skips template rows whose employee cells were left empty', function (): void {
    $batch = $this->service->validate(
        csvUpload([
            importRow($this->alpha, 1),
            // A vacant position nobody was entered for: placement only.
            [
                'organization_code' => $this->alpha['org']->code,
                'organization_unit_code' => $this->alpha['unit']->code,
                'position_code' => $this->alpha['positions'][2]->job_position_code,
                'employment_status' => 'active',
            ],
        ]),
        $this->admin,
    );

    expect($batch->total_rows)->toBe(2)
        ->and($batch->valid_rows)->toBe(1)
        ->and($batch->failed_rows)->toBe(0)
        ->and($batch->unfilledRows())->toBe(1)
        ->and($batch->isImportable())->toBeTrue()
        ->and(EmployeeImportBatchRow::query()->count())->toBe(1);
});

it('rejects a start date that is not a real date', function (string $value): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['assignment_start_date' => $value])]),
        $this->admin,
    );

    expect($batch->failed_rows)->toBe(1)
        ->and(implode(' ', EmployeeImportBatchRow::query()->firstOrFail()->errors))->toContain('assignment_start_date');
})->with(['31/02/2026', '2026-13-01', 'yesterday', '5/6/26']);

it('reads start dates in the calendar chosen for the file', function (): void {
    // 1 Meskerem 2018 in the Ethiopian calendar is 11 September 2025.
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['assignment_start_date' => '01/01/2018'])]),
        $this->admin,
        null,
        EmployeeCsvImportService::CALENDAR_ETHIOPIAN,
    );

    expect($batch->failed_rows)->toBe(0);

    $this->service->import($batch, $this->admin);

    expect(EmployeeAssignment::query()->firstOrFail()->effective_from->toDateString())->toBe('2025-09-11');
});

it('reads day/month/year and year-month-day Gregorian start dates alike', function (string $value): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['assignment_start_date' => $value])]),
        $this->admin,
    );

    $this->service->import($batch, $this->admin);

    expect(EmployeeAssignment::query()->firstOrFail()->effective_from->toDateString())->toBe('2026-01-05');
})->with(['2026-01-05', '05/01/2026', '5.1.2026']);

it('questions a start date more than a year ahead', function (): void {
    // A Gregorian date read as Ethiopian lands seven or eight years late.
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['assignment_start_date' => now()->format('15/06/Y')])]),
        $this->admin,
        null,
        EmployeeCsvImportService::CALENDAR_ETHIOPIAN,
    );

    expect($batch->failed_rows)->toBe(1)
        ->and(implode(' ', EmployeeImportBatchRow::query()->firstOrFail()->errors))->toContain('calendar');
});

it('requires the grandfather name, as the employee form and the database do', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['grandfather_name' => ''])]),
        $this->admin,
    );

    expect($batch->failed_rows)->toBe(1)
        ->and(implode(' ', EmployeeImportBatchRow::query()->firstOrFail()->errors))->toContain('grandfather_name');
});

it('reports an unknown employment type instead of dropping it', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['employment_type' => 'full-time'])]),
        $this->admin,
    );

    expect($batch->failed_rows)->toBe(1)
        ->and(implode(' ', EmployeeImportBatchRow::query()->firstOrFail()->errors))->toContain('employment_type');
});

it('reports a value that is too long for its column', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['phone' => str_repeat('9', 40)])]),
        $this->admin,
    );

    expect($batch->failed_rows)->toBe(1)
        ->and(implode(' ', EmployeeImportBatchRow::query()->firstOrFail()->errors))->toContain('phone');
});

it('accepts gender written in Amharic or as one letter', function (string $value, string $expected): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['gender' => $value])]),
        $this->admin,
    );

    $this->service->import($batch, $this->admin);

    expect(Employee::query()->firstOrFail()->gender)->toBe($expected);
})->with([['ሴት', 'female'], ['ወንድ', 'male'], ['F', 'female'], ['Male', 'male']]);

it('reports the same person entered on two rows', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['phone' => '0911555000']), importRow($this->alpha, 2, ['phone' => '0911555000'])]),
        $this->admin,
    );

    expect($batch->valid_rows)->toBe(1)
        ->and($batch->failed_rows)->toBe(1)
        ->and(implode(' ', EmployeeImportBatchRow::query()->where('row_number', 3)->firstOrFail()->errors))->toContain('row 2');
});

it('refuses a file without the template columns and names them', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    file_put_contents($path, "name,age\nAbebe,30\n");

    $this->actingAs($this->admin)
        ->post(route('employees.import.store'), ['file' => new UploadedFile($path, 'people.csv', 'text/csv', null, true)])
        ->assertSessionHasErrors('file');

    expect(session('errors')->first('file'))->toContain('first_name')
        ->and(EmployeeImportBatch::query()->count())->toBe(0);
});

it('refuses a file with a heading row and nothing else', function (): void {
    expect(fn () => $this->service->validate(csvUpload([]), $this->admin))
        ->toThrow(EmployeeImportFileException::class);
});

it('refuses a csv whose letters are not utf-8', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    file_put_contents($path, implode(',', EmployeeCsvImportService::COLUMNS)."\n,Abeb\xE9,Kebede\n");

    expect(fn () => $this->service->validate(new UploadedFile($path, 'ansi.csv', 'text/csv', null, true), $this->admin))
        ->toThrow(EmployeeImportFileException::class, 'UTF-8');
});

it('reads a csv that uses semicolons between cells', function (): void {
    $row = importRow($this->alpha);
    $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    file_put_contents($path, implode(';', EmployeeCsvImportService::COLUMNS)."\n".implode(';', array_map(
        static fn (string $column): string => (string) ($row[$column] ?? ''),
        EmployeeCsvImportService::COLUMNS,
    ))."\n");

    $batch = $this->service->validate(new UploadedFile($path, 'semicolon.csv', 'text/csv', null, true), $this->admin);

    expect($batch->valid_rows)->toBe(1)->and($batch->failed_rows)->toBe(0);
});

it('round-trips the excel template: download, fill in, upload, import', function (): void {
    $xlsx = $this->service->templateXlsx($this->alpha['org'], 'en');
    $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
    file_put_contents($path, $xlsx);

    $spreadsheet = IOFactory::load($path);
    $sheet = $spreadsheet->getActiveSheet();
    $header = $sheet->toArray(null, false, false, false)[0];

    expect($header)->toBe(EmployeeCsvImportService::templateColumns());

    $column = static fn (string $name): int => array_search($name, $header, true) + 1;
    // Fill the first vacant position only; the second row stays empty.
    $sheet->setCellValue([$column('first_name'), 2], 'Hana');
    $sheet->setCellValue([$column('father_name'), 2], 'Girma');
    $sheet->setCellValue([$column('grandfather_name'), 2], 'Tadesse');
    $sheet->setCellValue([$column('gender'), 2], 'female');
    // A phone typed as a number and a date typed into a date cell, as Excel stores them.
    $sheet->setCellValue([$column('phone'), 2], 911223344);
    $sheet->setCellValue([$column('assignment_start_date'), 2], Date::PHPToExcel(new DateTime('2026-01-05')));
    (new Xlsx($spreadsheet))->save($path);

    $upload = new UploadedFile($path, 'filled.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $this->actingAs($this->admin)
        ->post(route('employees.import.store'), ['file' => $upload])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('employees.import.create'));

    $batch = EmployeeImportBatch::query()->firstOrFail();

    expect($batch->valid_rows)->toBe(1)
        ->and($batch->failed_rows)->toBe(0)
        ->and($batch->unfilledRows())->toBe(1);

    $this->service->import($batch, $this->admin);

    $employee = Employee::query()->firstOrFail();

    expect($employee->first_name)->toBe('Hana')
        ->and($employee->phone)->toBe('911223344')
        ->and(EmployeeAssignment::query()->firstOrFail()->effective_from->toDateString())->toBe('2026-01-05');
});

it('serves the template as an excel workbook when asked', function (): void {
    $response = $this->actingAs($this->admin)
        ->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id, 'format' => 'xlsx']))
        ->assertOk();

    expect($response->headers->get('content-disposition'))->toContain('.xlsx')
        ->and(substr((string) $response->getContent(), 0, 2))->toBe('PK');
});

it('shows the result on the import page after confirming', function (): void {
    $this->actingAs($this->admin)
        ->post(route('employees.import.store'), ['file' => csvUpload([
            importRow($this->alpha, 1),
            importRow($this->alpha, 2, ['first_name' => 'Bekele', 'email' => 'not-an-email']),
        ])]);

    $batch = EmployeeImportBatch::query()->firstOrFail();

    $this->actingAs($this->admin)
        ->get(route('employees.import.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('batch.valid_rows', 1)
            ->where('batch.failed_rows', 1)
            ->where('batch.finished', false)
            ->has('rows', 2));

    $this->actingAs($this->admin)
        ->post(route('employees.import.confirm', $batch->id))
        ->assertRedirect(route('employees.import.create'));

    $this->actingAs($this->admin)
        ->get(route('employees.import.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('batch.finished', true)
            ->where('batch.imported_rows', 1)
            ->where('batch.failed_rows', 1)
            ->where('batch.importable', false));
});

it('names the rows of the check in the language of the page', function (): void {
    $this->alpha['org']->update(['name_am' => 'አልፋ ተቋም']);
    $this->alpha['positions'][1]->update(['title_am' => 'ባለሙያ']);

    $batch = $this->service->validate(csvUpload([importRow($this->alpha)]), $this->admin);

    expect($this->service->preview($batch, 'am')[0])
        ->toMatchArray(['organization' => 'አልፋ ተቋም', 'position' => 'ባለሙያ', 'start_date' => '2026-01-01'])
        ->and($this->service->preview($batch, 'en')[0]['organization'])->toBe('ALPHA Organization');
});

it('refuses to import a batch with no valid rows', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['first_name' => ''])]),
        $this->admin,
    );

    expect(fn () => $this->service->import($batch, $this->admin))
        ->toThrow(RuntimeException::class);

    expect(Employee::query()->count())->toBe(0);
});

it('records the batch and every row', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1), importRow($this->alpha, 1, ['first_name' => 'Clash'])], 'staff.csv'),
        $this->admin,
    );

    expect($batch->file_name)->toBe('staff.csv')
        ->and($batch->total_rows)->toBe(2)
        ->and((string) $batch->uploaded_by)->toBe((string) $this->admin->getKey())
        ->and(EmployeeImportBatchRow::query()->where('batch_id', $batch->id)->count())->toBe(2);

    // The raw row is kept verbatim for later dispute resolution.
    $first = EmployeeImportBatchRow::query()->where('row_number', 2)->firstOrFail();

    expect($first->row_data['first_name'])->toBe('Abebe');
});

it('links imported rows to the employees they created', function (): void {
    $batch = $this->service->validate(csvUpload([importRow($this->alpha)]), $this->admin);
    $this->service->import($batch, $this->admin);

    $row = EmployeeImportBatchRow::query()->firstOrFail();

    expect($row->status)->toBe(EmployeeImportBatchRow::STATUS_IMPORTED)
        ->and($row->employee_id)->toBe(Employee::query()->firstOrFail()->id);

    expect($batch->fresh()->status)->toBe(EmployeeImportBatch::STATUS_IMPORTED);
});

it('blocks confirming another user batch', function (): void {
    $batch = $this->service->validate(csvUpload([importRow($this->alpha)]), $this->admin);

    $other = User::factory()->create();
    $other->assignRole('Organizational Admin');

    UserOrganizationScope::query()->create([
        'user_id' => $other->id,
        'organization_id' => $this->beta['org']->id,
        'scope_type' => OrganizationScopeType::Self,
    ]);

    // A batch id in the URL must not be enough to commit someone else's upload.
    $this->actingAs($other)
        ->post(route('employees.import.confirm', $batch->id))
        ->assertForbidden();

    expect(Employee::query()->count())->toBe(0);
});

it('imports through the http flow end to end', function (): void {
    $this->actingAs($this->admin)
        ->post(route('employees.import.store'), ['file' => csvUpload([importRow($this->alpha)])])
        ->assertRedirect(route('employees.import.create'));

    $batch = EmployeeImportBatch::query()->firstOrFail();

    expect($batch->isImportable())->toBeTrue();

    $this->actingAs($this->admin)
        ->post(route('employees.import.confirm', $batch->id))
        ->assertRedirect(route('employees.import.create'));

    expect(Employee::query()->count())->toBe(1);
});

/*
 * The reader stops at MAX_ROWS. It used to stop silently, so an over-long file
 * produced a batch whose totals described only the part that was read.
 */
it('reports the rows it skipped past the row cap', function (): void {
    $service = app(EmployeeCsvImportService::class);
    $max = $service->maxRows();

    // Rows naming an organization that does not exist: each is rejected after
    // a single lookup, which keeps this file cheap to validate.
    $rows = array_fill(0, $max + 3, ['organization_code' => 'NO-SUCH-ORG', 'first_name' => 'Over', 'father_name' => 'Cap']);

    $batch = $service->validate(csvUpload($rows), $this->admin);

    expect($batch->total_rows)->toBe($max)
        ->and($service->skippedRowCount())->toBe(3);
});

it('warns on the import page when a file ran past the row cap', function (): void {
    $max = app(EmployeeCsvImportService::class)->maxRows();
    $rows = array_fill(0, $max + 2, ['organization_code' => 'NO-SUCH-ORG', 'first_name' => 'Over', 'father_name' => 'Cap']);

    $this->actingAs($this->admin)
        ->post(route('employees.import.store'), ['file' => csvUpload($rows)])
        ->assertRedirect(route('employees.import.create'));

    $this->actingAs($this->admin)
        ->get(route('employees.import.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('batch.over_limit_rows', 2)->where('maxRows', $max));
});

/* The template's example row must line up with its own header. */
it('serves a template whose sample row has one value per column', function (): void {
    $body = $this->actingAs($this->admin)->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id]))->getContent();
    $lines = explode("\n", trim(ltrim($body, "\xEF\xBB\xBF")));

    expect(str_getcsv($lines[1]))->toHaveCount(count(EmployeeCsvImportService::templateColumns()));
});

it('downloads real placement names only for the selected organization', function (): void {
    $body = $this->actingAs($this->admin)->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id]))->assertOk()->getContent();
    $lines = explode("\n", trim(substr($body, 3)));
    expect($lines)->toHaveCount(3);
    $row = array_combine(EmployeeCsvImportService::templateColumns(), str_getcsv($lines[1]));
    expect($row['organization_name'])->toBe($this->alpha['org']->name_en)
        ->and($row['organization_unit_name'])->toBe($this->alpha['unit']->name_en)
        ->and($row['position_name'])->toBe($this->alpha['positions'][1]->title_en)
        ->and($row['position_reference'])->toBe($this->alpha['positions'][1]->id)
        ->and($row['first_name'])->toBe('')
        ->and($body)->not->toContain($this->beta['org']->code)
        ->and($body)->not->toContain('abebe@example.et');
});

it('shows the old code of each position in the template', function (): void {
    $this->alpha['positions'][1]->forceFill(['old_code' => 'OLD-0042'])->save();

    $body = $this->actingAs($this->admin)->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id]))->assertOk()->getContent();
    $lines = explode("\n", trim(substr($body, 3)));
    $columns = EmployeeCsvImportService::templateColumns();
    $row = array_combine($columns, str_getcsv($lines[1]));

    expect($columns[array_search('position_name', $columns, true) + 1])->toBe('old_code')
        ->and($row['old_code'])->toBe('OLD-0042')
        ->and($row['position_reference'])->toBe($this->alpha['positions'][1]->id);
});

it('requires an active accessible organization for template downloads', function (): void {
    $this->actingAs($this->admin)->get(route('employees.import.template'))->assertSessionHasErrors('organization_id');
    $this->alpha['org']->update(['status' => 'inactive']);
    $this->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id]))->assertNotFound();
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('employees.import.view', 'web'));
    $user->organizationScopes()->create(['organization_id' => $this->beta['org']->id, 'scope_type' => 'self', 'is_active' => true]);
    $this->alpha['org']->update(['status' => 'active']);
    $this->actingAs($user)->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id]))->assertNotFound();
    $this->get(route('employees.import.template', ['organization_id' => $this->beta['org']->id]))->assertOk();
});

it('does not suggest inactive positions and keeps an organization starter when none remain', function (): void {
    foreach ($this->alpha['positions'] as $position) {
        $position->update(['is_active' => false]);
    }
    $body = $this->actingAs($this->admin)->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id]))->assertOk()->getContent();
    $lines = explode("\n", trim(substr($body, 3)));
    $row = array_combine(EmployeeCsvImportService::templateColumns(), str_getcsv($lines[1]));
    expect($lines)->toHaveCount(2)->and($row['organization_name'])->toBe($this->alpha['org']->name_en)->and($row['position_name'])->toBe('');
});

it('imports filled name templates and rejects mismatched names', function (string $locale): void {
    $this->alpha['org']->update(['name_am' => 'አልፋ ተቋም']);
    $this->alpha['unit']->update(['name_am' => 'አልፋ ክፍል']);
    $this->alpha['positions'][1]->update(['title_am' => 'አልፋ የሥራ መደብ']);
    $this->alpha['positions'][2]->update(['title_en' => $this->alpha['positions'][1]->title_en]);
    $csv = $this->service->templateCsv($this->alpha['org'], $locale);
    $lines = explode("\n", trim(substr($csv, 3)));
    $row = array_combine(EmployeeCsvImportService::templateColumns(), str_getcsv($lines[1]));
    $row['first_name'] = 'Test';
    $row['father_name'] = 'Employee';
    $row['grandfather_name'] = 'Family';
    $row['gender'] = 'male';
    $upload = function (array $row): UploadedFile {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, EmployeeCsvImportService::templateColumns());
        fputcsv($stream, array_values($row));
        rewind($stream);
        $file = UploadedFile::fake()->createWithContent('names.csv', stream_get_contents($stream));
        fclose($stream);

        return $file;
    };
    $batch = $this->service->validate($upload($row), $this->admin);
    expect($batch->valid_rows)->toBe(1);
    $scoped = User::factory()->create();
    $scoped->organizationScopes()->create(['organization_id' => $this->beta['org']->id, 'scope_type' => 'self', 'is_active' => true]);
    expect($this->service->validate($upload($row), $scoped)->failed_rows)->toBe(1);
    $row['position_name'] = 'Wrong position';
    $invalid = $this->service->validate($upload($row), $this->admin);
    expect($invalid->failed_rows)->toBe(1);
    $result = $this->service->import($batch, $this->admin);
    expect($result['imported'])->toBe(1);
    expect(EmployeeAssignment::where('position_id', $this->alpha['positions'][1]->id)->exists())->toBeTrue();
    expect(EmployeeAssignment::where('position_id', $this->alpha['positions'][2]->id)->exists())->toBeFalse();
})->with(['en', 'am']);

/*
 * Preview used to re-query the organization and the unit for every single row,
 * so a file repeating one organization cost three queries per row.
 */
it('looks the organization and unit up once when building a preview', function (): void {
    $ctx = importOrg('PRV');

    // Six rows: one shared organization and unit, a distinct vacant position
    // each, which is the shape of a real file.
    $rows = [];

    foreach (range(1, 6) as $n) {
        $position = Position::query()->create([
            'organization_id' => $ctx['org']->id,
            'organization_unit_id' => $ctx['unit']->id,
            'job_position_code' => 'PRV-EXTRA-'.$n,
            'title_en' => 'Preview Officer '.$n,
            'is_active' => true,
        ]);

        $rows[] = importRow($ctx, 1, [
            'position_code' => $position->job_position_code,
            'first_name' => 'Preview'.$n,
            'email' => "preview{$n}@example.et",
        ]);
    }

    $batch = app(EmployeeCsvImportService::class)->validate(csvUpload($rows), $this->admin);

    expect($batch->valid_rows)->toBe(6);

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    app(EmployeeCsvImportService::class)->preview($batch);

    /*
     * One query to load the rows, one for the organization, one for the unit
     * and one position lookup per row: ten or so. Re-querying the organization
     * and unit per row would be nineteen.
     */
    expect($queries)->toBeGreaterThan(0)->toBeLessThanOrEqual(12);
});

it('builds the template name columns in the requested locale', function (): void {
    $this->alpha['org']->update(['name_am' => 'አልፋ ተቋም']);
    $this->alpha['unit']->update(['name_am' => 'አልፋ ክፍል']);
    $this->alpha['positions'][1]->update(['title_am' => 'አልፋ የሥራ መደብ']);

    $amharic = $this->actingAs($this->admin)
        ->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id, 'locale' => 'am']))
        ->assertOk()
        ->getContent();

    $lines = explode("\n", trim(substr($amharic, 3)));
    $row = array_combine(EmployeeCsvImportService::templateColumns(), str_getcsv($lines[1]));

    expect($row['organization_name'])->toBe('አልፋ ተቋም')
        ->and($row['organization_unit_name'])->toBe('አልፋ ክፍል')
        ->and($row['position_name'])->toBe('አልፋ የሥራ መደብ')
        // The header stays in canonical keys, or the file cannot be re-imported.
        ->and(str_getcsv($lines[0]))->toBe(EmployeeCsvImportService::templateColumns());

    $english = $this->actingAs($this->admin)
        ->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id, 'locale' => 'en']))
        ->assertOk()
        ->getContent();

    $englishRow = array_combine(
        EmployeeCsvImportService::templateColumns(),
        str_getcsv(explode("\n", trim(substr($english, 3)))[1]),
    );

    expect($englishRow['organization_name'])->toBe($this->alpha['org']->name_en);
});

it('falls back to the other language when a translation is missing', function (): void {
    // name_am is deliberately left unset on the seeded organization.
    $body = $this->actingAs($this->admin)
        ->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id, 'locale' => 'am']))
        ->assertOk()
        ->getContent();

    $row = array_combine(
        EmployeeCsvImportService::templateColumns(),
        str_getcsv(explode("\n", trim(substr($body, 3)))[1]),
    );

    expect($row['organization_name'])->toBe($this->alpha['org']->name_en);
});

it('follows the session locale when the template url names none', function (): void {
    $this->alpha['org']->update(['name_am' => 'አልፋ ተቋም']);

    $body = $this->actingAs($this->admin)
        ->withSession(['locale' => 'am'])
        ->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id]))
        ->assertOk()
        ->getContent();

    $row = array_combine(
        EmployeeCsvImportService::templateColumns(),
        str_getcsv(explode("\n", trim(substr($body, 3)))[1]),
    );

    expect($row['organization_name'])->toBe('አልፋ ተቋም');
});

it('rejects an unsupported template locale', function (): void {
    $this->actingAs($this->admin)
        ->get(route('employees.import.template', ['organization_id' => $this->alpha['org']->id, 'locale' => 'fr']))
        ->assertSessionHasErrors('locale');
});

it('does not show database error details when an import fails in the database', function (): void {
    $batch = $this->service->validate(csvUpload([importRow($this->alpha)]), $this->admin);

    $this->mock(EmployeeCsvImportService::class, function ($mock): void {
        $mock->shouldReceive('import')->andThrow(new QueryException(
            'pgsql',
            'update "cache_locks" set "owner" = ?',
            ['secret-owner'],
            new PDOException('SQLSTATE[25P02]: In failed sql transaction'),
        ));
    });

    $this->actingAs($this->admin)
        ->post(route('employees.import.confirm', $batch->id))
        ->assertRedirect();

    $message = (string) session('flash.message');
    expect($message)->toBe(trim(__('employees.import.failed', ['reason' => ''])))
        ->and($message)->not->toContain('SQLSTATE')
        ->and($message)->not->toContain('cache_locks');
    expect(Employee::query()->count())->toBe(0);
});

it('imports a large file over several passes and can be continued', function (): void {
    $batch = $this->service->validate(csvUpload([
        importRow($this->alpha, 1),
        importRow($this->alpha, 2, ['first_name' => 'Sara', 'phone' => '0911000001', 'email' => 'sara@example.et']),
        importRow($this->beta, 1, ['first_name' => 'Dawit', 'phone' => '0911000002', 'email' => 'dawit@example.et']),
    ]), $this->admin);

    // No time at all: each pass still handles one row, so the batch always moves forward.
    $pass = $this->service->import($batch, $this->admin, null, 0.0);

    expect($pass['imported'])->toBe(1)
        ->and($pass['remaining'])->toBe(2)
        ->and($batch->refresh()->status)->toBe(EmployeeImportBatch::STATUS_VALIDATED)
        ->and($batch->isInProgress())->toBeTrue()
        ->and($batch->isFinished())->toBeFalse()
        ->and($batch->isImportable())->toBeTrue()
        ->and(Employee::query()->count())->toBe(1);

    $this->service->import($batch, $this->admin, null, 0.0);
    $last = $this->service->import($batch, $this->admin, null, 0.0);

    expect($last['remaining'])->toBe(0)
        ->and($last['total_imported'])->toBe(3)
        ->and($batch->refresh()->status)->toBe(EmployeeImportBatch::STATUS_IMPORTED)
        ->and($batch->isFinished())->toBeTrue()
        ->and(Employee::query()->pluck('first_name')->sort()->values()->all())->toBe(['Abebe', 'Dawit', 'Sara']);

    // A finished batch is never imported a second time.
    expect(fn () => $this->service->import($batch, $this->admin))->toThrow(RuntimeException::class);
    expect(Employee::query()->count())->toBe(3);
});

it('shows a finished batch again instead of importing it twice', function (): void {
    $batch = $this->service->validate(csvUpload([importRow($this->alpha)]), $this->admin);

    $this->actingAs($this->admin)->post(route('employees.import.confirm', $batch))->assertRedirect(route('employees.import.create'));
    $this->actingAs($this->admin)->post(route('employees.import.confirm', $batch))
        ->assertRedirect(route('employees.import.create'))
        ->assertSessionMissing('flash');

    expect(Employee::query()->count())->toBe(1);

    $this->actingAs($this->admin)
        ->get(route('employees.import.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('batch.finished', true)
            ->where('batch.in_progress', false)
            ->where('batch.imported_rows', 1)
            ->where('batch.remaining_rows', 0)
            ->has('maxFileBytes')
            ->where('rows.0.status', 'imported'));
});

it('names the template after the organization code, also when it has no ASCII spelling', function (): void {
    $this->alpha['org']->forceFill(['code' => 'ማ-001'])->save();
    $this->beta['org']->forceFill(['code' => 'ከአ-001'])->save();

    $names = collect([$this->alpha, $this->beta])->map(fn (array $ctx): string => (string) $this->actingAs($this->admin)
        ->get(route('employees.import.template', ['organization_id' => $ctx['org']->id, 'format' => 'xlsx', 'locale' => 'en']))
        ->assertOk()
        ->headers->get('Content-Disposition'));

    expect($names[0])->not->toBe($names[1])
        ->and($names[0])->toContain("filename*=utf-8''".rawurlencode('employee-import-ማ-001-template-en.xlsx'));
});

it('imports the optional details the employee form records', function (): void {
    $level = EducationLevel::query()->create(['code' => 'BA', 'name_en' => 'Bachelor Degree', 'name_am' => 'የመጀመሪያ ዲግሪ', 'rank' => 5, 'is_active' => true]);

    $batch = $this->service->validate(csvUpload([importRow($this->alpha, 1, [
        'name_en' => 'Abebe Kebede Tesfaye',
        'national_id' => '1234 5678 9012 3456',
        'date_of_birth' => '15/03/1990',
        'marital_status' => 'Married',
        'education_level' => 'bachelor degree',
        'field_of_study' => 'Accounting',
        'disability_type' => 'visual',
        'service_start_date' => '2015-07-08',
        'address' => 'Arada Woreda 01',
        'emergency_contact_name' => 'Sara Kebede',
        'emergency_contact_phone' => '+251 911 000 111',
    ])]), $this->admin);

    expect($batch->valid_rows)->toBe(1)->and($batch->failed_rows)->toBe(0);

    // Kept encrypted on the batch row, as the employee record keeps it.
    $stored = EmployeeImportBatchRow::query()->where('batch_id', $batch->id)->firstOrFail()->getRawOriginal('row_data');
    expect($stored)->toContain('sealed:')->not->toContain('1234567890123456')->not->toContain('1234 5678');

    $this->service->import($batch, $this->admin);

    $employee = Employee::query()->firstOrFail();

    expect($employee->name_en)->toBe('Abebe Kebede Tesfaye')
        ->and($employee->getRawOriginal('national_id_hash'))->toBe(NationalIdHash::of('1234567890123456'))
        ->and(Carbon::parse($employee->getRawOriginal('date_of_birth'))->toDateString())->toBe('1990-03-15')
        ->and($employee->getRawOriginal('marital_status'))->toBe('married')
        ->and($employee->education_level_id)->toBe($level->id)
        ->and($employee->field_of_study)->toBe('Accounting')
        ->and((bool) $employee->has_disability)->toBeTrue()
        ->and($employee->getRawOriginal('disability_type'))->toBe('visual')
        ->and(Carbon::parse($employee->getRawOriginal('service_start_date'))->toDateString())->toBe('2015-07-08')
        ->and($employee->address)->toBe('Arada Woreda 01')
        ->and($employee->emergency_contact_name)->toBe('Sara Kebede')
        ->and($employee->emergency_contact_phone)->toBe('+251 911 000 111');
});

it('reports a problem in an optional detail on its row', function (): void {
    $batch = $this->service->validate(csvUpload([
        importRow($this->alpha, 1, ['national_id' => '12345']),
        importRow($this->alpha, 1, ['date_of_birth' => '31/02/1990']),
        importRow($this->alpha, 1, ['date_of_birth' => '01/01/2990']),
        importRow($this->alpha, 1, ['date_of_birth' => '01/01/1990', 'service_start_date' => '01/01/1980']),
        importRow($this->alpha, 1, ['marital_status' => 'engaged']),
        importRow($this->alpha, 1, ['education_level' => 'No such level']),
        importRow($this->alpha, 1, ['has_disability' => 'maybe']),
        importRow($this->alpha, 1, ['has_disability' => 'yes']),
        importRow($this->alpha, 1, ['has_disability' => 'no', 'disability_type' => 'hearing']),
        importRow($this->alpha, 1, ['emergency_contact_phone' => 'call me']),
    ]), $this->admin);

    expect($batch->valid_rows)->toBe(0)->and($batch->failed_rows)->toBe(10);

    $errors = $batch->rows()->orderBy('row_number')->get()->mapWithKeys(
        fn (EmployeeImportBatchRow $row): array => [$row->row_number => implode(' ', $row->errors ?? [])],
    );

    expect($errors[2])->toContain('national_id')
        ->and($errors[3])->toContain('date_of_birth')
        ->and($errors[4])->toContain('date_of_birth')->toContain('not in the past')
        ->and($errors[5])->toContain('service_start_date must be later')
        ->and($errors[6])->toContain('marital_status')
        ->and($errors[7])->toContain('education_level')
        ->and($errors[8])->toContain('has_disability')
        ->and($errors[9])->toContain('disability_type is empty')
        ->and($errors[10])->toContain('has_disability says no')
        ->and($errors[11])->toContain('emergency_contact_phone');
});

it('refuses a national id that is already registered or repeated in the file', function (): void {
    $first = $this->service->validate(csvUpload([importRow($this->alpha, 1, ['national_id' => '1111222233334444'])]), $this->admin);
    $this->service->import($first, $this->admin);

    $batch = $this->service->validate(csvUpload([
        importRow($this->alpha, 2, ['first_name' => 'Sara', 'phone' => '0911000001', 'email' => 'sara@example.et', 'national_id' => '1111-2222-3333-4444']),
        importRow($this->beta, 1, ['first_name' => 'Dawit', 'phone' => '0911000002', 'email' => 'dawit@example.et', 'national_id' => '5555666677778888']),
        importRow($this->beta, 2, ['first_name' => 'Hana', 'phone' => '0911000003', 'email' => 'hana@example.et', 'national_id' => '5555666677778888']),
    ]), $this->admin);

    $errors = $batch->rows()->orderBy('row_number')->get()->mapWithKeys(
        fn (EmployeeImportBatchRow $row): array => [$row->row_number => implode(' ', $row->errors ?? [])],
    );

    expect($batch->valid_rows)->toBe(1)
        ->and($errors[2])->toContain('already registered')
        ->and($errors[3])->toBe('')
        ->and($errors[4])->toContain('earlier row');

    // The rows to fix come back with the number as it was typed.
    expect($this->service->failedRowsCsv($batch))->toContain('1111-2222-3333-4444');
});

it('reads the birth date in the calendar chosen for the file', function (): void {
    $batch = $this->service->validate(
        csvUpload([importRow($this->alpha, 1, ['assignment_start_date' => '', 'date_of_birth' => '05/01/1980'])]),
        $this->admin,
        null,
        EmployeeCsvImportService::CALENDAR_ETHIOPIAN,
    );

    expect($batch->valid_rows)->toBe(1);

    $this->service->import($batch, $this->admin);

    $expected = app(EthiopianCalendarService::class)->ethiopianToGregorian(1980, 1, 5)->toDateString();

    expect(Carbon::parse(Employee::query()->firstOrFail()->getRawOriginal('date_of_birth'))->toDateString())->toBe($expected)
        ->and($expected)->toStartWith('1987-09');
});

it('lists the accepted values on a second sheet of the excel template', function (): void {
    EducationLevel::query()->create(['code' => 'DIP', 'name_en' => 'Diploma', 'name_am' => 'ዲፕሎማ', 'rank' => 3, 'is_active' => true]);

    $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
    file_put_contents($path, $this->service->templateXlsx($this->alpha['org']));
    $workbook = IOFactory::load($path);

    expect($workbook->getSheetNames())->toBe(['employees', 'allowed_values']);

    $values = $workbook->getSheet(1)->toArray(null, false, false, false);

    expect($values[0])->toBe([
        'gender', 'employment_status', 'employment_type', 'marital_status', 'education_level', 'has_disability', 'disability_type',
        'assignment_start_date', 'date_of_birth', 'service_start_date',
    ])
        ->and(array_column($values, 4))->toContain('Diploma')
        ->and(array_column($values, 3))->toContain('married')
        // Each date column says how a date is written.
        ->and($values[1][8])->toContain('05/01/2018');

    // The workbook still uploads: only its first sheet is read.
    $sheet = $workbook->getSheet(0);
    $header = $sheet->toArray(null, false, false, false)[0];
    $birthColumn = array_search('date_of_birth', $header, true) + 1;

    // The whole column is text, so a row added below the ones handed out is too.
    $columnStyle = $workbook->getCellXfByIndex($sheet->getColumnDimensionByColumn($birthColumn)->getXfIndex());
    expect($columnStyle->getNumberFormat()->getFormatCode())->toBe('@');

    foreach (['first_name' => 'Marta', 'father_name' => 'Alemu', 'grandfather_name' => 'Bekele', 'gender' => 'female', 'education_level' => 'Diploma'] as $column => $value) {
        $sheet->setCellValue([array_search($column, $header, true) + 1, 2], $value);
    }

    (new Xlsx($workbook))->save($path);

    $batch = $this->service->validate(new UploadedFile($path, 'employees.xlsx', null, null, true), $this->admin);

    expect($batch->valid_rows)->toBe(1)->and($batch->failed_rows)->toBe(0);
});

it('makes a template for the vacant positions of one unit and the units below it', function (): void {
    $org = $this->alpha['org'];
    $team = OrganizationUnit::query()->create([
        'organization_id' => $org->id,
        'parent_unit_id' => $this->alpha['unit']->id,
        'code' => 'ALPHA-U1-T1',
        'name_en' => 'ALPHA Team',
        'unit_type' => 'team',
        'status' => 'active',
    ]);
    $other = OrganizationUnit::query()->create([
        'organization_id' => $org->id,
        'code' => 'ALPHA-U2',
        'name_en' => 'ALPHA Other Unit',
        'unit_type' => 'department',
        'status' => 'active',
    ]);
    $teamPosition = Position::query()->create(['organization_id' => $org->id, 'organization_unit_id' => $team->id, 'job_position_code' => 'ALPHA-T-P1', 'title_en' => 'Team Officer', 'is_active' => true]);
    $otherPosition = Position::query()->create(['organization_id' => $org->id, 'organization_unit_id' => $other->id, 'job_position_code' => 'ALPHA-O-P1', 'title_en' => 'Other Officer', 'is_active' => true]);

    $references = function (string $csv): array {
        $lines = array_values(array_filter(explode("\n", (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv))));
        $column = array_search('position_reference', str_getcsv($lines[0]), true);

        return array_map(static fn (string $line): string => str_getcsv($line)[$column], array_slice($lines, 1));
    };

    // The whole organization: all four vacant positions.
    expect($references($this->service->templateCsv($org)))->toHaveCount(4);

    // The first unit: its own two positions and its team's, not the other unit's.
    $forUnit = $references($this->service->templateCsv($org, 'en', $this->alpha['unit']));
    expect($forUnit)->toHaveCount(3)->toContain($teamPosition->id)->not->toContain($otherPosition->id);

    $response = $this->actingAs($this->admin)
        ->get(route('employees.import.template', ['organization_id' => $org->id, 'organization_unit_id' => $team->id, 'format' => 'csv', 'locale' => 'en']))
        ->assertOk();

    expect($references($response->getContent()))->toBe([$teamPosition->id])
        ->and($response->headers->get('Content-Disposition'))->toContain('alpha-u1-t1-template-en.csv');

    // A unit of another organization is not a unit of this one.
    $this->actingAs($this->admin)
        ->get(route('employees.import.template', ['organization_id' => $org->id, 'organization_unit_id' => $this->beta['unit']->id]))
        ->assertNotFound();
});

it('refuses a row whose phone another employee already holds', function (): void {
    $first = $this->service->validate(csvUpload([importRow($this->alpha, 1, ['phone' => '0944123456'])]), $this->admin);
    $this->service->import($first, $this->admin);
    $owner = Employee::query()->where('phone', '0944123456')->firstOrFail();

    $batch = $this->service->validate(csvUpload([importRow($this->alpha, 2, ['first_name' => 'Other', 'phone' => '+251944123456'])]), $this->admin);

    expect($batch->valid_rows)->toBe(0)
        ->and(implode(' ', $batch->rows()->first()->errors))->toContain($owner->employee_number);
});

it('refuses the second of two rows sharing one phone in a file', function (): void {
    $batch = $this->service->validate(csvUpload([
        importRow($this->alpha, 1, ['phone' => '912345678']),
        importRow($this->alpha, 2, ['first_name' => 'Other', 'phone' => '0912345678']),
    ]), $this->admin);

    expect($batch->valid_rows)->toBe(1)
        ->and(implode(' ', $batch->rows()->where('row_number', 3)->first()->errors))->toContain('row 2');
});

it('refuses a row with the full name and date of birth of an employee already registered', function (): void {
    $first = $this->service->validate(csvUpload([importRow($this->alpha, 1, ['date_of_birth' => '1990-05-04'])]), $this->admin);
    $this->service->import($first, $this->admin);

    $batch = $this->service->validate(csvUpload([importRow($this->alpha, 2, ['date_of_birth' => '1990-05-04'])]), $this->admin);

    expect($batch->valid_rows)->toBe(0)
        ->and(implode(' ', $batch->rows()->first()->errors))->toContain('date of birth');
});

it('imports two people with the same name but different birth dates', function (): void {
    $batch = $this->service->validate(csvUpload([
        importRow($this->alpha, 1, ['date_of_birth' => '1990-05-04']),
        importRow($this->alpha, 2, ['date_of_birth' => '1991-06-05']),
    ]), $this->admin);

    expect($batch->valid_rows)->toBe(2);
});
