<?php

declare(strict_types=1);

use App\Backbone\Commands\EndAssignment;
use App\Backbone\Contracts\FloatingStatus;
use App\Backbone\Contracts\ReportingLines;
use App\Enums\AssignmentStatus;
use App\Enums\ReportingOutcome;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeFloatingPeriod;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Services\Floating\FloatingPeriods;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Pay\Application\Services\MonthlyPayCalculator;
use Modules\Pay\Domain\Models\EmployeeAllowance;
use Modules\Pay\Domain\Models\EmployeePayRecord;
use Modules\Pay\Domain\Models\PayAllowanceType;
use Modules\Pay\Domain\Models\PayScale;
use Modules\Pay\Domain\Models\PayScaleStep;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Floating employees (ADR 0071)
|--------------------------------------------------------------------------
|
| The owner's rules of 2026-12-09: a floating employee is paid the salary
| without allowances; floating has no time limit; placed lower the salary is
| kept, placed higher the employee gets the higher pay; floating employees
| come first when a position is filled, without obligation.
|
| "Now" is Wednesday 9 December 2026 in Addis Ababa.
*/
const FLOAT_TODAY = '2026-12-09';

/** @param array<int, string> $permissions */
function floatUser(string $role, array $permissions, ?Organization $scope = null): User
{
    $roleModel = Role::findOrCreate($role, 'web');
    foreach ($permissions as $permission) {
        $roleModel->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole($roleModel);
    if ($scope !== null) {
        UserOrganizationScope::query()->create(['user_id' => $user->id, 'organization_id' => $scope->id, 'scope_type' => 'self', 'is_active' => true]);
    }
    $user->forgetCachedPermissions();

    return $user->fresh();
}

function floatEmployee(string $number, Organization $org, ?OrganizationUnit $unit, Position $position): Employee
{
    $employee = Employee::query()->create([
        'employee_number' => $number, 'first_name' => $number, 'last_name' => 'Employee', 'full_name' => "{$number} Employee",
        'email' => strtolower($number).'@float.test', 'status' => 'active', 'gender' => 'female', 'service_start_date' => '2020-01-01',
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $org->id, 'organization_unit_id' => $unit?->id, 'position_id' => $position->id,
        'assignment_status' => 'active', 'effective_from' => '2020-01-01', 'is_current' => true,
    ]);
    $employee->update(['current_assignment_id' => $assignment->id]);

    return $employee->fresh();
}

function floatPosition(Organization $org, OrganizationUnit $unit, string $code, string $grade, bool $head = false): Position
{
    return Position::query()->create([
        'organization_id' => $org->id, 'organization_unit_id' => $unit->id, 'job_position_code' => $code,
        'title_en' => 'Post '.$code, 'grade_level' => $grade, 'is_active' => true, 'is_unit_head' => $head,
    ]);
}

/** A scale in force: grade IX from 5,000 and grade X from 7,000, three steps each. */
function floatScale(): void
{
    $scale = PayScale::query()->create(['name' => 'Test scale', 'effective_from' => '2026-01-01', 'status' => PayScale::STATUS_ACTIVE]);
    foreach (['IX' => [5000, 5500, 6000], 'X' => [7000, 7700, 8400]] as $grade => $figures) {
        foreach ($figures as $index => $basic) {
            PayScaleStep::query()->create(['pay_scale_id' => $scale->id, 'grade' => $grade, 'step_no' => $index + 1, 'basic_salary' => $basic]);
        }
    }
}

function floatPayLine(Employee $employee, Organization $org, string $grade, int $step, float $basic): void
{
    EmployeePayRecord::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $org->id, 'effective_from' => '2026-01-01', 'effective_to' => null,
        'reason' => 'hire', 'grade' => $grade, 'step_no' => $step, 'basic_salary' => $basic, 'currency' => 'ETB',
    ]);
}

