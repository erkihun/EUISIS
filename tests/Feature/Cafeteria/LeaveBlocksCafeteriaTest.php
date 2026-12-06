<?php

declare(strict_types=1);

use App\Contracts\EmployeeLeaveProvider;
use App\Models\Employee;
use App\Services\Employees\NullEmployeeLeaveProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Cafeteria\Application\Services\CafeteriaCalendarService;
use Modules\Cafeteria\Application\Services\CafeteriaQrScanService;
use Modules\Cafeteria\Application\Services\CafeteriaSettingsService;
use Modules\Cafeteria\Application\Services\Policy\CafeteriaEntitlementService;
use Modules\Cafeteria\Contracts\EmployeeCafeteriaActivity;
use Modules\Cafeteria\Domain\Models\CafeteriaServicePolicy;
use Modules\Cafeteria\Domain\Models\CafeteriaTransaction;
use Modules\Leave\Application\Queries\ApprovedLeaveProvider;
use Modules\Leave\Contracts\Data\LeaveStatus;
use Modules\Leave\Domain\Models\LeaveRequest;
use Modules\Leave\Domain\Models\LeaveRequestDay;
use Modules\Leave\Domain\Models\LeaveType;
use Tests\Support\CafeteriaScenario;

/*
 * Owner rule (2026-12-01): an employee on leave cannot use the cafeteria.
 * The cafeteria reads approved leave from the Leave module through
 * App\Contracts\EmployeeLeaveProvider; before this it knew only the absences
 * entered by hand as cafeteria exclusions.
 */
beforeEach(function (): void {
    Carbon::setTestNow('2026-09-21 12:00:00'); // Monday; the week is 21–25 September
    $this->s = CafeteriaScenario::make();
    $this->org = $this->s->organization('Organization 1');
    $this->policy = $this->s->enroll($this->org, '120.00', $this->s->main, policy: ['block_employee_leave' => true]);
    [$this->employee, $this->card] = $this->s->employee($this->org);

    $this->scan = fn (string $at, array $options = []) => app(CafeteriaQrScanService::class)
        ->process($this->card, $this->s->main, Carbon::parse($at), options: $options);

    /** Leave as the Leave module stores it: a request and one row per day. */
    $this->leave = function (Employee $employee, array $dates, bool $approved = true, bool $fullDay = true): LeaveRequest {
        $type = LeaveType::query()->first() ?? LeaveType::query()->create([
            'code' => 'annual', 'name_en' => 'Annual leave', 'name_am' => 'የዓመት ፈቃድ', 'category' => 'annual',
        ]);
        $request = (new LeaveRequest)->forceFill([
            'reference_number' => 'LV-'.Str::upper(Str::random(8)),
            'employee_id' => $employee->id,
            'leave_type_id' => $type->id,
            'budget_year' => 2019,
            'starts_on' => min($dates),
            'ends_on' => max($dates),
            'is_half_day' => ! $fullDay,
            'days_counted' => count($dates) * ($fullDay ? 1 : 0.5),
            'status' => $approved ? LeaveStatus::Approved->value : LeaveStatus::PendingSupervisor->value,
        ]);
        $request->save();
        foreach ($dates as $date) {
            LeaveRequestDay::query()->create([
                'leave_request_id' => $request->id, 'employee_id' => $employee->id, 'leave_date' => $date,
                'portion' => $fullDay ? 1 : 0.5, 'is_full_day' => $fullDay, 'is_counted' => true, 'is_approved' => $approved,
            ]);
        }

        return $request;
    };
});

afterEach(fn () => Carbon::setTestNow());

test('the cafeteria asks the Leave module who is on leave', function (): void {
    expect(app(EmployeeLeaveProvider::class))->toBeInstanceOf(ApprovedLeaveProvider::class);
});

