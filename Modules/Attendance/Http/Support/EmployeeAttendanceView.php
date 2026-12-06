<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Support;

use App\Models\Employee;
use App\Models\User;
use Modules\Attendance\Application\Services\AttendanceAccess;
use Modules\Attendance\Application\Services\AttendancePresenter;
use Modules\Attendance\Contracts\Data\AttendanceStatus;
use Modules\Attendance\Domain\Models\AttendanceCorrection;
use Modules\Attendance\Domain\Models\AttendanceDay;
use Modules\Attendance\Domain\Models\AttendancePunch;

/** The days, check-ins, corrections and totals of one employee over a period, for My attendance and the employee page. */
final class EmployeeAttendanceView
{
    public function __construct(
        private readonly AttendancePresenter $presenter,
        private readonly AttendanceAccess $access,
    ) {}

    /** @return array<string, mixed> */
    public function props(Employee $employee, AttendancePeriod $period, User $viewer): array
    {
        $days = AttendanceDay::query()->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $period->from)->whereDate('work_date', '<=', $period->to)
            ->orderByDesc('work_date')->get();
        $punches = AttendancePunch::query()->with('device:id,name')->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $period->from)->whereDate('work_date', '<=', $period->to)
            ->orderBy('punched_at')->get();
        $corrections = AttendanceCorrection::query()->with(['employee', 'organization', 'requester:id,name', 'supervisor:id,name', 'decider:id,name'])
            ->where('employee_id', $employee->id)->latest()->limit(20)->get();

        $count = fn (AttendanceStatus $status): int => $days->filter(fn (AttendanceDay $day): bool => $day->status === $status)->count();

        return [
            'attendanceEmployee' => $this->presenter->employee($employee),
            'attendanceDays' => $days->map(fn (AttendanceDay $day): array => $this->presenter->day($day))->values(),
            'attendancePunches' => $punches->groupBy(fn (AttendancePunch $punch): string => $punch->work_date->toDateString())
                ->map(fn ($group) => $group->map(fn (AttendancePunch $punch): array => $this->presenter->punch($punch))->values()),
            'attendanceCorrections' => $corrections->map(fn (AttendanceCorrection $correction): array => $this->presenter->correction($correction, $viewer, $this->access))->values(),
            'attendanceTotals' => [
                'present' => $count(AttendanceStatus::Present),
                'late' => $count(AttendanceStatus::Late),
                'incomplete' => $count(AttendanceStatus::Incomplete),
                'absent' => $count(AttendanceStatus::Absent),
                'on_leave' => $count(AttendanceStatus::OnLeave),
                'late_minutes' => (int) $days->sum('late_minutes'),
                'worked_minutes' => (int) $days->sum(fn (AttendanceDay $day): int => $day->worked_minutes ?? 0),
            ],
            'attendanceFilters' => $period->toArray(),
        ];
    }
}