/** @return array<string, mixed> */
function floatDecision(array $employeeIds, array $overrides = []): array
{
    return [
        'employee_ids' => $employeeIds, 'started_on' => '2026-12-01', 'reason' => 'restructuring',
        'decision_reference' => 'PSHRD/118/2019', 'decision_date' => '2026-11-28', ...$overrides,
    ];
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse(FLOAT_TODAY.' 09:00:00', 'Africa/Addis_Ababa')->setTimezone(date_default_timezone_get()));

    $type = OrganizationType::query()->create(['code' => 'FLT-TYPE', 'name_en' => 'Bureau']);
    $this->org = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'FLT-ORG', 'name_en' => 'Trade Bureau', 'status' => 'active']);
    $this->otherOrg = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'FLT-OTHER', 'name_en' => 'Health Bureau', 'status' => 'active']);
    $this->unit = OrganizationUnit::query()->create(['organization_id' => $this->org->id, 'code' => 'FLT-LIC', 'name_en' => 'Licensing', 'unit_type' => 'directorate', 'status' => 'active']);
    $this->hostUnit = OrganizationUnit::query()->create(['organization_id' => $this->org->id, 'code' => 'FLT-HR', 'name_en' => 'HR Directorate', 'unit_type' => 'directorate', 'status' => 'active']);
    $this->foreignUnit = OrganizationUnit::query()->create(['organization_id' => $this->otherOrg->id, 'code' => 'FLT-HB', 'name_en' => 'Health HR', 'unit_type' => 'directorate', 'status' => 'active']);

    $this->position = floatPosition($this->org, $this->unit, 'FLT-P1', 'IX');
    $this->headPosition = floatPosition($this->org, $this->hostUnit, 'FLT-HEAD', 'X', head: true);
    $this->lower = floatPosition($this->org, $this->hostUnit, 'FLT-LOW', 'IX');
    $this->higher = floatPosition($this->org, $this->hostUnit, 'FLT-HIGH', 'X');
    $this->foreignPosition = floatPosition($this->otherOrg, $this->foreignUnit, 'FLT-F1', 'IX');

    $this->employee = floatEmployee('FLT-A', $this->org, $this->unit, $this->position);
    $this->head = floatEmployee('FLT-H', $this->org, $this->hostUnit, $this->headPosition);
    $this->foreign = floatEmployee('FLT-F', $this->otherOrg, $this->foreignUnit, $this->foreignPosition);

    $this->hr = floatUser('FLT HR Officer', ['employees.view', 'employees.viewFloating', 'employees.float', 'positions.view', 'positions.viewAny', 'pay.view_org'], $this->org);
    $this->reader = floatUser('FLT Reader', ['employees.view', 'employees.viewFloating'], $this->org);

    app(OrganizationScopeService::class)->clearCache();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('an employee taken off a position becomes floating: the position is vacant, the assignment history is whole and the employee stays employed', function (): void {
    $this->actingAs($this->hr)->get(route('floating-employees.create', ['organization_id' => $this->org->id, 'unit_id' => $this->unit->id]))
        ->assertInertia(fn ($page) => $page->component('FloatingEmployees/Create')->has('employees', 1)->where('employees.0.employee_number', 'FLT-A'));

    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->employee->id], ['host_organization_unit_id' => $this->hostUnit->id]))
        ->assertSessionHasNoErrors()->assertRedirect(route('floating-employees.index'));

    $period = EmployeeFloatingPeriod::query()->where('employee_id', $this->employee->id)->firstOrFail();
    expect($period->isOpen())->toBeTrue()
        ->and($period->started_on->toDateString())->toBe('2026-12-01')
        ->and($period->from_position_id)->toBe($this->position->id)
        ->and($period->host_organization_unit_id)->toBe($this->hostUnit->id)
        ->and($period->decision_reference)->toBe('PSHRD/118/2019');

    $employee = $this->employee->fresh();
    $current = $employee->currentAssignment;
    expect($employee->status->value)->toBe('active')
        ->and($current->position_id)->toBeNull()
        ->and($current->assignment_status)->toBe(AssignmentStatus::Active)
        ->and($current->organization_id)->toBe($this->org->id)
        ->and($current->organization_unit_id)->toBe($this->hostUnit->id)
        ->and($current->effective_from->toDateString())->toBe('2026-12-01');

    // The placement before it is closed the day before and still on record.
    $previous = EmployeeAssignment::query()->where('employee_id', $employee->id)->where('position_id', $this->position->id)->firstOrFail();
    expect($previous->is_current)->toBeFalse()
        ->and($previous->assignment_status)->toBe(AssignmentStatus::Closed)
        ->and($previous->effective_to->toDateString())->toBe('2026-11-30');

    // Nobody holds the position any more.
    expect(EmployeeAssignment::query()->where('position_id', $this->position->id)->where('is_current', true)->where('assignment_status', 'active')->exists())->toBeFalse()
        ->and(app(FloatingStatus::class)->isFloatingOn($employee->id, FLOAT_TODAY))->toBeTrue()
        ->and(app(FloatingStatus::class)->isFloatingOn($employee->id, '2026-11-30'))->toBeFalse();

    $this->actingAs($this->reader)->get(route('floating-employees.index'))
        ->assertInertia(fn ($page) => $page->component('FloatingEmployees/Index')->has('periods.data', 1)
            ->where('periods.data.0.employee.employee_number', 'FLT-A')->where('periods.data.0.days', 8)->where('can.manage', false));
});

