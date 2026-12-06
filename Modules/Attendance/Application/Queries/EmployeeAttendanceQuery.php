<?php

declare(strict_types=1);

namespace Modules\Attendance\Application\Queries;

use Modules\Attendance\Contracts\Data\AttendanceStatus;
use Modules\Attendance\Contracts\Data\AttendanceSummary;
use Modules\Attendance\Contracts\EmployeeAttendance;
use Modules\Attendance\Domain\Models\AttendanceDay;

/** The real source behind Modules\Attendance\Contracts\EmployeeAttendance (ADR 0062). */
final class EmployeeAttendanceQuery implements EmployeeAttendance
{
    public function summaryFor(string $employeeId, string $from, string $to): AttendanceSummary
    {
        $days = AttendanceDay::query()->where('employee_id', $employeeId)
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->get(['status', 'late_minutes', 'early_leave_minutes', 'worked_minutes']);

        $count = static fn (AttendanceStatus ...$statuses): int => $days->filter(fn (AttendanceDay $day): bool => in_array($day->status, $statuses, true))->count();

        return new AttendanceSummary(
            employeeId: $employeeId,
            from: $from,
            to: $to,
            tracked: $days->isNotEmpty(),
            workingDays: $days->filter(fn (AttendanceDay $day): bool => ! in_array($day->status, [AttendanceStatus::DayOff, AttendanceStatus::InProgress], true))->count(),
            presentDays: $count(AttendanceStatus::Present),
            lateDays: $count(AttendanceStatus::Late),
            incompleteDays: $count(AttendanceStatus::Incomplete),
            absentDays: $count(AttendanceStatus::Absent),
            leaveDays: $count(AttendanceStatus::OnLeave),
            lateMinutes: (int) $days->sum('late_minutes'),
            earlyLeaveMinutes: (int) $days->sum('early_leave_minutes'),
            workedMinutes: (int) $days->sum(fn (AttendanceDay $day): int => $day->worked_minutes ?? 0),
        );
    }
}
