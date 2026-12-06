<?php

declare(strict_types=1);

use App\Http\Resources\EmployeeSelfServiceResource;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\GradeLevel;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Services\Employees\EmployeeGradeResolver;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Support\Carbon;
use Modules\Pay\Application\Services\MonthlyPayCalculator;
use Modules\Pay\Application\Services\PaySettings;
use Modules\Pay\Application\Services\ScaleGenerator;
use Modules\Pay\Contracts\Data\PayRoles;
use Modules\Pay\Contracts\EmployeePayLookup;
use Modules\Pay\Domain\Models\EmployeeAllowance;
use Modules\Pay\Domain\Models\EmployeePayRecord;
use Modules\Pay\Domain\Models\PayAllowanceType;
use Modules\Pay\Domain\Models\PayScale;
use Modules\Pay\Domain\Models\PayScaleStep;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Pay and benefits (ADR 0054, Modules/Pay/README.md)
|--------------------------------------------------------------------------
|
| "Now" is Friday 4 December 2026 in Addis Ababa. The figures below are test
| figures, not those of any law: the module never ships legal figures.
*/
const PAY_TODAY = '2026-12-04';

/** @param array<int, string> $permissions */
function payUser(string $role, array $permissions, ?Employee $employee = null): User
{
    $roleModel = Role::findOrCreate($role, 'web');
    foreach ($permissions as $permission) {
        $roleModel->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $user = User::factory()->create(array_filter(['status' => 'active', 'employee_id' => $employee?->id]));
    $user->assignRole($roleModel);
    $user->forgetCachedPermissions();

    return $user->fresh();
}

function payEmployee(string $number, Organization $org, OrganizationUnit $unit, Position $position): Employee
{
    $employee = Employee::query()->create([
        'employee_number' => $number, 'first_name' => $number, 'last_name' => 'Employee', 'full_name' => "{$number} Employee",
        'email' => strtolower($number).'@pay.test', 'status' => 'active', 'gender' => 'female', 'service_start_date' => '2020-01-01',
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $org->id, 'organization_unit_id' => $unit->id, 'position_id' => $position->id,
        'assignment_status' => 'active', 'effective_from' => '2020-01-01', 'is_current' => true,
    ]);
    $employee->update(['current_assignment_id' => $assignment->id]);

    return $employee->fresh();
}

/** A scale in force with two grades of three steps. */
function payActiveScale(): PayScale
{
    $scale = PayScale::query()->create(['name' => 'Test scale', 'effective_from' => '2026-01-01', 'status' => PayScale::STATUS_ACTIVE]);
    foreach (['IX' => [5000, 5500, 6000], 'X' => [7000, 7700, 8400]] as $grade => $figures) {
        foreach ($figures as $index => $basic) {
            PayScaleStep::query()->create(['pay_scale_id' => $scale->id, 'grade' => $grade, 'step_no' => $index + 1, 'basic_salary' => $basic]);
        }
    }

    return $scale->fresh();
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse(PAY_TODAY.' 09:00:00', 'Africa/Addis_Ababa')->setTimezone(date_default_timezone_get()));

    $orgType = OrganizationType::query()->create(['code' => 'PAY-TYPE', 'name_en' => 'Bureau']);
    $this->org = Organization::query()->create(['organization_type_id' => $orgType->id, 'code' => 'PAY-ORG', 'name_en' => 'Civil Service Bureau', 'name_am' => 'ሲቪል ሰርቪስ ቢሮ', 'status' => 'active']);
    $this->otherOrg = Organization::query()->create(['organization_type_id' => $orgType->id, 'code' => 'PAY-OTHER', 'name_en' => 'Health Bureau', 'status' => 'active']);
    $this->unit = OrganizationUnit::query()->create(['organization_id' => $this->org->id, 'code' => 'PAY-HR', 'name_en' => 'HR Directorate', 'unit_type' => 'directorate', 'status' => 'active']);
    $this->foreignUnit = OrganizationUnit::query()->create(['organization_id' => $this->otherOrg->id, 'code' => 'PAY-HB', 'name_en' => 'Health HR', 'unit_type' => 'directorate', 'status' => 'active']);
    $this->position = Position::query()->create(['organization_id' => $this->org->id, 'organization_unit_id' => $this->unit->id, 'job_position_code' => 'PAY-P1', 'title_en' => 'Officer', 'grade_level' => 'IX', 'is_active' => true]);
    $this->foreignPosition = Position::query()->create(['organization_id' => $this->otherOrg->id, 'organization_unit_id' => $this->foreignUnit->id, 'job_position_code' => 'PAY-P3', 'title_en' => 'Clerk', 'is_active' => true]);

    $this->employeeA = payEmployee('PAY-A', $this->org, $this->unit, $this->position);
    $this->employeeB = payEmployee('PAY-B', $this->org, $this->unit, $this->position);
    $this->employeeF = payEmployee('PAY-F', $this->otherOrg, $this->foreignUnit, $this->foreignPosition);

    $this->userA = payUser('PAY Employee', PayRoles::EMPLOYEE_PERMISSIONS, $this->employeeA);
    // HR officer of the Civil Service Bureau only; and the city-wide policy administrator.
    $this->hr = payUser('PAY HR Officer', PayRoles::HR_PERMISSIONS);
    UserOrganizationScope::query()->create(['user_id' => $this->hr->id, 'organization_id' => $this->org->id, 'scope_type' => 'self', 'is_active' => true]);
    $this->policy = payUser('PAY Policy Admin', PayRoles::SETTINGS_PERMISSIONS);

    app(OrganizationScopeService::class)->clearCache();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

// ── The salary scale ─────────────────────────────────────────────────────────

test('the policy administrator prepares a scale as a draft, enters its steps and puts it in force; the scale in force before it retires', function (): void {
    $old = payActiveScale();

    // The list, the new scale's page and, once saved, the scale's own page.
    $this->actingAs($this->policy)->get(route('pay.scales.index'))->assertInertia(fn ($page) => $page->component('modules/pay/Scales', false)->has('payScales', 1));
    $this->actingAs($this->policy)->get(route('pay.scales.create'))->assertInertia(fn ($page) => $page->component('modules/pay/ScaleCreate', false));
    $this->actingAs($this->policy)->post(route('pay.scales.store'), ['name' => 'Scale 2027', 'legal_reference' => 'Council decision', 'effective_from' => '2027-01-01'])
        ->assertSessionHasNoErrors();
    $scale = PayScale::query()->where('name', 'Scale 2027')->firstOrFail();
    expect($scale->status)->toBe(PayScale::STATUS_DRAFT);
    // Saving opens the scale's own page.
    $this->actingAs($this->policy)->post(route('pay.scales.store'), ['name' => 'Scale 2027 b', 'effective_from' => '2027-02-01'])
        ->assertRedirect(route('pay.scales.show', PayScale::query()->where('name', 'Scale 2027 b')->firstOrFail()));
    $this->actingAs($this->policy)->get(route('pay.scales.show', $scale))
        ->assertInertia(fn ($page) => $page->component('modules/pay/ScaleShow', false)->where('payScale.name', 'Scale 2027')->where('can.manage', true));

    // No steps yet: it cannot go in force.
    $this->actingAs($this->policy)->post(route('pay.scales.activate', $scale))->assertSessionHasErrors('status');

    $this->actingAs($this->policy)->put(route('pay.scales.steps.update', $scale), ['steps' => [
        ['grade' => 'IX', 'step_no' => 1, 'basic_salary' => 6000], ['grade' => 'IX', 'step_no' => 2, 'basic_salary' => 6600],
    ]])->assertSessionHasNoErrors();
    expect($scale->steps()->count())->toBe(2);

    // A grade and step entered twice is refused.
    $this->actingAs($this->policy)->put(route('pay.scales.steps.update', $scale), ['steps' => [
        ['grade' => 'IX', 'step_no' => 1, 'basic_salary' => 6000], ['grade' => 'IX', 'step_no' => 1, 'basic_salary' => 6100],
    ]])->assertSessionHasErrors('steps');

    $this->actingAs($this->policy)->post(route('pay.scales.activate', $scale))->assertSessionHasNoErrors();
    expect($scale->refresh()->status)->toBe(PayScale::STATUS_ACTIVE)
        ->and($old->refresh()->status)->toBe(PayScale::STATUS_RETIRED)
        ->and($old->effective_to->toDateString())->toBe('2026-12-31');

    // An HR officer may read the scale page; the rest is the policy administrator's.
    $this->actingAs($this->hr)->get(route('pay.scales.index'))->assertOk();
    $this->actingAs($this->hr)->get(route('pay.scales.show', $scale))->assertInertia(fn ($page) => $page->where('can.manage', false));
    $this->actingAs($this->hr)->get(route('pay.scales.create'))->assertForbidden();
    $this->actingAs($this->hr)->post(route('pay.scales.store'), ['name' => 'X', 'effective_from' => '2028-01-01'])->assertForbidden();
});

test("the employee's recorded grade follows the pay line in force; the position's grade stands in before one exists or with the module off", function (): void {
    $resolver = app(EmployeeGradeResolver::class);
    $this->employeeA->load('currentAssignment.position');
    expect($resolver->resolve($this->employeeA))->toBe(['grade' => 'IX', 'step_no' => null, 'source' => 'position']);

    // A pay line on grade X step 2 from the first of the month: the profile, the portal and the resolver say X / 2.
    $scale = payActiveScale();
    $step = $scale->steps()->where('grade', 'X')->where('step_no', 2)->firstOrFail();
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeA), ['effective_from' => '2026-12-01', 'reason' => 'promotion', 'pay_scale_step_id' => $step->id])
        ->assertSessionHasNoErrors();
    expect($resolver->resolve($this->employeeA->fresh()))->toBe(['grade' => 'X', 'step_no' => 2, 'source' => 'pay']);
    $profile = (new EmployeeSelfServiceResource($this->employeeA->fresh()))->resolve();
    expect($profile['job_grade'])->toBe('X')->and($profile['job_step'])->toBe(2);
    $this->actingAs($this->userA)->get('/my-portal')->assertInertia(fn ($page) => $page->where('assignment.grade_level', 'X')->where('employee.job_grade', 'X'));

    // A line that starts next month does not change today's grade; the module off falls back to the position.
    EmployeePayRecord::query()->where('employee_id', $this->employeeA->id)->delete();
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeA), ['effective_from' => '2027-01-01', 'reason' => 'promotion', 'pay_scale_step_id' => $step->id])
        ->assertSessionHasNoErrors();
    expect($resolver->resolve($this->employeeA->fresh())['grade'])->toBe('IX');
    config(['features.pay' => false]);
    expect($resolver->resolve($this->employeeA->fresh()))->toBe(['grade' => 'IX', 'step_no' => null, 'source' => 'position']);
});