test('one decision makes several employees floating at once, or nobody when one of them cannot be', function (): void {
    $second = floatEmployee('FLT-B', $this->org, $this->unit, floatPosition($this->org, $this->unit, 'FLT-P2', 'IX'));

    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->employee->id, $second->id]))->assertSessionHasNoErrors();
    expect(EmployeeFloatingPeriod::query()->open()->count())->toBe(2);

    // Already floating: the whole decision is refused, the third employee keeps the position.
    $third = floatEmployee('FLT-C', $this->org, $this->unit, floatPosition($this->org, $this->unit, 'FLT-P3', 'IX'));
    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$third->id, $second->id]))->assertSessionHasErrors('employee_ids');
    expect(EmployeeFloatingPeriod::query()->open()->count())->toBe(2)
        ->and($third->fresh()->currentAssignment->position_id)->not->toBeNull();
});

test('a floating employee answers to the head of the host work unit', function (): void {
    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->employee->id], ['host_organization_unit_id' => $this->hostUnit->id]))->assertSessionHasNoErrors();

    $resolution = app(ReportingLines::class)->directSupervisor($this->employee->id);
    expect($resolution->outcome)->toBe(ReportingOutcome::Resolved)
        ->and($resolution->supervisorEmployeeUuid)->toBe($this->head->id);
});

test('a floating employee is paid the salary without allowances, and the allowances count again after placement', function (): void {
    floatScale();
    floatPayLine($this->employee, $this->org, 'IX', 2, 5500);
    $type = PayAllowanceType::query()->create(['code' => 'FLT-TRANSPORT', 'name_en' => 'Transport', 'name_am' => 'ትራንስፖርት', 'calculation' => 'fixed', 'default_amount' => 600, 'is_taxable' => false, 'is_pensionable' => false, 'is_active' => true, 'sort_order' => 1]);
    EmployeeAllowance::query()->create(['employee_id' => $this->employee->id, 'organization_id' => $this->org->id, 'allowance_type_id' => $type->id, 'amount' => 600, 'effective_from' => '2026-01-01']);

    $this->actingAs($this->hr)->get(route('pay.employees.show', $this->employee))
        ->assertInertia(fn ($page) => $page->where('payEstimate.allowances_total', MonthlyPayCalculator::money(600))->where('payAllowancesSuspended', false));

    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->employee->id]))->assertSessionHasNoErrors();

    // The salary is untouched, the allowance line is still there, but nothing of it is paid.
    $this->actingAs($this->hr)->get(route('pay.employees.show', $this->employee))
        ->assertInertia(fn ($page) => $page->where('payEstimate.basic', MonthlyPayCalculator::money(5500))
            ->where('payEstimate.allowances_total', MonthlyPayCalculator::money(0))
            ->where('payEstimate.gross', MonthlyPayCalculator::money(5500))
            ->where('payAllowancesSuspended', true)
            ->has('payAllowances', 1));

    $period = EmployeeFloatingPeriod::query()->where('employee_id', $this->employee->id)->firstOrFail();
    $this->actingAs($this->hr)->post(route('floating-employees.place.store', $period), ['position_id' => $this->lower->id, 'effective_date' => FLOAT_TODAY])->assertSessionHasNoErrors();

    $this->actingAs($this->hr)->get(route('pay.employees.show', $this->employee))
        ->assertInertia(fn ($page) => $page->where('payEstimate.allowances_total', MonthlyPayCalculator::money(600))->where('payAllowancesSuspended', false));
});

