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
use App\Services\Calendar\WorkingYearCalculator;
use App\Services\Calendar\WorkWeekAssignmentService;
use App\Services\Calendar\WorkWeekResolver;
use App\Services\Legal\StatutoryDeadlineService;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Working Days: working hours on the work weeks (ADR 0048)
|--------------------------------------------------------------------------
|
| The Health Bureau works Monday to Friday and Saturday morning. Its week is
| given hours: 08:30 to 12:30 and 13:30 to 17:30 on full days, 08:30 to
| 12:30 on Saturday; 44 hours a week. The Finance Bureau follows the default
| week, Monday to Friday, which has no hours.
*/

const WH_FULL = [['08:30', '12:30'], ['13:30', '17:30']];
const WH_HALF = [['08:30', '12:30']];

function whUser(string $role, array $permissions): User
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

function whEmployee(string $number, Organization $org, OrganizationUnit $unit, Position $position): Employee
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

function whSchedule(string $code): WorkWeekSchedule
{
    return WorkWeekSchedule::query()->where('code', $code)->firstOrFail();
}

/** @return array<string, mixed> the schedule form as the page sends it */
function whForm(WorkWeekSchedule $schedule, array $overrides = []): array
{
    return [
        'code' => $schedule->code, 'name_en' => $schedule->name_en, 'name_am' => $schedule->name_am, 'days' => $schedule->days,
        'hours' => $schedule->hours, 'is_default' => $schedule->is_default, 'counts_statutory_deadlines' => $schedule->counts_statutory_deadlines,
        'is_active' => $schedule->is_active, ...$overrides,
    ];
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-16 09:00:00', 'Africa/Addis_Ababa'));
    $type = OrganizationType::query()->create(['code' => 'WH-TYPE', 'name_en' => 'Bureau']);
    $this->health = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'WH-HEALTH', 'name_en' => 'Health Bureau', 'status' => 'active']);
    $this->finance = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'WH-FIN', 'name_en' => 'Finance Bureau', 'status' => 'active']);
    $this->ward = OrganizationUnit::query()->create(['organization_id' => $this->health->id, 'code' => 'WH-WARD', 'name_en' => 'Emergency Ward', 'unit_type' => 'directorate', 'status' => 'active']);
    $this->treasury = OrganizationUnit::query()->create(['organization_id' => $this->finance->id, 'code' => 'WH-TR', 'name_en' => 'Treasury', 'unit_type' => 'directorate', 'status' => 'active']);
    $nursePosition = Position::query()->create(['organization_id' => $this->health->id, 'organization_unit_id' => $this->ward->id, 'job_position_code' => 'WH-P1', 'title_en' => 'Nurse', 'is_active' => true]);
    $accountantPosition = Position::query()->create(['organization_id' => $this->finance->id, 'organization_unit_id' => $this->treasury->id, 'job_position_code' => 'WH-P2', 'title_en' => 'Accountant', 'is_active' => true]);
    $this->nurse = whEmployee('WH-N', $this->health, $this->ward, $nursePosition);
    $this->accountant = whEmployee('WH-A', $this->finance, $this->treasury, $accountantPosition);

    $this->catalog = whUser('WH Catalog Manager', ['work_weeks.view', 'work_weeks.manage']);

    whSchedule('mon_fri_sat_half')->update(['hours' => ['1' => WH_FULL, '2' => WH_FULL, '3' => WH_FULL, '4' => WH_FULL, '5' => WH_FULL, '6' => WH_HALF]]);
    app(WorkWeekAssignmentService::class)->assign([
        'subject_type' => WorkWeekAssignment::SUBJECT_ORGANIZATION, 'subject_id' => $this->health->id,
        'work_week_schedule_id' => whSchedule('mon_fri_sat_half')->id, 'effective_from' => '2026-11-01',
    ], $this->catalog);
    app(WorkWeekResolver::class)->forget();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('counts the working time of a day and a week from the hours of the work week', function (): void {
    $week = whSchedule('mon_fri_sat_half');

    expect($week->hasHours())->toBeTrue()
        ->and($week->minutesOn(1))->toBe(480)
        ->and($week->minutesOn(6))->toBe(240)
        ->and($week->minutesOn(7))->toBe(0)
        ->and($week->weeklyMinutes())->toBe(2640)
        // 11:30 to 14:30 on a full day: an hour before the midday break and an hour after it.
        ->and($week->minutesWithin(1, '11:30', '14:30'))->toBe(120)
        // A week without hours counts nothing in hours.
        ->and(whSchedule('mon_fri')->hasHours())->toBeFalse()
        ->and(whSchedule('mon_fri')->minutesOn(1))->toBeNull()
        ->and(whSchedule('mon_fri')->weeklyMinutes())->toBeNull();
});