test('the steps of a scale that pay lines use are fixed', function (): void {
    $scale = payActiveScale();
    $step = $scale->steps()->where('grade', 'IX')->where('step_no', 1)->firstOrFail();
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeA), ['effective_from' => '2026-12-01', 'reason' => 'hire', 'pay_scale_step_id' => $step->id])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->policy)->put(route('pay.scales.steps.update', $scale), ['steps' => [['grade' => 'IX', 'step_no' => 1, 'basic_salary' => 1]]])
        ->assertSessionHasErrors('steps');
    expect((float) $step->refresh()->basic_salary)->toBe(5000.0);
});

// ── Pay lines ────────────────────────────────────────────────────────────────

test('a pay line from a scale step carries the step figure, and a later line closes the one before it the day before', function (): void {
    $scale = payActiveScale();
    $step1 = $scale->steps()->where('grade', 'IX')->where('step_no', 1)->firstOrFail();
    $step2 = $scale->steps()->where('grade', 'IX')->where('step_no', 2)->firstOrFail();

    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeA), ['effective_from' => '2026-01-01', 'reason' => 'hire', 'pay_scale_step_id' => $step1->id, 'basic_salary' => 999])
        ->assertRedirect(route('pay.employees.show', $this->employeeA));
    $first = EmployeePayRecord::query()->where('employee_id', $this->employeeA->id)->firstOrFail();
    expect((float) $first->basic_salary)->toBe(5000.0)
        ->and($first->grade)->toBe('IX')->and($first->step_no)->toBe(1)
        ->and($first->organization_id)->toBe($this->org->id)
        ->and($first->effective_to)->toBeNull();

    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeA), ['effective_from' => '2026-12-01', 'reason' => 'step_increment', 'pay_scale_step_id' => $step2->id])
        ->assertSessionHasNoErrors();
    expect($first->refresh()->effective_to->toDateString())->toBe('2026-11-30');

    // A line before an existing one is refused: the later line is the one to correct.
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeA), ['effective_from' => '2026-06-01', 'reason' => 'correction', 'basic_salary' => 5200])
        ->assertSessionHasErrors('effective_from');

    // The contract answers the line covering a date.
    $lookup = app(EmployeePayLookup::class);
    expect($lookup->basicSalaryOn($this->employeeA->id, '2026-06-15')?->basicSalary)->toBe('5000.00')
        ->and($lookup->basicSalaryOn($this->employeeA->id, PAY_TODAY)?->basicSalary)->toBe('5500.00')
        ->and($lookup->basicSalaryOn($this->employeeA->id, '2025-01-01'))->toBeNull();
});