test('placed on a lower or equal grade the salary is kept; placed on a higher grade the employee gets the higher pay', function (): void {
    floatScale();
    // FLT-A is paid on grade X step 1 and is placed on a grade IX position: the pay line stays.
    floatPayLine($this->employee, $this->org, 'X', 1, 7000);
    // FLT-B is paid on grade IX step 3 and is placed on a grade X position: the lowest step of X above 6,000.
    $second = floatEmployee('FLT-B', $this->org, $this->unit, floatPosition($this->org, $this->unit, 'FLT-P2', 'IX'));
    floatPayLine($second, $this->org, 'IX', 3, 6000);

    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->employee->id, $second->id]))->assertSessionHasNoErrors();
    $periodA = EmployeeFloatingPeriod::query()->where('employee_id', $this->employee->id)->firstOrFail();
    $periodB = EmployeeFloatingPeriod::query()->where('employee_id', $second->id)->firstOrFail();

    $this->actingAs($this->hr)->get(route('floating-employees.place', $periodA))
        ->assertInertia(fn ($page) => $page->component('FloatingEmployees/Place')->where('period.grade', 'X')->where('earliestDate', '2026-12-02')
            ->where('positions', fn ($positions) => collect($positions)->pluck('job_position_code')->contains('FLT-LOW')
                && ! collect($positions)->pluck('job_position_code')->contains('FLT-HEAD')));

    $this->actingAs($this->hr)->post(route('floating-employees.place.store', $periodA), ['position_id' => $this->lower->id, 'effective_date' => FLOAT_TODAY])
        ->assertSessionHasNoErrors()->assertRedirect(route('floating-employees.index'));
    $periodA->refresh();
    expect($periodA->isOpen())->toBeFalse()
        ->and($periodA->end_kind)->toBe(EmployeeFloatingPeriod::END_PLACED)
        ->and($periodA->to_position_id)->toBe($this->lower->id)
        ->and($periodA->pay_outcome)->toBe(EmployeeFloatingPeriod::PAY_KEPT)
        ->and($this->employee->fresh()->currentAssignment->position_id)->toBe($this->lower->id)
        ->and(EmployeePayRecord::query()->where('employee_id', $this->employee->id)->count())->toBe(1)
        ->and((float) EmployeePayRecord::query()->where('employee_id', $this->employee->id)->value('basic_salary'))->toBe(7000.0);

    $this->actingAs($this->hr)->post(route('floating-employees.place.store', $periodB), ['position_id' => $this->higher->id, 'effective_date' => FLOAT_TODAY])->assertSessionHasNoErrors();
    $periodB->refresh();
    $line = EmployeePayRecord::query()->where('employee_id', $second->id)->whereNull('effective_to')->firstOrFail();
    expect($periodB->pay_outcome)->toBe(EmployeeFloatingPeriod::PAY_RAISED)
        ->and($line->grade)->toBe('X')
        ->and($line->step_no)->toBe(1)
        ->and((float) $line->basic_salary)->toBe(7000.0)
        ->and($line->effective_from->toDateString())->toBe(FLOAT_TODAY)
        ->and(EmployeePayRecord::query()->where('employee_id', $second->id)->whereDate('effective_to', '2026-12-08')->exists())->toBeTrue();

    $this->actingAs($this->reader)->get(route('floating-employees.index', ['show' => 'ended']))
        ->assertInertia(fn ($page) => $page->has('periods.data', 2));
});

test('a placement keeps the usual rules: an institution inside the scope, a free position, not locked, after the first floating day', function (): void {
    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->employee->id]))->assertSessionHasNoErrors();
    $period = EmployeeFloatingPeriod::query()->where('employee_id', $this->employee->id)->firstOrFail();

    // Another institution's position, outside the scope of this HR officer: refused (ADR 0003).
    $vacantElsewhere = floatPosition($this->otherOrg, $this->foreignUnit, 'FLT-F2', 'IX');
    $this->actingAs($this->hr)->post(route('floating-employees.place.store', $period), ['position_id' => $vacantElsewhere->id, 'effective_date' => FLOAT_TODAY])->assertSessionHasErrors('position_id');
    // A position that has its employee.
    $this->actingAs($this->hr)->post(route('floating-employees.place.store', $period), ['position_id' => $this->headPosition->id, 'effective_date' => FLOAT_TODAY])->assertSessionHasErrors('position_id');
    // A locked position (ADR 0055).
    $this->lower->forceFill(['locked_at' => now()])->save();
    $this->actingAs($this->hr)->post(route('floating-employees.place.store', $period), ['position_id' => $this->lower->id, 'effective_date' => FLOAT_TODAY])->assertSessionHasErrors('position_id');
    // On the first floating day itself.
    $this->actingAs($this->hr)->post(route('floating-employees.place.store', $period), ['position_id' => $this->higher->id, 'effective_date' => '2026-12-01'])->assertSessionHasErrors('effective_date');

    expect($period->fresh()->isOpen())->toBeTrue();
});

