<?php

declare(strict_types=1);

use App\Backbone\Contracts\EmployeeWorkWeek;
use App\Contracts\EmployeeLeaveProvider;
use App\Contracts\EmployeePartDayLeave;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Services\OrganizationScope\OrganizationScopeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Attendance\Application\Services\AttendanceDayCalculator;
use Modules\Attendance\Application\Services\AttendanceSettings;
use Modules\Attendance\Contracts\Data\AttendanceRoles;
use Modules\Attendance\Contracts\Data\AttendanceStatus;
use Modules\Attendance\Contracts\EmployeeAttendance;
use Modules\Attendance\Domain\Models\AttendanceCorrection;
use Modules\Attendance\Domain\Models\AttendanceDay;
use Modules\Attendance\Domain\Models\AttendanceDevice;
use Modules\Attendance\Domain\Models\AttendancePunch;
use Modules\Attendance\Domain\Models\AttendanceSetting;
use Modules\DailyWork\Contracts\DailyWorkReviewers;
use Modules\DailyWork\Contracts\Data\DailyActivityCoverage;
use Modules\DailyWork\Contracts\Data\ManagerResolution;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Contracts\Data\NfcScanResolution;
use Modules\IdCards\Contracts\NfcCardScans;
use Modules\IdCards\Domain\Models\IdCard;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Attendance (ADR 0062, Modules/Attendance/README.md)
|--------------------------------------------------------------------------
|
| Two institutions: Health takes attendance from 2026-12-01, Education does
| not. Employees A and B serve Health, C serves Education. "Today" is
| Tuesday 2026-12-08, 10:00 in Addis Ababa. The work week is Monday to
| Friday, 08:30–12:30 and 13:30–17:30 (480 minutes).
*/

/** @param array<int, string> $permissions */
function attUser(string $role, array $permissions, ?Organization $scope, ?string $employeeId = null): User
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

function attEmployee(string $number, Organization $org): Employee
{
    $employee = Employee::query()->create([
        'employee_number' => $number, 'first_name' => $number, 'last_name' => 'Employee', 'full_name' => "{$number} ሠራተኛ", 'name_en' => "{$number} Employee",
        'email' => strtolower($number).'@att.test', 'status' => 'active', 'gender' => 'female', 'service_start_date' => '2018-01-01',
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $org->id, 'organization_unit_id' => test()->units[$org->id],
        'assignment_status' => 'active', 'effective_from' => '2020-01-01', 'is_current' => true,
    ]);
    $employee->forceFill(['current_assignment_id' => $assignment->id])->save();

    return $employee->fresh();
}

/** Addis Ababa clock time on a date, as the UTC instant a device would send. */
function attAt(string $date, string $time): string
{
    return CarbonImmutable::parse("{$date} {$time}", 'Africa/Addis_Ababa')->toIso8601String();
}

function attDevice(Organization $org, array $methods = ['fingerprint', 'face', 'card']): array
{
    $plain = AttendanceDevice::CREDENTIAL_PREFIX.Str::random(48);
    $device = new AttendanceDevice(['organization_id' => $org->id, 'device_code' => 'ATD-'.Str::upper(Str::random(6)), 'name' => 'Gate', 'methods' => $methods]);
    $device->forceFill(['status' => AttendanceDevice::STATUS_ACTIVE, 'credential_hash' => AttendanceDevice::hashCredential($plain), 'credential_prefix' => substr($plain, 0, 12)])->save();

    return [$device, $plain];
}

function attPost(string $token, array $punches): TestResponse
{
    return test()->withToken($token)->postJson(route('api.attendance.punches.store'), ['punches' => $punches]);
}

function attPunch(Employee $employee, string $date, string $time, string $source = 'device'): AttendancePunch
{
    return AttendancePunch::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $employee->currentAssignment->organization_id, 'source' => $source,
        'method' => 'fingerprint', 'punched_at' => attAt($date, $time), 'work_date' => $date, 'received_at' => now(),
    ]);
}

function attDay(Employee $employee, string $date): ?AttendanceDay
{
    app(AttendanceDayCalculator::class)->compute([$employee->id], $date);

    return AttendanceDay::query()->where('employee_id', $employee->id)->whereDate('work_date', $date)->first();
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00', 'Africa/Addis_Ababa'));

    $type = OrganizationType::query()->create(['code' => 'ATT-TYPE', 'name_en' => 'Bureau']);
    $this->health = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'ATT-HB', 'name_en' => 'Health Bureau', 'name_am' => 'ጤና ቢሮ', 'status' => 'active']);
    $this->education = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'ATT-EB', 'name_en' => 'Education Bureau', 'name_am' => 'ትምህርት ቢሮ', 'status' => 'active']);
    $this->units = [];
    foreach ([$this->health, $this->education] as $org) {
        $this->units[$org->id] = OrganizationUnit::query()->create(['organization_id' => $org->id, 'code' => $org->code.'-HR', 'name_en' => 'HR', 'unit_type' => 'directorate', 'status' => 'active'])->id;
    }

    $this->employeeA = attEmployee('ATT-A', $this->health);
    $this->employeeB = attEmployee('ATT-B', $this->health);
    $this->employeeC = attEmployee('ATT-C', $this->education);

    AttendanceSetting::query()->create(['scope_key' => $this->health->id, 'organization_id' => $this->health->id, 'enabled' => true, 'starts_on' => '2026-12-01', 'late_grace_minutes' => 10, 'early_grace_minutes' => 5]);

    // Monday to Friday, two periods a day; weekends off.
    app()->instance(EmployeeWorkWeek::class, new class implements EmployeeWorkWeek
    {
        public function dayWeight(string $employeeId, string $date): float
        {
            return CarbonImmutable::parse($date)->isWeekend() ? 0.0 : 1.0;
        }

        public function dayMinutes(string $employeeId, string $date): ?int
        {
            return CarbonImmutable::parse($date)->isWeekend() ? 0 : 480;
        }

        public function daySegments(string $employeeId, string $date): array
        {
            return CarbonImmutable::parse($date)->isWeekend() ? [] : [['08:30', '12:30'], ['13:30', '17:30']];
        }
    });

    $this->employeeUserA = attUser('ATT Employee', AttendanceRoles::EMPLOYEE_PERMISSIONS, $this->health, $this->employeeA->id);
    $this->hrHealth = attUser('ATT HR', AttendanceRoles::HR_PERMISSIONS, $this->health);
    $this->hrEducation = attUser('ATT HR Education', AttendanceRoles::HR_PERMISSIONS, $this->education);
    $this->adminHealth = attUser('ATT Org Admin', AttendanceRoles::ORGANIZATIONAL_ADMIN_PERMISSIONS, $this->health);
    // City-wide: the City Admin role is not confined to one institution.
    $this->cityAdmin = attUser('City Admin', [...AttendanceRoles::ORGANIZATIONAL_ADMIN_PERMISSIONS, 'attendance.settings.manage'], null);

    app(OrganizationScopeService::class)->clearCache();
});