test('without a scale step the basic salary is typed, and a step of a retired scale is refused', function (): void {
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeA), ['effective_from' => '2026-12-01', 'reason' => 'hire'])
        ->assertSessionHasErrors('basic_salary');

    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeA), ['effective_from' => '2026-12-01', 'reason' => 'hire', 'grade' => 'VII', 'step_no' => 3, 'basic_salary' => '4321.50'])
        ->assertSessionHasNoErrors();
    expect((float) EmployeePayRecord::query()->where('employee_id', $this->employeeA->id)->value('basic_salary'))->toBe(4321.5);

    $retired = payActiveScale();
    $retired->forceFill(['status' => PayScale::STATUS_RETIRED])->save();
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeB), ['effective_from' => '2026-12-01', 'reason' => 'hire', 'pay_scale_step_id' => $retired->steps()->first()->id])
        ->assertSessionHasErrors('pay_scale_step_id');
});

// ── Allowances and the monthly figure ────────────────────────────────────────

test('allowances are added by type, the monthly figure follows the rates once entered, and an allowance can be ended', function (): void {
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeA), ['effective_from' => '2026-01-01', 'reason' => 'hire', 'basic_salary' => 10000])->assertSessionHasNoErrors();
    $housing = PayAllowanceType::query()->where('code', 'housing')->firstOrFail();
    $hardship = PayAllowanceType::query()->where('code', 'hardship')->firstOrFail();

    // The housing type has no default: a figure is required.
    $this->actingAs($this->hr)->post(route('pay.employees.allowances.store', $this->employeeA), ['allowance_type_id' => $housing->id, 'effective_from' => '2026-01-01'])
        ->assertSessionHasErrors('amount');
    $this->actingAs($this->hr)->post(route('pay.employees.allowances.store', $this->employeeA), ['allowance_type_id' => $housing->id, 'effective_from' => '2026-01-01', 'amount' => 2000])
        ->assertSessionHasNoErrors();
    // A percent type is a share of the basic salary.
    $this->actingAs($this->hr)->post(route('pay.employees.allowances.store', $this->employeeA), ['allowance_type_id' => $hardship->id, 'effective_from' => '2026-01-01', 'percent' => 10])
        ->assertSessionHasNoErrors();

    // No rates yet: gross only.
    $page = $this->actingAs($this->hr)->get(route('pay.employees.show', $this->employeeA));
    $page->assertOk()->assertInertia(fn ($inertia) => $inertia->component('modules/pay/Employee', false)
        ->where('payEstimate.gross', '13000.00')
        ->where('payEstimate.allowances_total', '3000.00')
        ->where('payEstimate.net', null)
        ->where('payEstimate.rates_set', false)
        ->where('can.manage', true));

    // Test rates: 7% employee pension on the basic, one bracket of 10% with a deduction of 100 above 5000.
    $this->actingAs($this->policy)->put(route('pay.settings.rates.update'), [
        'pension_employee_percent' => 7, 'pension_employer_percent' => 11,
        'tax_brackets' => [['from' => 0, 'to' => 5000, 'rate' => 0, 'deduction' => 0], ['from' => 5000.01, 'to' => null, 'rate' => 10, 'deduction' => 100]],
    ])->assertSessionHasNoErrors();
    app(PaySettings::class)->forget();

    // Taxable 13000 → 1300 − 100 = 1200; pension 7% of 10000 = 700; net 13000 − 700 − 1200 = 11100.
    $this->actingAs($this->hr)->get(route('pay.employees.show', $this->employeeA))
        ->assertInertia(fn ($inertia) => $inertia->component('modules/pay/Employee', false)
            ->where('payEstimate.pension_employee', '700.00')
            ->where('payEstimate.tax', '1200.00')
            ->where('payEstimate.net', '11100.00')
            ->where('payEstimate.rates_set', true));

    // Ending the housing allowance yesterday takes it out of today's figure.
    $allowance = EmployeeAllowance::query()->where('allowance_type_id', $housing->id)->firstOrFail();
    $this->actingAs($this->hr)->post(route('pay.employees.allowances.end', ['employee' => $this->employeeA, 'allowance' => $allowance]), ['effective_to' => '2026-12-03'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->hr)->get(route('pay.employees.show', $this->employeeA))
        ->assertInertia(fn ($inertia) => $inertia->where('payEstimate.gross', '11000.00'));
});