test('a floating employee can be placed in another institution: the assignment moves, the receiving institution pays, both institutions get an audit entry', function (): void {
    floatScale();
    floatPayLine($this->employee, $this->org, 'X', 1, 7000);
    $type = PayAllowanceType::query()->create(['code' => 'FLT-TRANSPORT', 'name_en' => 'Transport', 'name_am' => 'ትራንስፖርት', 'calculation' => 'fixed', 'default_amount' => 600, 'is_taxable' => false, 'is_pensionable' => false, 'is_active' => true, 'sort_order' => 1]);
    EmployeeAllowance::query()->create(['employee_id' => $this->employee->id, 'organization_id' => $this->org->id, 'allowance_type_id' => $type->id, 'amount' => 600, 'effective_from' => '2026-01-01']);
    $vacantElsewhere = floatPosition($this->otherOrg, $this->foreignUnit, 'FLT-F2', 'IX');
    $lockedElsewhere = floatPosition($this->otherOrg, $this->foreignUnit, 'FLT-F3', 'IX');
    $lockedElsewhere->forceFill(['locked_at' => now()])->save();

    // An officer who holds the authority in both institutions.
    $cityHr = floatUser('FLT City HR', ['employees.view', 'employees.viewFloating', 'employees.float'], $this->org);
    UserOrganizationScope::query()->create(['user_id' => $cityHr->id, 'organization_id' => $this->otherOrg->id, 'scope_type' => 'self', 'is_active' => true]);
    app(OrganizationScopeService::class)->clearCache();

    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->employee->id]))->assertSessionHasNoErrors();
    $period = EmployeeFloatingPeriod::query()->where('employee_id', $this->employee->id)->firstOrFail();

    // The picker offers the institutions of the officer's scope and the vacant positions of the one chosen.
    $this->actingAs($cityHr)->get(route('floating-employees.place', $period))
        ->assertInertia(fn ($page) => $page->has('organizations', 2)->where('targetOrganizationId', $this->org->id)
            ->where('positions', fn ($positions) => collect($positions)->pluck('job_position_code')->contains('FLT-LOW')));
    $this->actingAs($cityHr)->get(route('floating-employees.place', [$period, 'organization_id' => $this->otherOrg->id]))
        ->assertInertia(fn ($page) => $page->where('targetOrganizationId', $this->otherOrg->id)
            ->where('positions', fn ($positions) => collect($positions)->pluck('job_position_code')->sort()->values()->all() === ['FLT-F2', 'FLT-F3']));
    // An officer of one institution is offered that institution only, whatever the address says.
    $this->actingAs($this->hr)->get(route('floating-employees.place', [$period, 'organization_id' => $this->otherOrg->id]))
        ->assertInertia(fn ($page) => $page->has('organizations', 1)->where('targetOrganizationId', $this->org->id));

    $place = fn (User $user, array $data) => $this->actingAs($user)->post(route('floating-employees.place.store', $period), ['effective_date' => FLOAT_TODAY, ...$data]);
    // Outside the actor's scope: refused, with or without a letter.
    $place($this->hr, ['position_id' => $vacantElsewhere->id, 'placement_reference' => 'PSHRD/205/2019'])->assertSessionHasErrors('position_id');
    // Without the letter that decided it.
    $place($cityHr, ['position_id' => $vacantElsewhere->id])->assertSessionHasErrors('placement_reference');
    // The lock (ADR 0055) and the single seat (ADR 0065) hold in the other institution too.
    $place($cityHr, ['position_id' => $lockedElsewhere->id, 'placement_reference' => 'PSHRD/205/2019'])->assertSessionHasErrors('position_id');
    $place($cityHr, ['position_id' => $this->foreignPosition->id, 'placement_reference' => 'PSHRD/205/2019'])->assertSessionHasErrors('position_id');
    expect($period->fresh()->isOpen())->toBeTrue();

    $place($cityHr, ['position_id' => $vacantElsewhere->id, 'placement_reference' => 'PSHRD/205/2019'])
        ->assertSessionHasNoErrors()->assertRedirect(route('floating-employees.index'));

    $period->refresh();
    $assignment = $this->employee->fresh()->currentAssignment;
    expect($period->isOpen())->toBeFalse()
        ->and($period->end_kind)->toBe(EmployeeFloatingPeriod::END_PLACED)
        ->and($period->organization_id)->toBe($this->org->id)
        ->and($period->to_organization_id)->toBe($this->otherOrg->id)
        ->and($period->to_position_id)->toBe($vacantElsewhere->id)
        ->and($period->placement_reference)->toBe('PSHRD/205/2019')
        ->and($period->pay_outcome)->toBe(EmployeeFloatingPeriod::PAY_KEPT)
        ->and($assignment->organization_id)->toBe($this->otherOrg->id)
        ->and($assignment->organization_unit_id)->toBe($this->foreignUnit->id)
        ->and($assignment->position_id)->toBe($vacantElsewhere->id)
        ->and(app(FloatingStatus::class)->isFloatingOn($this->employee->id, FLOAT_TODAY))->toBeFalse();

    // The salary is kept: the same grade, step and figure, now paid by the receiving institution.
    $line = EmployeePayRecord::query()->where('employee_id', $this->employee->id)->whereNull('effective_to')->firstOrFail();
    expect($line->organization_id)->toBe($this->otherOrg->id)
        ->and($line->grade)->toBe('X')
        ->and($line->step_no)->toBe(1)
        ->and((float) $line->basic_salary)->toBe(7000.0)
        ->and($line->effective_from->toDateString())->toBe(FLOAT_TODAY)
        ->and(EmployeePayRecord::query()->where('employee_id', $this->employee->id)->where('organization_id', $this->org->id)->whereDate('effective_to', '2026-12-08')->exists())->toBeTrue()
        // The allowance of the institution left ended the day before.
        ->and(EmployeeAllowance::query()->where('employee_id', $this->employee->id)->whereDate('effective_to', '2026-12-08')->count())->toBe(1);

    // One audit entry for each institution, both naming the letter.
    foreach ([$this->otherOrg->id, $this->org->id] as $organizationId) {
        $reason = (string) DB::table('audit_logs')->where('actor_user_id', $cityHr->id)->where('event_type', 'assignment_changed')
            ->where('organization_id', $organizationId)->value('reason');
        expect($reason)->toContain('FLT-F2')->toContain('PSHRD/205/2019');
    }

    // The list of the institution left names where the employee went.
    $this->actingAs($this->reader)->get(route('floating-employees.index', ['show' => 'ended']))
        ->assertInertia(fn ($page) => $page->has('periods.data', 1)->where('periods.data.0.to_organization.id', $this->otherOrg->id)->where('periods.data.0.placement_reference', 'PSHRD/205/2019'));
});