it('gives each employee the hours of the work week they follow', function (): void {
    $week = app(EmployeeWorkWeek::class);
    $nurse = (string) $this->nurse->id;
    $accountant = (string) $this->accountant->id;

    // Monday 9 and Saturday 14 November 2026.
    expect($week->dayMinutes($nurse, '2026-11-09'))->toBe(480)
        ->and($week->daySegments($nurse, '2026-11-09'))->toBe(WH_FULL)
        ->and($week->dayMinutes($nurse, '2026-11-14'))->toBe(240)
        ->and($week->dayMinutes($nurse, '2026-11-15'))->toBe(0)
        // The default week has no hours: null, not zero.
        ->and($week->dayMinutes($accountant, '2026-11-09'))->toBeNull()
        ->and($week->daySegments($accountant, '2026-11-09'))->toBe([]);

});

it('counts no working time on a public holiday, whatever the week says', function (): void {
    PublicHoliday::query()->create(['name_en' => 'Holiday', 'holiday_date' => '2026-11-09', 'is_active' => true]);
    $nurse = (string) $this->nurse->id;

    expect(app(EmployeeWorkWeek::class)->dayMinutes($nurse, '2026-11-09'))->toBe(0)
        ->and(app(EmployeeWorkWeek::class)->daySegments($nurse, '2026-11-09'))->toBe([])
        ->and(app(WorkWeekResolver::class)->isWithinOrganizationHours((string) $this->health->id, Carbon::parse('2026-11-09 10:00')))->toBeFalse()
        ->and(app(EmployeeWorkWeek::class)->dayMinutes($nurse, '2026-11-10'))->toBe(480);
});

it('saves working hours on a work week in use, and records the change', function (): void {
    $week = whSchedule('mon_fri_sat_half');
    $shorterFriday = [['08:30', '11:30'], ['13:30', '17:30']];

    $this->actingAs($this->catalog)
        ->patch(route('work-weeks.schedules.update', $week), whForm($week, ['hours' => array_replace($week->hours, ['5' => $shorterFriday])]))
        ->assertSessionHasNoErrors()->assertRedirect(route('work-weeks.index'));

    expect($week->refresh()->minutesOn(5))->toBe(420)
        ->and($week->weeklyMinutes())->toBe(2580)
        // The days of a week in use are still locked; the hours are not.
        ->and($week->days['6'])->toBe('half');

    $audit = AuditLog::query()->where('event_type', 'work_week_schedule_updated')->latest('id')->firstOrFail();
    expect($audit->new_values['hours']['5'])->toBe($shorterFriday)
        ->and($audit->old_values['hours']['5'])->toBe(WH_FULL);

    // Removing the hours altogether is allowed: the week then counts days only.
    $this->actingAs($this->catalog)->patch(route('work-weeks.schedules.update', $week), whForm($week->refresh(), ['hours' => null]))->assertSessionHasNoErrors();
    expect($week->refresh()->hasHours())->toBeFalse();
});

it('refuses hours that do not make a working day', function (): void {
    $week = whSchedule('mon_fri_sat_half');
    $save = fn (array $hours) => $this->actingAs($this->catalog)->patch(route('work-weeks.schedules.update', $week), whForm($week, ['hours' => $hours]));

    // Hours for some working days only.
    $save(['1' => WH_FULL])->assertSessionHasErrors('hours.2');
    // An end that is not after its start.
    $save(array_replace($week->hours, ['1' => [['12:30', '08:30']]]))->assertSessionHasErrors('hours.1');
    // An afternoon that starts before the morning ends.
    $save(array_replace($week->hours, ['1' => [['08:30', '13:00'], ['12:30', '17:30']]]))->assertSessionHasErrors('hours.1');
    // A half day with two periods.
    $save(array_replace($week->hours, ['6' => WH_FULL]))->assertSessionHasErrors('hours.6');
    // Not a clock time.
    $save(array_replace($week->hours, ['1' => [['8.30', '12:30']]]))->assertSessionHasErrors();

    expect($week->refresh()->weeklyMinutes())->toBe(2640);
});