// ── The device API ──────────────────────────────────────────────────────────

test('a device without a valid key is refused', function (): void {
    $this->postJson(route('api.attendance.punches.store'), ['punches' => []])->assertUnauthorized()->assertJson(['error_code' => 'device_unauthorized']);
    $this->withToken('adev_not-a-real-key')->getJson(route('api.attendance.device'))->assertUnauthorized();
});

test('a device posts check-ins by employee number; a batch sent twice is stored once', function (): void {
    [, $token] = attDevice($this->health);
    $batch = [
        ['event_id' => 'e1', 'method' => 'fingerprint', 'employee_number' => 'ATT-A', 'punched_at' => attAt('2026-12-08', '08:25'), 'direction' => 'in'],
        ['event_id' => 'e2', 'method' => 'face', 'employee_number' => 'ATT-B', 'punched_at' => attAt('2026-12-08', '08:55')],
        ['event_id' => 'e3', 'method' => 'fingerprint', 'employee_number' => 'NOBODY', 'punched_at' => attAt('2026-12-08', '08:30')],
        ['event_id' => 'e4', 'method' => 'fingerprint', 'employee_number' => 'ATT-A', 'punched_at' => attAt('2026-12-08', '11:00')],
        ['event_id' => 'e5', 'method' => 'fingerprint', 'employee_number' => 'ATT-A', 'punched_at' => '2026-10-01T08:00:00+03:00'],
    ];

    attPost($token, $batch)->assertOk()->assertJson(['accepted' => 2, 'duplicates' => 0, 'rejected' => 3])
        ->assertJsonPath('results.2.reason', 'employee_not_found')
        ->assertJsonPath('results.3.reason', 'clock_ahead')
        ->assertJsonPath('results.4.reason', 'too_old');
    attPost($token, $batch)->assertOk()->assertJson(['accepted' => 0, 'duplicates' => 2]);

    expect(AttendancePunch::query()->count())->toBe(2);
    // Today is calculated as the check-ins arrive.
    $a = AttendanceDay::query()->where('employee_id', $this->employeeA->id)->first();
    $b = AttendanceDay::query()->where('employee_id', $this->employeeB->id)->first();
    expect($a->status)->toBe(AttendanceStatus::Present)
        ->and($b->status)->toBe(AttendanceStatus::Late)
        ->and($b->late_minutes)->toBe(25);
});

test('a device accepts only the methods it was registered for', function (): void {
    [, $token] = attDevice($this->health, ['card']);
    attPost($token, [['event_id' => 'x1', 'method' => 'fingerprint', 'employee_number' => 'ATT-A', 'punched_at' => attAt('2026-12-08', '08:00')]])
        ->assertOk()->assertJsonPath('results.0.reason', 'method_not_allowed');
});

test('a card check-in is resolved through the ID card module; only a valid card counts', function (): void {
    [, $token] = attDevice($this->health);
    $card = IdCard::query()->create(['employee_id' => $this->employeeA->id, 'card_number' => 'ATT-CARD-1', 'status' => CardStatus::Active->value, 'is_current' => true, 'issued_at' => now()->subMonth(), 'expires_at' => now()->addYear()]);
    $card->forceFill(['public_card_uuid' => (string) Str::uuid()])->save();
    $reference = 'nfc_'.str_repeat('a', 64);
    $this->mock(NfcCardScans::class, fn ($mock) => $mock->shouldReceive('resolveForAttendedScan')->with($reference)->andReturn(new NfcScanResolution($card->id, $card->public_card_uuid, null)));

    attPost($token, [['event_id' => 'c1', 'method' => 'card', 'card' => $reference, 'punched_at' => attAt('2026-12-08', '08:20')]])
        ->assertOk()->assertJson(['accepted' => 1]);
    expect(AttendancePunch::query()->first()->employee_id)->toBe($this->employeeA->id);

    $card->forceFill(['status' => CardStatus::Lost->value])->save();
    attPost($token, [['event_id' => 'c2', 'method' => 'card', 'card' => $reference, 'punched_at' => attAt('2026-12-08', '09:20')]])
        ->assertOk()->assertJsonPath('results.0.reason', 'card_not_valid');
    attPost($token, [['event_id' => 'c3', 'method' => 'card', 'card' => 'not-a-reference', 'punched_at' => attAt('2026-12-08', '09:20')]])
        ->assertOk()->assertJsonPath('results.0.reason', 'card_not_found');
});

