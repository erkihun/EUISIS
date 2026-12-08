<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Services\Dashboard\DashboardDataService;
use App\Services\Dashboard\DashboardWorkDaysService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| The dashboard's Working days tab: leave and attendance
|--------------------------------------------------------------------------
|
| Two institutions, Health and Education. "Today" is Tuesday 2026-12-08,
| 10:00 in Addis Ababa; the dashboard period is the 30 days up to today.
*/

function wdScope(array $overrides = []): array
{
    return [
        'global_access' => true,
        'provider_only' => false,
        'organization_ids' => [],
        'date_from' => CarbonImmutable::parse('2026-11-09')->startOfDay(),
        'date_to' => CarbonImmutable::parse('2026-12-08')->endOfDay(),
        'top_limit' => 10,
        ...$overrides,
    ];
}

function wdEmployee(string $number): Employee
{
    return Employee::query()->create([
        'employee_number' => $number, 'first_name' => $number, 'last_name' => 'Employee', 'full_name' => "{$number} ሠራተኛ", 'name_en' => "{$number} Employee",
        'email' => strtolower($number).'@wd.test', 'status' => 'active', 'gender' => 'female', 'service_start_date' => '2018-01-01',
    ]);
}

/** @param array<string, mixed> $overrides */
function wdLeave(Employee $employee, Organization $org, string $status, string $from, string $to, array $overrides = []): void
{
    DB::table('leave_requests')->insert([
        'id' => (string) Str::uuid(),
        'reference_number' => 'WD-'.Str::upper(Str::random(10)),
        'employee_id' => $employee->id,
        'organization_id' => $org->id,
        'leave_type_id' => DB::table('leave_types')->where('code', 'annual')->value('id'),
        'budget_year' => 2019,
        'starts_on' => $from,
        'ends_on' => $to,
        'days_counted' => 1,
        'status' => $status,
        'created_at' => '2026-12-01 08:00:00',
        'updated_at' => '2026-12-01 08:00:00',
        ...$overrides,
    ]);
}

function wdDay(Employee $employee, Organization $org, string $date, string $status): void
{
    DB::table('attendance_days')->insert([
        'id' => (string) Str::uuid(),
        'employee_id' => $employee->id,
        'organization_id' => $org->id,
        'work_date' => $date,
        'status' => $status,
        'computed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** @param list<string> $permissions */
function wdUser(array $permissions): User
{
    $role = Role::findOrCreate('WD '.Str::random(6), 'web');
    foreach ($permissions as $permission) {
        $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole($role);
    $user->forgetCachedPermissions();

    return $user->fresh();
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00', 'Africa/Addis_Ababa'));

    $type = OrganizationType::query()->create(['code' => 'WD-TYPE', 'name_en' => 'Bureau']);
    $this->health = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'WD-HB', 'name_en' => 'Health Bureau', 'name_am' => 'ጤና ቢሮ', 'status' => 'active']);
    $this->education = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'WD-EB', 'name_en' => 'Education Bureau', 'name_am' => 'ትምህርት ቢሮ', 'status' => 'active']);

    $this->a = wdEmployee('WD-A');
    $this->b = wdEmployee('WD-B');
    $this->c = wdEmployee('WD-C');

    // Health: A is on approved leave today; B waits for a decision since 2026-11-20
    // (over seven days) and has a rejected request. Education: C is on leave today
    // and has one request made before the period.
    wdLeave($this->a, $this->health, 'approved', '2026-12-07', '2026-12-09');
    wdLeave($this->b, $this->health, 'pending_supervisor', '2026-12-15', '2026-12-16', ['created_at' => '2026-11-20 08:00:00']);
    wdLeave($this->b, $this->health, 'rejected', '2026-12-20', '2026-12-21');
    wdLeave($this->c, $this->education, 'approved', '2026-12-08', '2026-12-08');
    wdLeave($this->c, $this->education, 'pending_hr', '2026-12-22', '2026-12-23', ['created_at' => '2026-10-01 08:00:00']);

    // Health today: A on time, B late. Earlier in the period: A absent once,
    // B with no check-out once, and a rest day that is no verdict at all.
    wdDay($this->a, $this->health, '2026-12-08', 'present');
    wdDay($this->b, $this->health, '2026-12-08', 'late');
    wdDay($this->a, $this->health, '2026-12-04', 'absent');
    wdDay($this->b, $this->health, '2026-12-04', 'incomplete');
    wdDay($this->a, $this->health, '2026-12-06', 'day_off');
    // Education: C absent yesterday, and once before the period.
    wdDay($this->c, $this->education, '2026-12-07', 'absent');
    wdDay($this->c, $this->education, '2026-10-05', 'absent');
});

test('the leave tiles count who is away today and what still waits for a decision', function (): void {
    $cards = app(DashboardWorkDaysService::class)->cards(wdScope(), ['leave' => true, 'attendance' => false]);

    expect($cards)->toHaveKey('leave')->not->toHaveKey('attendance')
        ->and($cards['leave'])->toBe([
            'onLeaveToday' => 2,
            'awaitingDecision' => 2,
            'waitingLong' => 2,
            'requestsInPeriod' => 4,
        ]);
});