test('placed in another institution on a higher grade the employee gets the higher pay, paid by the receiving institution', function (): void {
    floatScale();
    floatPayLine($this->employee, $this->org, 'IX', 3, 6000);
    $higherElsewhere = floatPosition($this->otherOrg, $this->foreignUnit, 'FLT-F4', 'X');
    $cityHr = floatUser('FLT City HR', ['employees.view', 'employees.viewFloating', 'employees.float'], $this->org);
    UserOrganizationScope::query()->create(['user_id' => $cityHr->id, 'organization_id' => $this->otherOrg->id, 'scope_type' => 'self', 'is_active' => true]);
    app(OrganizationScopeService::class)->clearCache();

    $this->actingAs($cityHr)->post(route('floating-employees.store'), floatDecision([$this->employee->id]))->assertSessionHasNoErrors();
    $period = EmployeeFloatingPeriod::query()->where('employee_id', $this->employee->id)->firstOrFail();
    $this->actingAs($cityHr)->post(route('floating-employees.place.store', $period), ['position_id' => $higherElsewhere->id, 'effective_date' => FLOAT_TODAY, 'placement_reference' => 'PSHRD/206/2019'])
        ->assertSessionHasNoErrors();

    $line = EmployeePayRecord::query()->where('employee_id', $this->employee->id)->whereNull('effective_to')->firstOrFail();
    expect($period->fresh()->pay_outcome)->toBe(EmployeeFloatingPeriod::PAY_RAISED)
        ->and($line->organization_id)->toBe($this->otherOrg->id)
        ->and($line->grade)->toBe('X')
        ->and((float) $line->basic_salary)->toBe(7000.0)
        ->and(EmployeePayRecord::query()->where('employee_id', $this->employee->id)->count())->toBe(2);
});

test('a floating employee is not hosted in a work unit of another institution', function (): void {
    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->employee->id], ['host_organization_unit_id' => $this->foreignUnit->id]))
        ->assertSessionHasErrors('host_organization_unit_id');
    expect(EmployeeFloatingPeriod::query()->where('employee_id', $this->employee->id)->exists())->toBeFalse();
});

test('the end of employment ends the floating period', function (): void {
    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->employee->id]))->assertSessionHasNoErrors();

    DB::transaction(fn () => app(EndAssignment::class)->execute($this->employee->fresh(), now(), 'resigned'));

    $period = EmployeeFloatingPeriod::query()->where('employee_id', $this->employee->id)->firstOrFail();
    expect($period->isOpen())->toBeFalse()
        ->and($period->end_kind)->toBe(EmployeeFloatingPeriod::END_SEPARATED)
        ->and($period->ended_on->toDateString())->toBe(FLOAT_TODAY);
});

test('a vacant position names the institution\'s floating employees first, those on its grade before the others', function (): void {
    $other = floatEmployee('FLT-B', $this->org, $this->unit, floatPosition($this->org, $this->unit, 'FLT-P2', 'X'));
    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$other->id], ['started_on' => '2026-11-20']))->assertSessionHasNoErrors();
    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->employee->id]))->assertSessionHasNoErrors();

    // FLT-LOW is on grade IX: FLT-A (left a grade IX position) comes before FLT-B, who has floated longer.
    $this->actingAs($this->hr)->get(route('positions.show', $this->lower))
        ->assertInertia(fn ($page) => $page->has('floatingCandidates', 2)
            ->where('floatingCandidates.0.employee_number', 'FLT-A')->where('floatingCandidates.1.employee_number', 'FLT-B')->where('canPlaceFloating', true));
    // A position that has its employee names nobody.
    $this->actingAs($this->hr)->get(route('positions.show', $this->headPosition))->assertInertia(fn ($page) => $page->has('floatingCandidates', 0));
});

