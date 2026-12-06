<?php

declare(strict_types=1);

use App\Backbone\Contracts\EmployeeWorkWeek;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Models\WorkWeekAssignment;
use App\Models\WorkWeekSchedule;
use App\Services\Calendar\PublicHolidayCalendar;
use App\Services\Calendar\WorkWeekAssignmentService;
use App\Services\Calendar\WorkWeekResolver;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\DailyWork\Application\Services\DailyActivityCalendarService;
use Modules\DailyWork\Contracts\Data\DailyActivityDayStatus;
use Modules\Leave\Application\Services\LeaveDayCounter;
use Modules\Leave\Domain\Models\LeaveType;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Work weeks per institution, unit and employee (ADR 0046)
|--------------------------------------------------------------------------
|
| Monday 9 to Sunday 15 November 2026. The Health Bureau works Monday to
| Friday and Saturday morning; the Finance Bureau has no week of its own and
| follows the default, Monday to Friday.
*/

function wwUser(string $role, array $permissions): User
{
    $roleModel = Role::findOrCreate($role, 'web');
    foreach ($permissions as $permission) {
        $roleModel->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole($roleModel);
    $user->forgetCachedPermissions();

    return $user->fresh();
}

function wwEmployee(string $number, Organization $org, OrganizationUnit $unit, Position $position): Employee
{
    $employee = Employee::query()->create([
        'employee_number' => $number, 'first_name' => $number, 'last_name' => 'Worker', 'full_name' => "{$number} Worker",
        'status' => 'active', 'gender' => 'female', 'service_start_date' => '2020-01-01',
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $org->id, 'organization_unit_id' => $unit->id, 'position_id' => $position->id,
        'assignment_status' => 'active', 'effective_from' => '2020-01-01', 'is_current' => true,
    ]);
    $employee->update(['current_assignment_id' => $assignment->id]);

    return $employee->fresh();
}

function wwSchedule(string $code): WorkWeekSchedule
{
    return WorkWeekSchedule::query()->where('code', $code)->firstOrFail();
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-16 09:00:00', 'Africa/Addis_Ababa'));
    $type = OrganizationType::query()->create(['code' => 'WW-TYPE', 'name_en' => 'Bureau']);
    $this->health = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'WW-HEALTH', 'name_en' => 'Health Bureau', 'status' => 'active']);
    $this->finance = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'WW-FIN', 'name_en' => 'Finance Bureau', 'status' => 'active']);
    $this->directorate = OrganizationUnit::query()->create(['organization_id' => $this->health->id, 'code' => 'WW-DIR', 'name_en' => 'Clinical Directorate', 'unit_type' => 'directorate', 'status' => 'active']);
    $this->ward = OrganizationUnit::query()->create(['organization_id' => $this->health->id, 'parent_unit_id' => $this->directorate->id, 'code' => 'WW-WARD', 'name_en' => 'Emergency Ward', 'unit_type' => 'team', 'status' => 'active']);
    $this->financeUnit = OrganizationUnit::query()->create(['organization_id' => $this->finance->id, 'code' => 'WW-FU', 'name_en' => 'Treasury', 'unit_type' => 'directorate', 'status' => 'active']);
    $healthPosition = Position::query()->create(['organization_id' => $this->health->id, 'organization_unit_id' => $this->ward->id, 'job_position_code' => 'WW-P1', 'title_en' => 'Nurse', 'is_active' => true]);
    $financePosition = Position::query()->create(['organization_id' => $this->finance->id, 'organization_unit_id' => $this->financeUnit->id, 'job_position_code' => 'WW-P2', 'title_en' => 'Accountant', 'is_active' => true]);

    $this->nurse = wwEmployee('WW-N', $this->health, $this->ward, $healthPosition);
    $this->accountant = wwEmployee('WW-A', $this->finance, $this->financeUnit, $financePosition);

    $this->hr = wwUser('WW HR Officer', ['work_weeks.view', 'work_weeks.assign']);
    UserOrganizationScope::query()->create(['user_id' => $this->hr->id, 'organization_id' => $this->health->id, 'scope_type' => 'self', 'is_active' => true]);
    $this->catalog = wwUser('WW Catalog Manager', ['work_weeks.view', 'work_weeks.manage']);
    app(OrganizationScopeService::class)->clearCache();

    app(WorkWeekAssignmentService::class)->assign([
        'subject_type' => WorkWeekAssignment::SUBJECT_ORGANIZATION, 'subject_id' => $this->health->id,
        'work_week_schedule_id' => wwSchedule('mon_fri_sat_half')->id, 'effective_from' => '2026-11-01',
    ], $this->catalog);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('seeds the three common weeks with Monday to Friday as the default', function (): void {
    expect(WorkWeekSchedule::query()->pluck('code')->sort()->values()->all())->toBe(['mon_fri', 'mon_fri_sat_half', 'mon_sun'])
        ->and(app(WorkWeekResolver::class)->defaultSchedule()->code)->toBe('mon_fri')
        ->and(wwSchedule('mon_fri_sat_half')->kindOn(6)->value)->toBe('half')
        ->and(wwSchedule('mon_fri_sat_half')->workingWeekdays())->toBe([1, 2, 3, 4, 5, 6]);
});