test('the tax is read from the bracket the taxable income falls in', function (): void {
    $brackets = PaySettings::normalizeBrackets([
        ['from' => 2000.01, 'to' => 4000, 'rate' => 15, 'deduction' => 142.5],
        ['from' => 0, 'to' => 600, 'rate' => 0, 'deduction' => 0],
        ['from' => 600.01, 'to' => 2000, 'rate' => 10, 'deduction' => 60],
        ['from' => 4000.01, 'to' => null, 'rate' => 20, 'deduction' => 302.5],
    ]);

    expect($brackets[0]['from'])->toBe(0.0)
        ->and(MonthlyPayCalculator::taxOn(500, $brackets))->toBe(0.0)
        ->and(MonthlyPayCalculator::taxOn(1000, $brackets))->toBe(40.0)
        ->and(MonthlyPayCalculator::taxOn(3000, $brackets))->toBe(307.5)
        ->and(MonthlyPayCalculator::taxOn(10000, $brackets))->toBe(1697.5);
});

// ── Who sees what ────────────────────────────────────────────────────────────

test('an HR officer works inside their scope only, never on their own pay, and an employee reads their own pay only', function (): void {
    $this->actingAs($this->hr)->get(route('pay.employees.show', $this->employeeF))->assertForbidden();
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeF), ['effective_from' => '2026-12-01', 'reason' => 'hire', 'basic_salary' => 1])->assertForbidden();

    // The register lists the employees of the scope only.
    $this->actingAs($this->hr)->get(route('pay.employees.index'))->assertOk()
        ->assertInertia(fn ($inertia) => $inertia->component('modules/pay/Employees', false)->has('payEmployees.data', 2));

    // An HR officer who is also an employee of the institution cannot record their own pay.
    $self = payEmployee('PAY-S', $this->org, $this->unit, $this->position);
    $this->hr->forceFill(['employee_id' => $self->id])->save();
    $this->actingAs($this->hr->fresh())->post(route('pay.employees.records.store', $self), ['effective_from' => '2026-12-01', 'reason' => 'hire', 'basic_salary' => 1])->assertForbidden();

    // The employee: own pay on My Portal, nothing on the register.
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeA), ['effective_from' => '2026-01-01', 'reason' => 'hire', 'basic_salary' => 8000])->assertSessionHasNoErrors();
    $this->actingAs($this->userA)->get(route('employee.pay.index'))->assertOk()
        ->assertInertia(fn ($inertia) => $inertia->component('modules/pay/MyPay', false)->where('hasEmployee', true)->where('payCurrent.basic_salary', '8000.00'));
    $this->actingAs($this->userA)->get(route('pay.employees.index'))->assertForbidden();
    $this->actingAs($this->userA)->get(route('pay.employees.show', $this->employeeA))->assertForbidden();
    $this->actingAs($this->userA)->get(route('pay.settings'))->assertForbidden();
});