test('the pages follow the permissions and the organization scope', function (): void {
    $this->actingAs($this->reader)->get(route('floating-employees.create'))->assertForbidden();
    $this->actingAs($this->reader)->post(route('floating-employees.store'), floatDecision([$this->employee->id]))->assertForbidden();
    $this->actingAs(floatUser('FLT Nobody', ['employees.view'], $this->org))->get(route('floating-employees.index'))->assertForbidden();

    // An employee of another institution is out of the HR officer's reach.
    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->foreign->id]))->assertForbidden();
    expect(EmployeeFloatingPeriod::query()->count())->toBe(0);

    // A period of another institution is not listed and cannot be placed.
    $otherHr = floatUser('FLT Other HR', ['employees.view', 'employees.viewFloating', 'employees.float'], $this->otherOrg);
    app(OrganizationScopeService::class)->clearCache();
    $this->actingAs($otherHr)->post(route('floating-employees.store'), floatDecision([$this->foreign->id]))->assertSessionHasNoErrors();
    $period = EmployeeFloatingPeriod::query()->where('employee_id', $this->foreign->id)->firstOrFail();

    $this->actingAs($this->hr)->get(route('floating-employees.index'))->assertInertia(fn ($page) => $page->has('periods.data', 0));
    $this->actingAs($this->hr)->get(route('floating-employees.place', $period))->assertForbidden();
    $this->actingAs($this->hr)->post(route('floating-employees.place.store', $period), ['position_id' => $this->lower->id, 'effective_date' => FLOAT_TODAY])->assertForbidden();
});

// ── Correcting a mistaken position (ADR 0072) ────────────────────────────────

test('a placement on the wrong position is corrected in place: no new assignment, the wrong position is vacant, the reason is audited', function (): void {
    $corrector = floatUser('FLT Corrector', ['employees.view', 'employees.correctPosition'], $this->org);
    app(OrganizationScopeService::class)->clearCache();
    $assignmentId = $this->employee->current_assignment_id;

    $this->actingAs($corrector)->get(route('employees.correct-position', $this->employee))
        ->assertInertia(fn ($page) => $page->component('Employees/CorrectPosition')
            ->where('current.position.job_position_code', 'FLT-P1')
            ->where('positions', fn ($positions) => collect($positions)->pluck('job_position_code')->sort()->values()->all() === ['FLT-HIGH', 'FLT-LOW']));

    $this->actingAs($corrector)->post(route('employees.correct-position.store', $this->employee), ['position_id' => $this->higher->id, 'reason' => 'Registered on the wrong post'])
        ->assertSessionHasNoErrors()->assertRedirect(route('employees.show', $this->employee));

    $employee = $this->employee->fresh();
    $current = $employee->currentAssignment;
    expect($employee->current_assignment_id)->toBe($assignmentId)
        ->and(EmployeeAssignment::query()->where('employee_id', $employee->id)->count())->toBe(1)
        ->and($current->position_id)->toBe($this->higher->id)
        ->and($current->organization_unit_id)->toBe($this->hostUnit->id)
        ->and($current->effective_from->toDateString())->toBe('2020-01-01')
        ->and(EmployeeAssignment::query()->where('position_id', $this->position->id)->exists())->toBeFalse()
        ->and(EmployeeFloatingPeriod::query()->count())->toBe(0);

    $this->assertDatabaseHas('audit_logs', ['event_type' => 'assignment_changed', 'actor_user_id' => $corrector->id]);
    expect((string) DB::table('audit_logs')->where('actor_user_id', $corrector->id)->where('event_type', 'assignment_changed')->value('reason'))->toContain('FLT-P1')->toContain('FLT-HIGH')->toContain('Registered on the wrong post');
});