test('a QR check-in reads the QR code printed on the ID card; only a valid, current card counts', function (): void {
    [, $token] = attDevice($this->health, ['qr']);
    $card = IdCard::query()->create(['employee_id' => $this->employeeA->id, 'card_number' => 'ATT-QR-1', 'status' => CardStatus::Active->value, 'is_current' => true, 'issued_at' => now()->subMonth(), 'expires_at' => now()->addYear()]);
    $card->forceFill(['public_card_uuid' => (string) Str::uuid()])->save();

    // The printed QR names the card by its public card UUID; no mock: the backbone parses it.
    attPost($token, [['event_id' => 'q1', 'method' => 'qr', 'qr' => $card->public_card_uuid, 'punched_at' => attAt('2026-12-08', '08:20')]])
        ->assertOk()->assertJson(['accepted' => 1])
        // Named back for the kiosk screen.
        ->assertJsonPath('results.0.employee.employee_number', 'ATT-A');
    expect(AttendancePunch::query()->firstOrFail())->employee_id->toBe($this->employeeA->id)->method->toBe('qr');

    // A QR value is required, an unknown one names no card, and a reader for QR only refuses other methods.
    attPost($token, [['event_id' => 'q2', 'method' => 'qr', 'punched_at' => attAt('2026-12-08', '09:00')]])->assertUnprocessable();
    attPost($token, [['event_id' => 'q3', 'method' => 'qr', 'qr' => (string) Str::uuid(), 'punched_at' => attAt('2026-12-08', '09:00')]])
        ->assertOk()->assertJsonPath('results.0.reason', 'card_not_found');
    attPost($token, [['event_id' => 'q4', 'method' => 'fingerprint', 'employee_number' => 'ATT-A', 'punched_at' => attAt('2026-12-08', '09:00')]])
        ->assertOk()->assertJsonPath('results.0.reason', 'method_not_allowed');

    // A replaced or lost card no longer checks anyone in.
    $card->forceFill(['is_current' => false])->save();
    attPost($token, [['event_id' => 'q5', 'method' => 'qr', 'qr' => $card->public_card_uuid, 'punched_at' => attAt('2026-12-08', '09:10')]])
        ->assertOk()->assertJsonPath('results.0.reason', 'card_not_valid');
    $card->forceFill(['is_current' => true, 'status' => CardStatus::Lost->value])->save();
    attPost($token, [['event_id' => 'q6', 'method' => 'qr', 'qr' => $card->public_card_uuid, 'punched_at' => attAt('2026-12-08', '09:20')]])
        ->assertOk()->assertJsonPath('results.0.reason', 'card_not_valid');
    expect(AttendancePunch::query()->count())->toBe(1);
});