test('the reports page sums the lines in force per institution and shows no person', function (): void {
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeA), ['effective_from' => '2026-01-01', 'reason' => 'hire', 'basic_salary' => 8000])->assertSessionHasNoErrors();
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeB), ['effective_from' => '2026-01-01', 'reason' => 'hire', 'basic_salary' => 6000])->assertSessionHasNoErrors();
    // A future line counts for nothing today.
    $this->actingAs($this->hr)->post(route('pay.employees.records.store', $this->employeeB), ['effective_from' => '2027-01-01', 'reason' => 'promotion', 'basic_salary' => 9000])->assertSessionHasNoErrors();
    EmployeePayRecord::query()->create(['employee_id' => $this->employeeF->id, 'organization_id' => $this->otherOrg->id, 'basic_salary' => 100000, 'effective_from' => '2026-01-01', 'reason' => 'hire']);

    $this->actingAs($this->hr)->get(route('pay.reports'))->assertOk()
        ->assertInertia(fn ($inertia) => $inertia->component('modules/pay/Reports', false)
            ->has('payTotals', 1)
            ->where('payTotals.0.employees', 2)
            ->where('payTotals.0.basic', '14000.00')
            ->where('payTotals.0.net', null)
            ->missing('payTotals.0.employee'));
});

test('the pay feature flag turns every route into a 404', function (): void {
    config()->set('features.pay', false);

    $this->actingAs($this->hr)->get(route('pay.employees.index'))->assertNotFound();
    $this->actingAs($this->userA)->get(route('employee.pay.index'))->assertNotFound();
});