test('a correction keeps the placement rules and its own permission', function (): void {
    $corrector = floatUser('FLT Corrector', ['employees.view', 'employees.correctPosition'], $this->org);
    app(OrganizationScopeService::class)->clearCache();
    $post = fn (string $positionId, string $reason = 'Wrong post chosen') => $this->actingAs($corrector)
        ->post(route('employees.correct-position.store', $this->employee), ['position_id' => $positionId, 'reason' => $reason]);

    $post($this->position->id)->assertSessionHasErrors('position_id');          // the same position
    $post($this->headPosition->id)->assertSessionHasErrors('position_id');      // has its employee
    $post(floatPosition($this->otherOrg, $this->foreignUnit, 'FLT-F2', 'IX')->id)->assertSessionHasErrors('position_id'); // another institution
    $this->lower->forceFill(['locked_at' => now()])->save();
    $post($this->lower->id)->assertSessionHasErrors('position_id');             // locked
    $post($this->higher->id, 'x')->assertSessionHasErrors('reason');            // no real reason
    expect($this->employee->fresh()->currentAssignment->position_id)->toBe($this->position->id);

    // The floating permissions do not carry the correction; another institution's employee is out of reach.
    $this->actingAs($this->hr)->get(route('employees.correct-position', $this->employee))->assertForbidden();
    $this->actingAs($this->hr)->post(route('employees.correct-position.store', $this->employee), ['position_id' => $this->higher->id, 'reason' => 'Wrong post chosen'])->assertForbidden();
    $this->actingAs($corrector)->get(route('employees.correct-position', $this->foreign))->assertForbidden();

    // A floating employee has no position to correct.
    $this->actingAs($this->hr)->post(route('floating-employees.store'), floatDecision([$this->employee->id]))->assertSessionHasNoErrors();
    $this->actingAs($corrector)->get(route('employees.correct-position', $this->employee))->assertNotFound();
});

// ── Every employee without a position is floating (owner's rule of 2026-12-10) ──

test('an employee on an assignment without a position is floating from its first day, is listed, and is placed like any other', function (): void {
    $employee = Employee::query()->create([
        'employee_number' => 'FLT-U', 'first_name' => 'FLT-U', 'last_name' => 'Employee', 'full_name' => 'FLT-U Employee',
        'email' => 'flt-u@float.test', 'status' => 'active', 'gender' => 'male', 'service_start_date' => '2026-10-01',
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $this->org->id, 'organization_unit_id' => $this->hostUnit->id, 'position_id' => null,
        'assignment_status' => 'active', 'effective_from' => '2026-10-01', 'is_current' => true,
    ]);
    $employee->update(['current_assignment_id' => $assignment->id]);

    $period = EmployeeFloatingPeriod::query()->where('employee_id', $employee->id)->firstOrFail();
    expect($period->isOpen())->toBeTrue()
        ->and($period->reason->value)->toBe('unassigned')
        ->and($period->started_on->toDateString())->toBe('2026-10-01')
        ->and($period->organization_id)->toBe($this->org->id)
        ->and($period->host_organization_unit_id)->toBe($this->hostUnit->id)
        ->and($period->from_position_id)->toBeNull()
        ->and($period->decision_reference)->toBeNull()
        ->and(app(FloatingStatus::class)->isFloatingOn($employee->id, FLOAT_TODAY))->toBeTrue();

    // Saving the assignment again opens nothing new.
    $assignment->update(['reason' => 'Checked']);
    expect(EmployeeFloatingPeriod::query()->where('employee_id', $employee->id)->count())->toBe(1);

    $this->actingAs($this->reader)->get(route('floating-employees.index'))
        ->assertInertia(fn ($page) => $page->has('periods.data', 1)->where('periods.data.0.employee.employee_number', 'FLT-U')
            ->where('periods.data.0.reason', 'unassigned')->where('periods.data.0.from_position', null));
    // The system's own reason is not offered on the decision form.
    $this->actingAs($this->hr)->get(route('floating-employees.create'))
        ->assertInertia(fn ($page) => $page->where('reasons', ['restructuring', 'position_abolished', 'positions_merged', 'other']));

    $this->actingAs($this->hr)->post(route('floating-employees.place.store', $period), ['position_id' => $this->lower->id, 'effective_date' => FLOAT_TODAY])->assertSessionHasNoErrors();
    expect($period->fresh()->isOpen())->toBeFalse()
        ->and($employee->fresh()->currentAssignment->position_id)->toBe($this->lower->id);
});

test('employees already without a position get their period, once; one with a position gets none', function (): void {
    $employee = floatEmployee('FLT-OLD', $this->org, $this->hostUnit, $this->lower);
    // As the data stood before the rule: no position, no period.
    DB::table('employee_assignments')->where('id', $employee->current_assignment_id)->update(['position_id' => null]);

    expect(EmployeeFloatingPeriod::query()->count())->toBe(0)
        ->and(app(FloatingPeriods::class)->openMissing())->toBe(1)
        ->and(app(FloatingPeriods::class)->openMissing())->toBe(0)
        ->and(EmployeeFloatingPeriod::query()->open()->pluck('employee_id')->all())->toBe([$employee->id]);
});