it('takes the employee week, then the unit and its parents, then the institution, then the default', function (): void {
    $resolver = app(WorkWeekResolver::class);
    $saturday = '2026-11-14';

    expect($resolver->resolve($saturday, (string) $this->nurse->id, (string) $this->ward->id, (string) $this->health->id)['source'])->toBe(WorkWeekResolver::SOURCE_ORGANIZATION)
        ->and($resolver->resolve($saturday, (string) $this->accountant->id, (string) $this->financeUnit->id, (string) $this->finance->id)['source'])->toBe(WorkWeekResolver::SOURCE_DEFAULT)
        ->and($resolver->employeeDayWeight((string) $this->nurse->id, $saturday))->toBe(0.5)
        ->and($resolver->employeeDayWeight((string) $this->accountant->id, $saturday))->toBe(0.0)
        // Before the institution's week started, the default applied.
        ->and($resolver->employeeDayWeight((string) $this->nurse->id, '2026-10-31'))->toBe(0.0);

    // The parent directorate works seven days: the ward inherits it.
    $service = app(WorkWeekAssignmentService::class);
    $service->assign(['subject_type' => WorkWeekAssignment::SUBJECT_UNIT, 'subject_id' => $this->directorate->id,
        'work_week_schedule_id' => wwSchedule('mon_sun')->id, 'effective_from' => '2026-11-01'], $this->catalog);
    $resolved = app(WorkWeekResolver::class)->resolve($saturday, (string) $this->nurse->id, (string) $this->ward->id, (string) $this->health->id);
    expect($resolved['source'])->toBe(WorkWeekResolver::SOURCE_UNIT)
        ->and($resolved['schedule']->code)->toBe('mon_sun')
        ->and(app(EmployeeWorkWeek::class)->dayWeight((string) $this->nurse->id, '2026-11-15'))->toBe(1.0);

    // The nurse's own shift week wins over the unit's.
    $service->assign(['subject_type' => WorkWeekAssignment::SUBJECT_EMPLOYEE, 'subject_id' => $this->nurse->id,
        'work_week_schedule_id' => wwSchedule('mon_fri')->id, 'effective_from' => '2026-11-01'], $this->catalog);
    expect(app(EmployeeWorkWeek::class)->dayWeight((string) $this->nurse->id, '2026-11-15'))->toBe(0.0);
});

it('closes the week in force the day before a new one starts and refuses an earlier start', function (): void {
    $service = app(WorkWeekAssignmentService::class);
    $first = WorkWeekAssignment::query()->where('subject_id', $this->health->id)->firstOrFail();

    $service->assign(['subject_type' => WorkWeekAssignment::SUBJECT_ORGANIZATION, 'subject_id' => $this->health->id,
        'work_week_schedule_id' => wwSchedule('mon_sun')->id, 'effective_from' => '2026-12-01'], $this->catalog);

    expect($first->refresh()->effective_to->toDateString())->toBe('2026-11-30')
        ->and(app(WorkWeekResolver::class)->scheduleFor('2026-11-30', organizationId: (string) $this->health->id)->code)->toBe('mon_fri_sat_half')
        ->and(app(WorkWeekResolver::class)->scheduleFor('2026-12-01', organizationId: (string) $this->health->id)->code)->toBe('mon_sun')
        ->and(AuditLog::query()->where('event_type', 'work_week_assigned')->count())->toBe(2);

    expect(fn () => $service->assign(['subject_type' => WorkWeekAssignment::SUBJECT_ORGANIZATION, 'subject_id' => $this->health->id,
        'work_week_schedule_id' => wwSchedule('mon_fri')->id, 'effective_from' => '2026-11-20'], $this->catalog))
        ->toThrow(ValidationException::class);
});