// ── The scale formula ────────────────────────────────────────────────────────

test('the generator builds the table from the formula, names the grades from the registry, and the formula is saved with the steps', function (): void {
    foreach (['I', 'II', 'III', 'X', 'IV'] as $name) {
        GradeLevel::query()->create(['name' => $name]);
    }
    // Roman numerals sort by value, whatever order they were entered in.
    expect(ScaleGenerator::gradeLabels())->toBe(['I', 'II', 'III', 'IV', 'X']);

    $generator = new ScaleGenerator;
    // Each step +10% of the step before, rounded to the birr; each grade starts +50% over the grade before.
    $rows = $generator->generate(['grade_count' => 2, 'steps_per_grade' => 3, 'first_step_no' => 1, 'base_salary' => 1000, 'step_mode' => 'percent', 'step_value' => 10, 'grade_mode' => 'percent', 'grade_value' => 50, 'round_to' => 1], ['I', 'II']);
    expect(array_map(fn (array $r) => [$r['grade'], $r['step_no'], $r['basic_salary']], $rows))->toBe([
        ['I', 1, 1000.0], ['I', 2, 1100.0], ['I', 3, 1210.0],
        ['II', 1, 1500.0], ['II', 2, 1650.0], ['II', 3, 1815.0],
    ]);
    // Fixed amounts, steps numbered from 0, and the next grade starting at step 2 of the grade before; rounded to 5 birr.
    $rows = $generator->generate(['grade_count' => 2, 'steps_per_grade' => 3, 'first_step_no' => 0, 'base_salary' => 1001, 'step_mode' => 'amount', 'step_value' => 33, 'grade_mode' => 'step_of_previous', 'grade_value' => 2, 'round_to' => 5], ['I', 'II']);
    expect(array_map(fn (array $r) => [$r['grade'], $r['step_no'], $r['basic_salary']], $rows))->toBe([
        ['I', 0, 1000.0], ['I', 1, 1035.0], ['I', 2, 1070.0],
        ['II', 0, 1070.0], ['II', 1, 1105.0], ['II', 2, 1140.0],
    ]);

    // The endpoint answers rows for the editor and stores nothing; more grades than the registry has is refused.
    $formula = ['grade_count' => 5, 'steps_per_grade' => 9, 'first_step_no' => 1, 'base_salary' => 3000, 'step_mode' => 'percent', 'step_value' => 3, 'grade_mode' => 'percent', 'grade_value' => 12, 'round_to' => 1];
    $response = $this->actingAs($this->policy)->postJson(route('pay.scales.generate'), $formula)->assertOk();
    expect($response->json('steps'))->toHaveCount(45)
        ->and($response->json('steps.44.grade'))->toBe('X')
        ->and($response->json('formula.grade_count'))->toBe(5)
        ->and(PayScaleStep::query()->count())->toBe(0);
    $this->actingAs($this->policy)->postJson(route('pay.scales.generate'), ['grade_count' => 6] + $formula)->assertJsonValidationErrors('grade_count');
    $this->actingAs($this->policy)->postJson(route('pay.scales.generate'), ['grade_mode' => 'step_of_previous', 'grade_value' => 12] + $formula)->assertJsonValidationErrors('grade_value');
    $this->actingAs($this->hr)->postJson(route('pay.scales.generate'), $formula)->assertForbidden();

    // Saving the generated rows keeps the formula on the scale; the page shows it with the grade labels.
    $scale = PayScale::query()->create(['name' => 'Scale 2019', 'effective_from' => '2026-07-08', 'status' => PayScale::STATUS_DRAFT]);
    $this->actingAs($this->policy)->put(route('pay.scales.steps.update', $scale), ['steps' => $response->json('steps'), 'formula' => $response->json('formula')])->assertSessionHasNoErrors();
    expect($scale->steps()->count())->toBe(45)
        ->and((float) $scale->refresh()->formula['step_value'])->toBe(3.0);
    $this->actingAs($this->policy)->get(route('pay.scales.show', $scale))
        ->assertInertia(fn ($page) => $page->component('modules/pay/ScaleShow', false)
            ->where('payGradeLabels', ['I', 'II', 'III', 'IV', 'X'])
            ->where('payScale.formula.grade_mode', 'percent'));

    // Hand-entered steps without a formula still save, and clear a formula that no longer describes the table.
    $this->actingAs($this->policy)->put(route('pay.scales.steps.update', $scale), ['steps' => [['grade' => 'I', 'step_no' => 1, 'basic_salary' => 3000]], 'formula' => null])->assertSessionHasNoErrors();
    expect($scale->refresh()->formula)->toBeNull();
});