it('lets one work week count the statutory deadlines', function (): void {
    $deadlines = app(StatutoryDeadlineService::class);
    expect($deadlines->workWeekDays())->toBe([1, 2, 3, 4, 5]);

    $week = whSchedule('mon_fri_sat_half');
    $this->actingAs($this->catalog)->patch(route('work-weeks.schedules.update', $week), whForm($week, ['counts_statutory_deadlines' => true]))->assertSessionHasNoErrors();
    app(WorkWeekResolver::class)->forget();
    expect($deadlines->workWeekDays())->toBe([1, 2, 3, 4, 5, 6]);

    // Marking another week moves the mark: only one week counts the deadlines.
    $sevenDays = whSchedule('mon_sun');
    $this->actingAs($this->catalog)->patch(route('work-weeks.schedules.update', $sevenDays), whForm($sevenDays, ['counts_statutory_deadlines' => true]))->assertSessionHasNoErrors();
    app(WorkWeekResolver::class)->forget();
    expect(WorkWeekSchedule::query()->where('counts_statutory_deadlines', true)->pluck('code')->all())->toBe(['mon_sun'])
        ->and($deadlines->workWeekDays())->toBe([1, 2, 3, 4, 5, 6, 7]);
});

it('takes reception appointments inside the working hours of the institution only', function (): void {
    $resolver = app(WorkWeekResolver::class);
    $health = (string) $this->health->id;

    expect($resolver->isWithinOrganizationHours($health, Carbon::parse('2026-11-09 10:00')))->toBeTrue()
        // The midday break, the evening, and Saturday afternoon are outside.
        ->and($resolver->isWithinOrganizationHours($health, Carbon::parse('2026-11-09 13:00')))->toBeFalse()
        ->and($resolver->isWithinOrganizationHours($health, Carbon::parse('2026-11-09 18:00')))->toBeFalse()
        ->and($resolver->isWithinOrganizationHours($health, Carbon::parse('2026-11-14 10:00')))->toBeTrue()
        ->and($resolver->isWithinOrganizationHours($health, Carbon::parse('2026-11-14 14:00')))->toBeFalse()
        // No hours entered for the week the Finance Bureau follows: only the day can be checked.
        ->and($resolver->isWithinOrganizationHours((string) $this->finance->id, Carbon::parse('2026-11-09 22:00')))->toBeNull()
        ->and($resolver->organizationClosingTime($health, Carbon::parse('2026-11-14')))->toBe('12:30')
        ->and($resolver->organizationClosingTime($health, Carbon::parse('2026-11-15')))->toBeNull();
});

it('knows when the first working day ends, for the end-of-day jobs', function (): void {
    $resolver = app(WorkWeekResolver::class);

    // Monday: the Health Bureau's week ends at 17:30; the default week has no hours.
    expect(collect($resolver->closingTimesOn(Carbon::parse('2026-11-09')))->sort()->values()->all())->toBe([null, '17:30'])
        // Saturday: only the Health Bureau works, until 12:30.
        ->and($resolver->closingTimesOn(Carbon::parse('2026-11-14')))->toBe(['12:30'])
        // Sunday: nobody works.
        ->and($resolver->closingTimesOn(Carbon::parse('2026-11-15')))->toBe([]);
});

it('counts the working days and the working time of a year', function (): void {
    $calculator = app(WorkingYearCalculator::class);
    PublicHoliday::query()->create(['name_en' => 'Test Holiday', 'name_am' => 'የሙከራ በዓል', 'holiday_date' => '2026-11-10', 'is_active' => true]);
    app(PublicHolidayCalendar::class)->clearCache();

    // Monday 9 to Sunday 15 November 2026, Tuesday a holiday.
    $week = $calculator->days(Carbon::parse('2026-11-09'), Carbon::parse('2026-11-15'), (string) $this->health->id);
    $totals = $calculator->totals($week);

    expect(array_column($week, 'kind'))->toBe(['full', 'holiday', 'full', 'full', 'full', 'half', 'rest'])
        ->and($week[1]['holiday_en'])->toBe('Test Holiday')
        ->and($totals['full_days'])->toBe(4)
        ->and($totals['half_days'])->toBe(1)
        ->and($totals['working_days'])->toBe(4.5)
        ->and($totals['holidays_on_working_days'])->toBe(1)
        ->and($totals['rest_days'])->toBe(1)
        // Four full days of eight hours and a Saturday morning of four.
        ->and($totals['working_minutes'])->toBe(4 * 480 + 240);

    // The default week has no hours: the days are counted, the time is unknown.
    $default = $calculator->totals($calculator->days(Carbon::parse('2026-11-09'), Carbon::parse('2026-11-15')));
    expect($default['working_days'])->toBe(4.0)->and($default['working_minutes'])->toBeNull();
});