it('counts a Saturday morning as half a leave day', function (): void {
    $annual = LeaveType::query()->where('code', 'annual')->firstOrFail();
    $counter = app(LeaveDayCounter::class);

    // Monday 9 to Sunday 15 November: five full days and a half Saturday for the nurse, five for the accountant.
    expect($counter->total($counter->days($annual, (string) $this->nurse->id, '2026-11-09', '2026-11-15')))->toBe(5.5)
        ->and($counter->total($counter->days($annual, (string) $this->accountant->id, '2026-11-09', '2026-11-15')))->toBe(5.0);

    // Half a day asked for on that Saturday is the whole morning: half a day, and a full day off.
    $saturday = $counter->days($annual, (string) $this->nurse->id, '2026-11-14', '2026-11-14', halfDay: true)[0];
    expect($saturday['portion'])->toBe(0.5)->and($saturday['is_full_day'])->toBeTrue()->and($saturday['is_counted'])->toBeTrue();
});

it('asks for a daily report on the Saturday only where Saturday is worked', function (): void {
    $calendar = app(DailyActivityCalendarService::class);
    $saturday = Carbon::parse('2026-11-14');

    expect($calendar->dayStatus($this->nurse, $saturday))->not->toBe(DailyActivityDayStatus::Weekend)
        ->and($calendar->dayStatus($this->accountant, $saturday))->toBe(DailyActivityDayStatus::Weekend)
        ->and(app(WorkWeekResolver::class)->isWorkingDayAnywhere($saturday))->toBeTrue()
        ->and(app(WorkWeekResolver::class)->isWorkingDayAnywhere(Carbon::parse('2026-11-15')))->toBeFalse();
});

it('never counts a holiday of the calendar as a working day, full or half', function (): void {
    foreach (['2026-11-12' => 'Thursday holiday', '2026-11-14' => 'Saturday holiday'] as $date => $name) {
        PublicHoliday::query()->create(['name_en' => $name, 'holiday_date' => $date, 'is_recurring' => false, 'is_active' => true]);
    }
    app(PublicHolidayCalendar::class)->clearCache();
    $annual = LeaveType::query()->where('code', 'annual')->firstOrFail();
    $counter = app(LeaveDayCounter::class);

    expect(app(EmployeeWorkWeek::class)->dayWeight((string) $this->nurse->id, '2026-11-12'))->toBe(0.0)
        ->and(app(EmployeeWorkWeek::class)->dayWeight((string) $this->nurse->id, '2026-11-14'))->toBe(0.0)
        // Monday 9 to Sunday 15: 5.5 working days less the two holidays.
        ->and($counter->total($counter->days($annual, (string) $this->nurse->id, '2026-11-09', '2026-11-15')))->toBe(4.0)
        ->and(app(DailyActivityCalendarService::class)->dayStatus($this->nurse, Carbon::parse('2026-11-14')))->toBe(DailyActivityDayStatus::PublicHoliday)
        ->and(app(WorkWeekResolver::class)->isOrganizationWorkingDay((string) $this->health->id, Carbon::parse('2026-11-14 10:00')))->toBeFalse();
});

it('opens reception appointments on the days the institution works', function (): void {
    $resolver = app(WorkWeekResolver::class);

    expect($resolver->isOrganizationWorkingDay((string) $this->health->id, Carbon::parse('2026-11-14 10:00')))->toBeTrue()
        ->and($resolver->isOrganizationWorkingDay((string) $this->finance->id, Carbon::parse('2026-11-14 10:00')))->toBeFalse();
});