test('the QR kiosk page opens without sign-in and carries nothing but the device API addresses', function (): void {
    $this->get(route('attendance.kiosk'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/attendance/Kiosk', false)
            ->where('attendanceKiosk.punches_url', route('api.attendance.punches.store'))
            ->where('attendanceKiosk.device_url', route('api.attendance.device'))
            ->missing('auth.user.email'));

    // The kiosk shows whose device it is from the device API, with the device's own key.
    [, $token] = attDevice($this->health, ['qr']);
    $this->withToken($token)->getJson(route('api.attendance.device'))->assertOk()
        ->assertJsonPath('organization.name_en', 'Health Bureau')
        ->assertJsonPath('methods', ['qr']);
});

test('a suspended, revoked or renewed key stops working at once', function (): void {
    $this->actingAs($this->adminHealth)->post(route('attendance.devices.store'), [
        'organization_id' => $this->health->id, 'name' => 'Main gate', 'location' => 'Ground floor', 'methods' => ['fingerprint', 'card'],
    ])->assertRedirect()->assertSessionHas('attendance_device_credential');
    $device = AttendanceDevice::query()->firstOrFail();
    $key = session('attendance_device_credential');
    expect($key)->toStartWith('adev_')->and($device->credential_hash)->toBe(hash('sha256', $key));

    $this->withToken($key)->getJson(route('api.attendance.device'))->assertOk()->assertJson(['device_code' => $device->device_code, 'timezone' => 'Africa/Addis_Ababa']);

    $this->actingAs($this->adminHealth)->post(route('attendance.devices.active', $device), ['active' => false])->assertRedirect();
    $this->withToken($key)->getJson(route('api.attendance.device'))->assertUnauthorized();
    $this->actingAs($this->adminHealth)->post(route('attendance.devices.active', $device), ['active' => true])->assertRedirect();
    $this->withToken($key)->getJson(route('api.attendance.device'))->assertOk();

    $this->actingAs($this->adminHealth)->post(route('attendance.devices.rotate', $device))->assertRedirect();
    $this->withToken($key)->getJson(route('api.attendance.device'))->assertUnauthorized();
    $newKey = session('attendance_device_credential');
    $this->withToken($newKey)->getJson(route('api.attendance.device'))->assertOk();

    $this->actingAs($this->adminHealth)->post(route('attendance.devices.revoke', $device), ['reason' => 'Stolen'])->assertRedirect(route('attendance.devices.index'));
    $this->withToken($newKey)->getJson(route('api.attendance.device'))->assertUnauthorized();
    expect(AuditLog::query()->where('event_type', 'attendance.device_registered')->count())->toBe(1)
        ->and(AuditLog::query()->where('event_type', 'attendance.device_revoked')->count())->toBe(1);
});

test('devices of another institution cannot be registered or managed', function (): void {
    $this->actingAs($this->adminHealth)->post(route('attendance.devices.store'), [
        'organization_id' => $this->education->id, 'name' => 'Gate', 'methods' => ['face'],
    ])->assertForbidden();
    [$device] = attDevice($this->education);
    $this->actingAs($this->adminHealth)->get(route('attendance.devices.show', $device))->assertForbidden();
    $this->actingAs($this->adminHealth)->post(route('attendance.devices.revoke', $device), ['reason' => 'x x x'])->assertForbidden();
    $this->actingAs($this->hrHealth)->get(route('attendance.devices.index'))->assertForbidden();
});

test('check-ins are append-only', function (): void {
    $punch = attPunch($this->employeeA, '2026-12-08', '08:20');
    expect(fn () => $punch->forceFill(['method' => 'face'])->save())->toThrow(LogicException::class)
        ->and(fn () => $punch->delete())->toThrow(LogicException::class);
});

// ── The calculated day ─────────────────────────────────────────────────────

test('a full past day: on time, early departure beyond the tolerance, worked minutes', function (): void {
    attPunch($this->employeeA, '2026-12-07', '08:35');
    attPunch($this->employeeA, '2026-12-07', '08:35:30'); // the same press: within a minute
    attPunch($this->employeeA, '2026-12-07', '17:00');

    $day = attDay($this->employeeA, '2026-12-07');
    expect($day->status)->toBe(AttendanceStatus::Present)
        ->and($day->late_minutes)->toBe(0)              // 5 minutes, inside the 10-minute tolerance
        ->and($day->early_leave_minutes)->toBe(30)      // 30 minutes, beyond the 5-minute tolerance
        ->and($day->worked_minutes)->toBe(505)
        ->and($day->punch_count)->toBe(2)
        ->and($day->scheduled_minutes)->toBe(480);
});

test('late, incomplete, absent, day off and in progress', function (): void {
    attPunch($this->employeeA, '2026-12-03', '09:10');
    attPunch($this->employeeA, '2026-12-03', '17:30');
    expect(attDay($this->employeeA, '2026-12-03'))->status->toBe(AttendanceStatus::Late)->late_minutes->toBe(40);

    attPunch($this->employeeA, '2026-12-04', '08:20');
    expect(attDay($this->employeeA, '2026-12-04')->status)->toBe(AttendanceStatus::Incomplete);

    expect(attDay($this->employeeB, '2026-12-02')->status)->toBe(AttendanceStatus::Absent)
        ->and(attDay($this->employeeB, '2026-12-06')->status)->toBe(AttendanceStatus::DayOff)   // Sunday
        ->and(attDay($this->employeeB, '2026-12-08')->status)->toBe(AttendanceStatus::InProgress) // today, before 17:30
        ->and(attDay($this->employeeB, '2026-12-09'))->toBeNull();                               // the future
});

test('leave: a full day is on leave, a part day is never late or absent', function (): void {
    app()->instance(EmployeeLeaveProvider::class, new class implements EmployeeLeaveProvider
    {
        public function fullDayLeaveDates(array $employeeIds, Carbon $from, Carbon $to): array
        {
            return [test()->employeeA->id => ['2026-12-02' => true]];
        }
    });
    app()->instance(EmployeePartDayLeave::class, new class implements EmployeePartDayLeave
    {
        public function partDayLeaveDates(array $employeeIds, Carbon $from, Carbon $to): array
        {
            return [test()->employeeB->id => ['2026-12-02' => true, '2026-12-03' => true]];
        }
    });
    attPunch($this->employeeB, '2026-12-03', '13:30');
    attPunch($this->employeeB, '2026-12-03', '17:30');

    expect(attDay($this->employeeA, '2026-12-02')->status)->toBe(AttendanceStatus::OnLeave)
        ->and(attDay($this->employeeB, '2026-12-02')->status)->toBe(AttendanceStatus::PartDayLeave)
        ->and(attDay($this->employeeB, '2026-12-03'))->status->toBe(AttendanceStatus::Present)->late_minutes->toBe(0);
});

test('nothing is calculated before the start date or for an institution that does not take attendance', function (): void {
    expect(attDay($this->employeeA, '2026-11-30'))->toBeNull()
        ->and(attDay($this->employeeC, '2026-12-07'))->toBeNull();

    // Moving the start date later removes the days that no longer count.
    attDay($this->employeeA, '2026-12-02');
    AttendanceSetting::query()->where('organization_id', $this->health->id)->update(['starts_on' => '2026-12-05']);
    app()->forgetScopedInstances();
    expect(attDay($this->employeeA, '2026-12-02'))->toBeNull();
});

test('with no working hours entered there is no lateness, only present or absent', function (): void {
    app()->instance(EmployeeWorkWeek::class, new class implements EmployeeWorkWeek
    {
        public function dayWeight(string $employeeId, string $date): float
        {
            return 1.0;
        }

        public function dayMinutes(string $employeeId, string $date): ?int
        {
            return null;
        }

        public function daySegments(string $employeeId, string $date): array
        {
            return [];
        }
    });
    attPunch($this->employeeA, '2026-12-07', '11:00');
    attPunch($this->employeeA, '2026-12-07', '12:00');

    expect(attDay($this->employeeA, '2026-12-07'))->status->toBe(AttendanceStatus::Present)->late_minutes->toBe(0)->scheduled_start->toBeNull();
});

test('the nightly run records absences over the correction window and is idempotent', function (): void {
    attPunch($this->employeeA, '2026-12-07', '08:30');
    attPunch($this->employeeA, '2026-12-07', '17:30');

    $this->artisan('attendance:close-day')->assertSuccessful();
    $this->artisan('attendance:close-day')->assertSuccessful();

    // 2026-12-01 (start) to 2026-12-07 (yesterday), two Health employees; Education not tracked.
    expect(AttendanceDay::query()->count())->toBe(14)
        ->and(AttendanceDay::query()->where('employee_id', $this->employeeC->id)->count())->toBe(0)
        ->and(AttendanceDay::query()->where('employee_id', $this->employeeB->id)->where('status', AttendanceStatus::Absent->value)->count())->toBe(5)
        ->and(AttendanceDay::query()->where('employee_id', $this->employeeA->id)->where('status', AttendanceStatus::Present->value)->count())->toBe(1);
    $this->artisan('attendance:close-day', ['--from' => 'bad'])->assertFailed();
});

// ── Corrections ────────────────────────────────────────────────────────────

test('an employee asks for a missing check-out; with no supervisor found HR decides; the day is recalculated', function (): void {
    attPunch($this->employeeA, '2026-12-07', '08:30');
    expect(attDay($this->employeeA, '2026-12-07')->status)->toBe(AttendanceStatus::Incomplete);

    $this->actingAs($this->employeeUserA)->post(route('employee.attendance.corrections.store'), [
        'work_date' => '2026-12-07', 'check_out' => '17:30', 'reason' => 'The reader was off when I left.',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $correction = AttendanceCorrection::query()->firstOrFail();
    expect($correction->route)->toBe(AttendanceCorrection::ROUTE_HR)->and($correction->status)->toBe('pending');

    // A second one for the same day waits for the first.
    $this->actingAs($this->employeeUserA)->post(route('employee.attendance.corrections.store'), [
        'work_date' => '2026-12-07', 'check_in' => '08:00', 'reason' => 'Another try at it.',
    ])->assertSessionHasErrors('work_date');

    // HR of another institution may not decide it.
    $this->actingAs($this->hrEducation)->post(route('attendance.corrections.approve', $correction))->assertForbidden();

    $this->actingAs($this->hrHealth)->post(route('attendance.corrections.approve', $correction), ['note' => 'Checked with the guard.'])->assertRedirect();
    expect($correction->fresh()->status)->toBe('approved')
        ->and(AttendancePunch::query()->where('source', 'correction')->count())->toBe(1)
        ->and(AttendanceDay::query()->where('employee_id', $this->employeeA->id)->first())
        ->status->toBe(AttendanceStatus::Present)->corrected->toBeTrue()->worked_minutes->toBe(540);
    // Decided once only.
    $this->actingAs($this->hrHealth)->post(route('attendance.corrections.approve', $correction))->assertForbidden();
});

test('corrections are refused outside the window, in the future, or without a time', function (): void {
    $post = fn (array $data) => $this->actingAs($this->employeeUserA)->post(route('employee.attendance.corrections.store'), [...$data, 'reason' => 'Forgot to check in.']);

    $post(['work_date' => '2026-11-20', 'check_in' => '08:30'])->assertSessionHasErrors('work_date'); // before attendance started
    AttendanceSetting::query()->where('organization_id', $this->health->id)->update(['starts_on' => '2026-10-01', 'correction_window_days' => 3]);
    app()->forgetScopedInstances();
    $post(['work_date' => '2026-12-01', 'check_in' => '08:30'])->assertSessionHasErrors('work_date'); // older than 3 days
    $post(['work_date' => '2026-12-08', 'check_out' => '17:30'])->assertSessionHasErrors('check_out'); // not yet 17:30
    $post(['work_date' => '2026-12-07'])->assertSessionHasErrors('check_in');
    $post(['work_date' => '2026-12-07', 'check_in' => '17:00', 'check_out' => '08:00'])->assertSessionHasErrors('check_out');
    expect(AttendanceCorrection::query()->count())->toBe(0);
});

test('a correction goes to the direct manager, who decides it; nobody decides their own', function (): void {
    $supervisor = attUser('ATT Supervisor', AttendanceRoles::SUPERVISOR_PERMISSIONS, null, $this->employeeB->id);
    $this->mock(DailyWorkReviewers::class, function ($mock) use ($supervisor): void {
        $mock->shouldReceive('directManagerResolution')->andReturn(new ManagerResolution($supervisor, ManagerResolution::BASIS_REVIEWER_ASSIGNMENT));
        $mock->shouldReceive('coverage')->andReturnUsing(fn (User $user) => (int) $user->id === (int) $supervisor->id
            ? new DailyActivityCoverage(employeeIds: [test()->employeeA->id], excludeEmployeeId: test()->employeeB->id)
            : DailyActivityCoverage::none());
    });

    $this->actingAs($this->employeeUserA)->post(route('employee.attendance.corrections.store'), [
        'work_date' => '2026-12-07', 'check_in' => '08:30', 'check_out' => '17:30', 'reason' => 'Field visit to the clinic.',
    ])->assertSessionHasNoErrors();
    $correction = AttendanceCorrection::query()->firstOrFail();
    expect($correction->route)->toBe('supervisor')->and((int) $correction->supervisor_user_id)->toBe((int) $supervisor->id);

    // The employee cannot approve their own.
    $this->actingAs($this->employeeUserA)->post(route('attendance.corrections.approve', $correction))->assertForbidden();
    // A rejection needs a reason.
    $this->actingAs($supervisor)->post(route('attendance.corrections.reject', $correction), ['note' => ''])->assertSessionHasErrors('note');

    $this->actingAs($supervisor)->get(route('attendance.corrections.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/attendance/Corrections', false)->where('attendancePendingCount', 1)->where('attendanceCorrections.data.0.can_decide', true));
    // The supervisor sees the team member's days, not other people's.
    $this->actingAs($supervisor)->get(route('attendance.employees.show', $this->employeeA))->assertOk();
    $this->actingAs($supervisor)->get(route('attendance.employees.show', $this->employeeC))->assertForbidden();

    $this->actingAs($supervisor)->post(route('attendance.corrections.reject', $correction), ['note' => 'No field visit was planned.'])->assertRedirect();
    expect($correction->fresh()->status)->toBe('rejected')->and(AttendancePunch::query()->count())->toBe(0);
});

test('HR records a correction for an employee, never for themselves', function (): void {
    $hrEmployee = attEmployee('ATT-HR', $this->health);
    $hrSelf = attUser('ATT HR Self', AttendanceRoles::HR_PERMISSIONS, $this->health, $hrEmployee->id);

    $this->actingAs($this->hrHealth)->post(route('attendance.employees.record', $this->employeeB), [
        'work_date' => '2026-12-02', 'check_in' => '08:30', 'check_out' => '17:30', 'reason' => 'No reader at the branch office yet.',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(AttendanceCorrection::query()->first())->route->toBe('hr_entry')->status->toBe('approved')
        ->and(AttendanceDay::query()->where('employee_id', $this->employeeB->id)->first()->status)->toBe(AttendanceStatus::Present)
        ->and(AuditLog::query()->where('event_type', 'attendance.correction_recorded')->count())->toBe(1);

    $this->actingAs($hrSelf)->post(route('attendance.employees.record', $hrEmployee), [
        'work_date' => '2026-12-02', 'check_in' => '08:30', 'reason' => 'Recording my own day.',
    ])->assertForbidden();
    $this->actingAs($this->hrEducation)->post(route('attendance.employees.record', $this->employeeB), [
        'work_date' => '2026-12-02', 'check_in' => '08:30', 'reason' => 'Not my institution at all.',
    ])->assertForbidden();
});

test('an employee withdraws their own pending correction only', function (): void {
    $this->actingAs($this->employeeUserA)->post(route('employee.attendance.corrections.store'), [
        'work_date' => '2026-12-07', 'check_in' => '08:30', 'reason' => 'Forgot my card at home.',
    ]);
    $correction = AttendanceCorrection::query()->firstOrFail();
    $other = attUser('ATT Employee', AttendanceRoles::EMPLOYEE_PERMISSIONS, $this->health, $this->employeeB->id);

    $this->actingAs($other)->post(route('employee.attendance.corrections.cancel', $correction))->assertForbidden();
    $this->actingAs($this->employeeUserA)->post(route('employee.attendance.corrections.cancel', $correction))->assertRedirect();
    expect($correction->fresh()->status)->toBe('cancelled');
});

// ── Pages, scope and settings ──────────────────────────────────────────────

test('the register shows the institutions in scope only, and every page renders', function (): void {
    attPunch($this->employeeA, '2026-12-07', '08:30');
    attPunch($this->employeeC, '2026-12-07', '08:30');
    AttendanceSetting::query()->create(['scope_key' => $this->education->id, 'organization_id' => $this->education->id, 'enabled' => true, 'starts_on' => '2026-12-01']);
    app()->forgetScopedInstances();
    $this->artisan('attendance:close-day');

    $this->actingAs($this->hrHealth)->get(route('attendance.index', ['date' => '2026-12-07']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/attendance/Days', false)
            ->has('attendanceRegister.data', 2)
            ->where('attendanceCounts.absent', 1)
            ->where('attendanceCounts.incomplete', 1));
    $this->actingAs($this->hrEducation)->get(route('attendance.index', ['date' => '2026-12-07']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('attendanceRegister.data', 1));
    $this->actingAs($this->hrHealth)->get(route('attendance.employees.show', $this->employeeC))->assertForbidden();

    $this->actingAs($this->employeeUserA)->get(route('employee.attendance.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/attendance/MyAttendance', false)->where('attendanceTracked', true)->has('attendanceDays', 7));
    $this->actingAs($this->employeeUserA)->get(route('attendance.index'))->assertForbidden();

    foreach ([
        [$this->hrHealth, route('attendance.employees.show', $this->employeeA), 'EmployeeDays'],
        [$this->hrHealth, route('attendance.corrections.index'), 'Corrections'],
        [$this->hrHealth, route('attendance.report'), 'Report'],
        [$this->adminHealth, route('attendance.devices.index'), 'Devices'],
        [$this->adminHealth, route('attendance.devices.create'), 'DeviceForm'],
        [$this->cityAdmin, route('attendance.settings'), 'Settings'],
        [$this->cityAdmin, route('attendance.settings.city.edit'), 'SettingsForm'],
        [$this->cityAdmin, route('attendance.settings.edit', $this->health), 'SettingsForm'],
        [$this->cityAdmin, route('attendance.settings.edit', $this->education), 'SettingsForm'],
    ] as [$user, $url, $component]) {
        $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component("modules/attendance/{$component}", false));
    }
    [$device] = attDevice($this->health);
    $this->actingAs($this->adminHealth)->get(route('attendance.devices.show', $device))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/attendance/DeviceShow', false)->where('attendanceCredential', null));
});

function attRules(array $overrides = []): array
{
    return [
        'enabled' => true, 'starts_on' => '2026-12-14', 'check_in_pattern' => 'in_out', 'late_grace_minutes' => 15, 'early_grace_minutes' => 0,
        'duplicate_window_minutes' => 2, 'correction_window_days' => 10, 'correction_route' => 'supervisor', ...$overrides,
    ];
}

test('only a city-wide settings manager changes settings; the city-wide setting is saved and audited', function (): void {
    $this->actingAs($this->adminHealth)->get(route('attendance.settings'))->assertForbidden();
    $this->actingAs($this->adminHealth)->put(route('attendance.settings.city.update'), attRules())->assertForbidden();
    $this->actingAs($this->adminHealth)->put(route('attendance.settings.update', $this->health), [...attRules(), 'reason' => 'Shift work.'])->assertForbidden();
    $this->actingAs($this->hrHealth)->get(route('attendance.settings'))->assertForbidden();

    $this->actingAs($this->cityAdmin)->put(route('attendance.settings.city.update'), attRules(['starts_on' => null]))->assertSessionHasErrors('starts_on');
    $this->actingAs($this->cityAdmin)->put(route('attendance.settings.city.update'), attRules(['late_grace_minutes' => 500]))->assertSessionHasErrors('late_grace_minutes');
    $this->actingAs($this->cityAdmin)->put(route('attendance.settings.city.update'), attRules(['check_in_pattern' => 'six']))->assertSessionHasErrors('check_in_pattern');
    $this->actingAs($this->cityAdmin)->put(route('attendance.settings.city.update'), attRules(['duplicate_window_minutes' => 0]))->assertSessionHasErrors('duplicate_window_minutes');
    $this->actingAs($this->cityAdmin)->put(route('attendance.settings.city.update'), attRules(['correction_route' => 'mayor']))->assertSessionHasErrors('correction_route');
    $this->actingAs($this->cityAdmin)->put(route('attendance.settings.city.update'), attRules())->assertRedirect(route('attendance.settings'));

    $city = AttendanceSetting::query()->where('scope_key', AttendanceSetting::CITY)->firstOrFail();
    expect($city->organization_id)->toBeNull()
        ->and($city->late_grace_minutes)->toBe(15)
        ->and($city->duplicate_window_minutes)->toBe(2)
        ->and($city->starts_on->toDateString())->toBe('2026-12-14')
        ->and(AuditLog::query()->where('event_type', 'attendance.settings_changed')->count())->toBe(1);

    $this->actingAs($this->cityAdmin)->get(route('attendance.settings', ['only' => 'own']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/attendance/Settings', false)
            ->where('attendanceCity.late_grace_minutes', 15)
            ->where('attendanceOwnCount', 1)
            ->has('attendanceInstitutions.data', 1)
            ->where('attendanceInstitutions.data.0.id', $this->health->id)
            ->where('attendanceInstitutions.data.0.own', true)
            ->where('attendanceInstitutions.data.0.late_grace_minutes', 10));
    $this->actingAs($this->cityAdmin)->get(route('attendance.settings', ['search' => 'educ']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('attendanceInstitutions.data', 1)
            ->where('attendanceInstitutions.data.0.own', false)
            ->where('attendanceInstitutions.data.0.late_grace_minutes', 15));
});

test('an institution gets its own settings with a reason, and returns to the city-wide setting', function (): void {
    $settings = app(AttendanceSettings::class);
    $this->actingAs($this->cityAdmin)->put(route('attendance.settings.city.update'), attRules(['late_grace_minutes' => 5]))->assertRedirect();

    // Education follows the city-wide setting until it has its own.
    expect($settings->for($this->education->id)->isCityWide())->toBeTrue()
        ->and($settings->for($this->education->id)->late_grace_minutes)->toBe(5)
        ->and($settings->for($this->health->id)->late_grace_minutes)->toBe(10);

    $this->actingAs($this->cityAdmin)->put(route('attendance.settings.update', $this->education), attRules(['check_in_pattern' => 'four']))->assertSessionHasErrors('reason');
    $this->actingAs($this->cityAdmin)->put(route('attendance.settings.update', $this->education), [...attRules(['check_in_pattern' => 'four', 'late_grace_minutes' => 20]), 'reason' => 'Schools have a long lunch break.'])
        ->assertRedirect(route('attendance.settings'));
    $own = $settings->for($this->education->id);
    expect($own->isCityWide())->toBeFalse()
        ->and($own->check_in_pattern)->toBe(AttendanceSetting::PATTERN_FOUR)
        ->and($own->late_grace_minutes)->toBe(20)
        ->and($own->reason)->toBe('Schools have a long lunch break.');

    $this->actingAs($this->cityAdmin)->delete(route('attendance.settings.destroy', $this->education))->assertRedirect(route('attendance.settings'));
    expect($settings->own($this->education->id))->toBeNull()
        ->and($settings->for($this->education->id)->late_grace_minutes)->toBe(5)
        ->and(AuditLog::query()->where('event_type', 'attendance.settings_changed')->count())->toBe(3);
});

test('which institutions are tracked follows the city-wide setting and the own settings', function (): void {
    $settings = app(AttendanceSettings::class);
    // City-wide off: only Health, which has its own settings switched on.
    expect($settings->trackedOrganizationIds())->toBe([$this->health->id]);

    $settings->saveCity(attRules(['starts_on' => '2026-12-01']), $this->cityAdmin);
    expect($settings->trackedOrganizationIds())->toEqualCanonicalizing([$this->health->id, $this->education->id]);

    // An institution whose own settings are off is not tracked, even with the city on.
    $settings->saveOwn($this->education->id, attRules(['enabled' => false, 'starts_on' => null]), 'Not ready yet.', $this->cityAdmin);
    expect($settings->trackedOrganizationIds())->toBe([$this->health->id]);
});

test('arrival only: one check-in is a whole day; leaving is not checked', function (): void {
    AttendanceSetting::query()->where('organization_id', $this->health->id)->update(['check_in_pattern' => 'in_only']);
    attPunch($this->employeeA, '2026-12-07', '08:55');

    expect(attDay($this->employeeA, '2026-12-07'))
        ->status->toBe(AttendanceStatus::Late)
        ->late_minutes->toBe(25)
        ->early_leave_minutes->toBe(0);
    expect(attDay($this->employeeB, '2026-12-07')->status)->toBe(AttendanceStatus::Absent);
});

test('four times: lateness after lunch counts and three check-ins are incomplete', function (): void {
    AttendanceSetting::query()->where('organization_id', $this->health->id)->update(['check_in_pattern' => 'four']);
    foreach (['08:30', '12:30', '14:00', '17:30'] as $time) {
        attPunch($this->employeeA, '2026-12-07', $time);
    }
    expect(attDay($this->employeeA, '2026-12-07'))
        ->status->toBe(AttendanceStatus::Late)
        ->late_minutes->toBe(30)       // back from lunch at 14:00, not 13:30
        ->worked_minutes->toBe(450);   // 08:30–12:30 and 14:00–17:30

    foreach (['08:30', '12:30', '13:30'] as $time) {
        attPunch($this->employeeB, '2026-12-07', $time);
    }
    expect(attDay($this->employeeB, '2026-12-07')->status)->toBe(AttendanceStatus::Incomplete);
});

test('presses within the duplicate window count once', function (): void {
    AttendanceSetting::query()->where('organization_id', $this->health->id)->update(['duplicate_window_minutes' => 5]);
    attPunch($this->employeeA, '2026-12-07', '08:30');
    attPunch($this->employeeA, '2026-12-07', '08:34');   // inside 5 minutes: the same arrival
    attPunch($this->employeeA, '2026-12-07', '17:30');

    expect(attDay($this->employeeA, '2026-12-07'))->punch_count->toBe(2)->status->toBe(AttendanceStatus::Present);
});

test('with corrections routed to HR, a request skips the direct manager', function (): void {
    AttendanceSetting::query()->where('organization_id', $this->health->id)->update(['correction_route' => 'hr']);
    $supervisor = attUser('ATT Supervisor', AttendanceRoles::SUPERVISOR_PERMISSIONS, null, $this->employeeB->id);
    $this->mock(DailyWorkReviewers::class, function ($mock) use ($supervisor): void {
        $mock->shouldReceive('directManagerResolution')->andReturn(new ManagerResolution($supervisor, ManagerResolution::BASIS_REVIEWER_ASSIGNMENT));
        $mock->shouldReceive('coverage')->andReturn(DailyActivityCoverage::none());
    });

    $this->actingAs($this->employeeUserA)->post(route('employee.attendance.corrections.store'), [
        'work_date' => '2026-12-07', 'check_in' => '08:30', 'check_out' => '17:30', 'reason' => 'The device was off.',
    ])->assertSessionHasNoErrors();
    expect(AttendanceCorrection::query()->firstOrFail())->route->toBe('hr')->supervisor_user_id->toBeNull();
});

test('moments are stored in UTC whatever the runtime timezone', function (): void {
    $previous = date_default_timezone_get();
    try {
        date_default_timezone_set('Africa/Addis_Ababa');
        attPunch($this->employeeA, '2026-12-07', '08:40');
        attPunch($this->employeeA, '2026-12-07', '17:30');

        $stored = DB::table('attendance_punches')->orderBy('punched_at')->value('punched_at');
        expect(substr((string) $stored, 0, 16))->toBe('2026-12-07 05:40')
            ->and(AttendancePunch::query()->orderBy('punched_at')->firstOrFail()->punched_at->setTimezone('Africa/Addis_Ababa')->format('H:i'))->toBe('08:40')
            ->and(attDay($this->employeeA, '2026-12-07'))->late_minutes->toBe(0)->status->toBe(AttendanceStatus::Present);
    } finally {
        date_default_timezone_set($previous);
    }
});

test('the report and its export count each employee; spreadsheet formulas are neutralised', function (): void {
    $this->employeeB->forceFill(['full_name' => '=HYPERLINK("http://x")'])->save();
    attPunch($this->employeeA, '2026-12-07', '09:00');
    attPunch($this->employeeA, '2026-12-07', '17:30');
    $this->artisan('attendance:close-day');

    $this->actingAs($this->hrHealth)->get(route('attendance.report', ['from' => '2026-12-01', 'to' => '2026-12-07']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('attendanceReport.data', 2));

    $response = $this->actingAs($this->hrHealth)->get(route('attendance.report.export', ['from' => '2026-12-01', 'to' => '2026-12-07']));
    $response->assertOk();
    $csv = $response->streamedContent();
    expect($csv)->toContain('ATT-A')->toContain("'=HYPERLINK")
        ->and(AuditLog::query()->where('event_type', 'attendance.report_exported')->count())->toBe(1);
    $this->actingAs($this->employeeUserA)->get(route('attendance.report'))->assertForbidden();
});

test('other modules read a period summary through the contract', function (): void {
    attPunch($this->employeeA, '2026-12-03', '09:10');
    attPunch($this->employeeA, '2026-12-03', '17:30');
    $this->artisan('attendance:close-day');

    $summary = app(EmployeeAttendance::class)->summaryFor($this->employeeA->id, '2026-12-01', '2026-12-07');
    expect($summary->tracked)->toBeTrue()
        ->and($summary->workingDays)->toBe(5)
        ->and($summary->lateDays)->toBe(1)
        ->and($summary->absentDays)->toBe(4)
        ->and($summary->lateMinutes)->toBe(40)
        ->and(app(EmployeeAttendance::class)->summaryFor($this->employeeC->id, '2026-12-01', '2026-12-07')->tracked)->toBeFalse();
});

test('the module is off when its feature flag is off', function (): void {
    config(['features.attendance' => false]);
    [, $token] = attDevice($this->health);
    $this->withToken($token)->getJson(route('api.attendance.device'))->assertNotFound();
    $this->actingAs($this->hrHealth)->get(route('attendance.index'))->assertNotFound();
    auth()->logout();
    $this->get(route('attendance.kiosk'))->assertNotFound();
});