test('an employee on approved leave is refused at the cafeteria and served again after the leave', function (): void {
    ($this->leave)($this->employee, ['2026-09-21', '2026-09-22']);

    $denied = ($this->scan)('2026-09-21 12:00');
    expect($denied['allowed'])->toBeFalse()
        ->and($denied['denial_reason'])->toBe('employee_on_leave')
        ->and(CafeteriaTransaction::query()->count())->toBe(0)
        ->and(app(CafeteriaEntitlementService::class)->isOnLeave($this->employee, Carbon::parse('2026-09-22')))->toBeTrue();

    // Back at work on Wednesday.
    $served = ($this->scan)('2026-09-23 12:00');
    expect($served['allowed'])->toBeTrue()->and($served['subsidy_applied'])->toBe(120.0);
});

test('leave that is not approved yet, and half-day leave, do not stop the meal', function (): void {
    ($this->leave)($this->employee, ['2026-09-21'], approved: false);
    ($this->leave)($this->employee, ['2026-09-22'], fullDay: false);

    expect(($this->scan)('2026-09-21 12:00')['allowed'])->toBeTrue()
        ->and(($this->scan)('2026-09-22 12:00')['allowed'])->toBeTrue();
});

test('leave days later in the week cannot be claimed in advance', function (): void {
    ($this->leave)($this->employee, ['2026-09-23', '2026-09-24']);

    $scan = ($this->scan)('2026-09-21 12:00', ['usage_mode' => 'use_remaining_week']);

    expect($scan['allowed'])->toBeTrue()
        ->and($scan['consumed_dates'])->toBe(['2026-09-21', '2026-09-22', '2026-09-25'])
        ->and($scan['subsidy_applied'])->toBe(360.0);
});

test('the scanner calendar marks approved leave days as leave', function (): void {
    ($this->leave)($this->employee, ['2026-09-23']);

    $days = collect(app(CafeteriaCalendarService::class)->getEmployeeWeekCalendar($this->employee, Carbon::parse('2026-09-21'), $this->s->main))->keyBy('date');

    expect($days['2026-09-23']['reason_code'])->toBe('employee_leave')
        ->and($days['2026-09-23']['is_available'])->toBeFalse()
        ->and($days['2026-09-23']['is_employee_excluded'])->toBeTrue()
        ->and($days['2026-09-22']['is_available'])->toBeTrue();
});

test('the two existing switches still decide: the policy flag and the paid-meal mode', function (): void {
    ($this->leave)($this->employee, ['2026-09-21', '2026-09-22']);

    // Leave scan mode "employee payable": the meal is recorded at the employee's own cost, no subsidy.
    app(CafeteriaSettingsService::class)->set('leave_scan_mode', 'employee_payable');
    $paid = ($this->scan)('2026-09-21 12:00');
    expect($paid['allowed'])->toBeTrue()->and($paid['subsidy_applied'])->toBe(0.0)->and($paid['consumed_dates'])->toBe([]);

    // A policy whose "block during leave" switch is off serves the subsidized meal.
    app(CafeteriaSettingsService::class)->set('leave_scan_mode', 'reject');
    CafeteriaServicePolicy::query()->whereKey($this->policy->id)->update(['block_employee_leave' => false]);
    $served = ($this->scan)('2026-09-22 12:00');
    expect($served['allowed'])->toBeTrue()->and($served['subsidy_applied'])->toBe(120.0);
});

test('with the Leave module switched off only cafeteria exclusions count', function (): void {
    ($this->leave)($this->employee, ['2026-09-21']);
    app()->bind(EmployeeLeaveProvider::class, NullEmployeeLeaveProvider::class);

    expect(($this->scan)('2026-09-21 12:00')['allowed'])->toBeTrue();
});

test('My Services shows the approved full-day leave days on the cafeteria calendar', function (): void {
    ($this->leave)($this->employee, ['2026-09-22', '2026-09-23']);
    ($this->leave)($this->employee, ['2026-09-24'], approved: false);
    ($this->leave)($this->employee, ['2026-09-25'], fullDay: false);

    $activity = app(EmployeeCafeteriaActivity::class)->forEmployee($this->employee->id, Carbon::today());

    expect($activity['leave_days'])->toBe(['2026-09-22', '2026-09-23']);
});