it('lets HR assign a week inside their scope only', function (): void {
    $this->actingAs($this->hr)->get(route('work-weeks.index'))->assertOk();
    $this->actingAs($this->hr)->get(route('work-weeks.assignments.create'))->assertOk();
    $this->actingAs($this->hr)->getJson(route('work-weeks.assignments.lookup', ['organization_id' => $this->health->id, 'search' => 'WW-N']))
        ->assertOk()->assertJsonPath('employees.0.employee_number', 'WW-N');

    $this->actingAs($this->hr)->post(route('work-weeks.assignments.store'), [
        'subject_type' => 'organization_unit', 'subject_id' => $this->ward->id,
        'work_week_schedule_id' => wwSchedule('mon_sun')->id, 'effective_from' => '2026-11-20',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(WorkWeekAssignment::query()->where('subject_id', $this->ward->id)->value('organization_id'))->toBe((string) $this->health->id);

    $this->actingAs($this->hr)->post(route('work-weeks.assignments.store'), [
        'subject_type' => 'organization', 'subject_id' => $this->finance->id,
        'work_week_schedule_id' => wwSchedule('mon_sun')->id, 'effective_from' => '2026-11-20',
    ])->assertForbidden();
    $this->actingAs($this->hr)->getJson(route('work-weeks.assignments.lookup', ['organization_id' => $this->finance->id]))->assertForbidden();

    // HR assigns but does not change the city-wide list of weeks.
    $this->actingAs($this->hr)->get(route('work-weeks.schedules.create'))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('work-weeks.index'))->assertForbidden();
});

it('ends an assignment, after which the institution week applies again', function (): void {
    $service = app(WorkWeekAssignmentService::class);
    $unitWeek = $service->assign(['subject_type' => WorkWeekAssignment::SUBJECT_UNIT, 'subject_id' => $this->ward->id,
        'work_week_schedule_id' => wwSchedule('mon_sun')->id, 'effective_from' => '2026-11-01'], $this->catalog);

    $this->actingAs($this->hr)->patch(route('work-weeks.assignments.end', $unitWeek), ['effective_to' => '2026-11-14'])->assertSessionHasNoErrors();

    $resolver = app(WorkWeekResolver::class);
    $resolver->forget();
    expect($resolver->employeeDayWeight((string) $this->nurse->id, '2026-11-14'))->toBe(1.0)
        ->and($resolver->employeeDayWeight((string) $this->nurse->id, '2026-11-21'))->toBe(0.5);
});

it('keeps the days of a week in use and always one active default', function (): void {
    $this->actingAs($this->catalog)->post(route('work-weeks.schedules.store'), [
        'code' => 'mon_sat', 'name_en' => 'Monday to Saturday', 'name_am' => 'ከሰኞ እስከ ቅዳሜ',
        'days' => ['1' => 'full', '2' => 'full', '3' => 'full', '4' => 'full', '5' => 'full', '6' => 'full', '7' => 'rest'],
        'is_default' => false, 'is_active' => true,
    ])->assertRedirect(route('work-weeks.index'))->assertSessionHasNoErrors();

    $inUse = wwSchedule('mon_fri_sat_half');
    $this->actingAs($this->catalog)->patch(route('work-weeks.schedules.update', $inUse), [
        'code' => $inUse->code, 'name_en' => $inUse->name_en, 'name_am' => $inUse->name_am,
        'days' => [...$inUse->days, '6' => 'full'], 'is_default' => false, 'is_active' => true,
    ])->assertSessionHasErrors('days');

    $default = wwSchedule('mon_fri');
    $this->actingAs($this->catalog)->patch(route('work-weeks.schedules.update', $default), [
        'code' => $default->code, 'name_en' => $default->name_en, 'name_am' => $default->name_am,
        'days' => $default->days, 'is_default' => false, 'is_active' => true,
    ])->assertSessionHasErrors('is_default');

    // Making another week the default moves the flag.
    $monSat = wwSchedule('mon_sat');
    $this->actingAs($this->catalog)->patch(route('work-weeks.schedules.update', $monSat), [
        'code' => 'mon_sat', 'name_en' => 'Monday to Saturday', 'name_am' => null,
        'days' => $monSat->days, 'is_default' => true, 'is_active' => true,
    ])->assertSessionHasNoErrors();
    expect(WorkWeekSchedule::query()->where('is_default', true)->pluck('code')->all())->toBe(['mon_sat']);
});