test('a scale restarts at a segment with its own base and step increase, and a pasted table is read into rows', function (): void {
    foreach (['I', 'II', 'III', 'IV'] as $name) {
        GradeLevel::query()->create(['name' => $name]);
    }
    // Grades I–II chain from 1000 (+10% a step, each grade at step 1 of the one before); grade III restarts at 5000 with +20% a step.
    $rows = (new ScaleGenerator)->generate([
        'grade_count' => 4, 'steps_per_grade' => 2, 'first_step_no' => 0, 'base_salary' => 1000, 'step_mode' => 'percent', 'step_value' => 10,
        'grade_mode' => 'step_of_previous', 'grade_value' => 1, 'round_to' => 1, 'segments' => [['start_grade' => 3, 'base_salary' => 5000, 'step_value' => 20]],
    ], ['I', 'II', 'III', 'IV']);
    expect(array_map(fn (array $r) => [$r['grade'], $r['step_no'], $r['basic_salary']], $rows))->toBe([
        ['I', 0, 1000.0], ['I', 1, 1100.0], ['II', 0, 1100.0], ['II', 1, 1210.0],
        ['III', 0, 5000.0], ['III', 1, 6000.0], ['IV', 0, 6000.0], ['IV', 1, 7200.0],
    ]);
    $this->actingAs($this->policy)->postJson(route('pay.scales.generate'), [
        'grade_count' => 2, 'steps_per_grade' => 2, 'first_step_no' => 0, 'base_salary' => 1000, 'step_mode' => 'percent', 'step_value' => 10,
        'grade_mode' => 'percent', 'grade_value' => 5, 'round_to' => 1, 'segments' => [['start_grade' => 3, 'base_salary' => 5000, 'step_value' => 20]],
    ])->assertJsonValidationErrors('segments');

    // The 2018 table pasted as published: labels, thousands separators, a heading line, mixed separators, one line without a label.
    $table = "ደረጃ\tመነሻ\t1\t2\t3\n".
        "I\t6,000\t6,120\t6,241\t6,365\n".
        "II  6,365  6,491  6,619  6,750\n".
        "6750,6884,7020,7159\n".
        "IV, 7159, 7301, 7444, 7589 ብር\n";
    $response = $this->actingAs($this->policy)->postJson(route('pay.scales.parse'), ['table' => $table, 'first_step_no' => 0])->assertOk();
    expect($response->json('grades'))->toBe(4)
        ->and($response->json('columns'))->toBe(4)
        ->and($response->json('warnings'))->toBe([])
        ->and($response->json('steps.0'))->toBe(['grade' => 'I', 'step_no' => 0, 'basic_salary' => 6000])
        ->and($response->json('steps.4'))->toBe(['grade' => 'II', 'step_no' => 0, 'basic_salary' => 6365])
        ->and($response->json('steps.8'))->toBe(['grade' => 'III', 'step_no' => 0, 'basic_salary' => 6750])
        ->and($response->json('steps.15'))->toBe(['grade' => 'IV', 'step_no' => 3, 'basic_salary' => 7589]);
    // A grade with fewer figures is reported, a grade twice is refused, an empty paste is refused.
    expect($this->actingAs($this->policy)->postJson(route('pay.scales.parse'), ['table' => "I 6000 6120\nII 6365 6491 6619", 'first_step_no' => 1])->assertOk()->json('warnings'))->toHaveCount(1);
    $this->actingAs($this->policy)->postJson(route('pay.scales.parse'), ['table' => "I 6000 6120\nI 6365 6491", 'first_step_no' => 1])->assertJsonValidationErrors('table');
    $this->actingAs($this->policy)->postJson(route('pay.scales.parse'), ['table' => 'ደረጃ መነሻ', 'first_step_no' => 1])->assertJsonValidationErrors('table');
    $this->actingAs($this->hr)->postJson(route('pay.scales.parse'), ['table' => $table, 'first_step_no' => 0])->assertForbidden();
});