test('a leave that was ended early no longer counts as on leave today', function (): void {
    DB::table('leave_requests')->where('employee_id', $this->a->id)->where('status', 'approved')->update(['ended_early_on' => '2026-12-07']);

    $cards = app(DashboardWorkDaysService::class)->cards(wdScope(), ['leave' => true]);

    expect($cards['leave']['onLeaveToday'])->toBe(1);
});

test('the attendance tiles read today and the selected period', function (): void {
    $cards = app(DashboardWorkDaysService::class)->cards(wdScope(), ['leave' => false, 'attendance' => true]);

    expect($cards)->not->toHaveKey('leave')
        ->and($cards['attendance'])->toBe([
            'attendedToday' => 2,
            'lateToday' => 1,
            'absentDays' => 2,
            'incompleteDays' => 1,
        ]);
});

test('the figures stay inside the viewer\'s institutions', function (): void {
    $scope = wdScope(['global_access' => false, 'organization_ids' => [$this->education->id]]);
    $service = app(DashboardWorkDaysService::class);
    $cards = $service->cards($scope, ['leave' => true, 'attendance' => true]);

    expect($cards['leave'])->toBe(['onLeaveToday' => 1, 'awaitingDecision' => 1, 'waitingLong' => 1, 'requestsInPeriod' => 1])
        ->and($cards['attendance'])->toBe(['attendedToday' => 0, 'lateToday' => 0, 'absentDays' => 1, 'incompleteDays' => 0])
        ->and($service->charts($scope, ['leave' => true, 'attendance' => true])['attendanceByStatus'])->toBe([['key' => 'absent', 'value' => 1]]);
});

test('a viewer with no institution and a provider account see no personnel figures', function (array $overrides): void {
    $cards = app(DashboardWorkDaysService::class)->cards(wdScope($overrides), ['leave' => true, 'attendance' => true]);

    expect(array_sum($cards['leave']))->toBe(0)
        ->and(array_sum($cards['attendance']))->toBe(0);
})->with([
    'no institution' => [['global_access' => false, 'organization_ids' => []]],
    'provider account' => [['provider_only' => true]],
]);

test('the charts follow the procedure order, name the leave type in both languages and leave rest days out', function (): void {
    $charts = app(DashboardWorkDaysService::class)->charts(wdScope(), ['leave' => true, 'attendance' => true]);
    $annual = DB::table('leave_types')->where('code', 'annual')->first(['name_en', 'name_am']);

    expect($charts['leaveRequestsByStatus'])->toBe([
        ['key' => 'pending_supervisor', 'value' => 1],
        ['key' => 'approved', 'value' => 2],
        ['key' => 'rejected', 'value' => 1],
    ])
        ->and($charts['leaveRequestsByType'])->toBe([['key' => $annual->name_en, 'value' => 4, 'key_am' => $annual->name_am]])
        ->and($charts['attendanceByStatus'])->toBe([
            ['key' => 'present', 'value' => 1],
            ['key' => 'late', 'value' => 1],
            ['key' => 'incomplete', 'value' => 1],
            ['key' => 'absent', 'value' => 2],
        ]);
});

test('a section the viewer may not see is not computed', function (): void {
    $service = app(DashboardWorkDaysService::class);

    expect($service->cards(wdScope(), ['leave' => false, 'attendance' => false]))->toBe([])
        ->and($service->charts(wdScope(), ['leave' => false, 'attendance' => false]))->toBe([
            'leaveRequestsByStatus' => [],
            'leaveRequestsByType' => [],
            'attendanceByStatus' => [],
        ]);
});

test('only the institution-wide grants open the working days sections', function (): void {
    $permissions = app(DashboardDataService::class);

    $own = $permissions->sectionPermissions(wdUser(['leave.view_own', 'leave.view_team', 'attendance.view_own', 'attendance.view_team']));
    $wide = $permissions->sectionPermissions(wdUser(['leave.view_org', 'attendance.reports.view']));

    expect($own['leave'])->toBeFalse()->and($own['attendance'])->toBeFalse()
        ->and($wide['leave'])->toBeTrue()->and($wide['attendance'])->toBeTrue();
});

test('a switched-off module has no section on the dashboard', function (): void {
    config(['features.leave' => false, 'features.attendance' => false]);

    $can = app(DashboardDataService::class)->sectionPermissions(wdUser(['leave.view_org', 'attendance.view_org']));

    expect($can['leave'])->toBeFalse()->and($can['attendance'])->toBeFalse();
});

test('the dashboard page carries the working days figures for a viewer who holds the grants', function (): void {
    // An HR officer of Health: one role, scoped to that institution.
    $user = wdUser(['dashboard.view', 'leave.view_org', 'attendance.view_org']);
    UserOrganizationScope::query()->create(['user_id' => $user->id, 'organization_id' => $this->health->id, 'scope_type' => 'self', 'is_active' => true]);

    $props = $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk()->viewData('page')['props'];

    expect($props['can']['leave'])->toBeTrue()
        ->and($props['can']['attendance'])->toBeTrue()
        ->and($props['cards']['leave']['onLeaveToday'])->toBe(1)
        ->and($props['cards']['attendance']['attendedToday'])->toBe(2)
        ->and($props['charts'])->toHaveKeys(['leaveRequestsByStatus', 'leaveRequestsByType', 'attendanceByStatus']);
});