it('shows the year calendar to those who may see the work weeks or the holidays', function (): void {
    UserOrganizationScope::query()->create(['user_id' => $this->catalog->id, 'organization_id' => $this->health->id, 'scope_type' => 'self', 'is_active' => true]);
    app(OrganizationScopeService::class)->clearCache();

    $this->actingAs($this->catalog)->get(route('working-days.calendar', ['organization_id' => $this->health->id, 'year' => 2026]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('WorkingDays/Calendar')
            ->where('workingDaysOrganizationId', (string) $this->health->id)
            ->where('workingDaysSchedule.source', 'organization')
            ->where('workingDaysSchedule.weekly_minutes', 2640)
            ->has('workingDaysMonths')
            ->has('workingDaysTotals.working_days')
            ->etc());

    // In Amharic the year is the Ethiopian year: thirteen months, Pagume last.
    $this->actingAs($this->catalog)->withSession(['locale' => 'am'])->get(route('working-days.calendar', ['organization_id' => $this->health->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('workingDaysCalendarSystem', 'ethiopian')
            ->where('workingDaysYear', 2019)
            ->has('workingDaysMonths', 13)
            ->where('workingDaysMonths.0.days.0.date', '2026-09-11')
            ->where('workingDaysMonths.12.name_en', 'Pagume')
            ->etc());

    $holidaysOnly = whUser('WH Holiday Keeper', ['public_holidays.viewAny']);
    $this->actingAs($holidaysOnly)->get(route('working-days.calendar'))->assertOk();

    $nobody = whUser('WH Nobody', ['employees.view']);
    $this->actingAs($nobody)->get(route('working-days.calendar'))->assertForbidden();
});

it('opens the Working Days pages as tabs inside System Settings', function (): void {
    $admin = whUser('WH System Admin', ['system-settings.view', 'work_weeks.view', 'work_weeks.manage', 'public_holidays.viewAny']);
    $this->actingAs($admin)->get(route('system-settings.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('SystemSettings/Index')
            ->where('can.workWeeks', true)
            ->where('can.publicHolidays', true)
            ->etc());

    // A tab of Working Days is a page of its own: its address in System Settings leads to it.
    $this->actingAs($admin)->get(route('system-settings.index', ['tab' => 'work_weeks']))->assertRedirect(route('work-weeks.index'));
    $this->actingAs($admin)->get(route('system-settings.index', ['tab' => 'public_holidays']))->assertRedirect(route('cafeteria.holidays.index'));
    $this->actingAs($admin)->get(route('system-settings.index', ['tab' => 'working_days_calendar']))->assertRedirect(route('working-days.calendar'));

    // Each page carries the System Settings frame: the sections this person may open and the tabs, never a setting value.
    foreach (['working-days.calendar', 'work-weeks.index', 'work-weeks.schedules.create', 'cafeteria.holidays.index'] as $name) {
        $this->actingAs($admin)->get(route($name))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('settingsShell.can.workWeeks', true)
                ->where('settingsShell.can.publicHolidays', true)
                ->where('settingsShell.sections', fn ($sections) => collect($sections)->contains('general') && collect($sections)->contains('security'))
                ->missing('settingGroups')
                ->etc());
    }

    // Someone who keeps the work weeks but not the settings lands on the Working Days tabs and gets no setting section.
    $this->actingAs($this->catalog)->get(route('system-settings.index'))->assertRedirect(route('working-days.calendar'));
    $this->actingAs($this->catalog)->get(route('work-weeks.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('settingsShell.sections', [])
            ->where('settingsShell.channelsOff', [])
            ->where('settingsShell.can.workWeeks', true)
            ->where('settingsShell.can.publicHolidays', false)
            ->etc());
    $this->actingAs($this->catalog)->patch(route('system-settings.general.update'), ['system_name' => 'Changed'])->assertForbidden();

    // Someone with neither is still refused.
    $this->actingAs(whUser('WH Outsider', ['employees.view']))->get(route('system-settings.index'))->assertForbidden();

    // Someone who only keeps the settings sees no Working Days tab.
    $settingsOnly = whUser('WH Settings Keeper', ['system-settings.view']);
    $this->actingAs($settingsOnly)->get(route('system-settings.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('can.workWeeks', false)->where('can.publicHolidays', false)->etc());
});
