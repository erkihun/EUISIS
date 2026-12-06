<?php

declare(strict_types=1);

namespace Modules\Attendance\Application\Services;

use App\Backbone\Contracts\EmployeeWorkWeek;
use App\Contracts\EmployeeLeaveProvider;
use App\Contracts\EmployeePartDayLeave;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Contracts\Data\AttendanceStatus;
use Modules\Attendance\Domain\Models\AttendanceDay;
use Modules\Attendance\Domain\Models\AttendancePunch;
use Modules\Attendance\Domain\Models\AttendanceSetting;

/**
 * Calculates the day of tracked employees (ADR 0062) from their check-ins and
 * the facts the platform already keeps: the work week and hours (ADR 0046,
 * 0048), public holidays (through the work week), approved full-day and
 * part-day leave (ADR 0039). The same facts always give the same day.
 *
 * Rules, in order:
 *  - full-day leave                     → on_leave
 *  - rest day or public holiday         → day_off (check-ins still counted as worked time)
 *  - no check-in, part-day leave        → part_day_leave
 *  - no check-in, the day not over yet  → in_progress
 *  - no check-in                        → absent
 *  - fewer check-ins than the pattern expects, on a past day → incomplete
 *  - arrival (and, with the lunch-break pattern, the return from lunch)
 *    after start + grace                → late (unless part-day leave)
 *  - otherwise                          → present
 * The institution's pattern (AttendanceSetting): arrival only, arrival and
 * departure, or four check-ins with the lunch break (needs a work week with
 * two segments; with one it is counted as arrival and departure).
 * No working hours entered → no lateness and no early leave, only present or absent.
 */
class AttendanceDayCalculator
{
    public function __construct(
        private readonly EmployeeWorkWeek $workWeek,
        private readonly EmployeeLeaveProvider $leave,
        private readonly EmployeePartDayLeave $partDayLeave,
        private readonly AttendanceSettings $settings,
        private readonly AttendanceClock $clock,
    ) {}

    /**
     * Calculate one civil date for the given employees. Employees whose
     * institution does not track the date get no row (and lose a stale one).
     *
     * @param  list<string>  $employeeIds
     * @return int rows written
     */
    public function compute(array $employeeIds, string $date): int
    {
        $employeeIds = array_values(array_unique($employeeIds));
        if ($employeeIds === [] || $date > $this->clock->today()) {
            return 0;
        }

        $employees = Employee::query()->with('currentAssignment')->whereIn('id', $employeeIds)->get()->keyBy('id');
        $punches = AttendancePunch::query()->whereIn('employee_id', $employeeIds)->whereDate('work_date', $date)
            ->orderBy('punched_at')->get()->groupBy('employee_id');
        $day = Carbon::parse($date);
        $fullLeave = $this->leave->fullDayLeaveDates($employeeIds, $day, $day);
        $partLeave = $this->partDayLeave->partDayLeaveDates($employeeIds, $day, $day);

        $written = 0;
        $settings = [];
        foreach ($employeeIds as $employeeId) {
            /** @var Employee|null $employee */
            $employee = $employees->get($employeeId);
            $assignment = $employee?->currentAssignment;
            $organizationId = (string) ($assignment?->organization_id ?? '');
            $setting = $settings[$organizationId] ??= $this->settings->for($organizationId === '' ? null : $organizationId);
            $active = $employee !== null && $this->isActive($employee);

            if (! $active || $assignment === null || ! $setting->tracks($date)) {
                // Not tracked on that date: a derived row must not outlive the facts.
                AttendanceDay::query()->where('employee_id', $employeeId)->whereDate('work_date', $date)->delete();

                continue;
            }

            $row = $this->evaluate(
                $employeeId,
                $date,
                $this->distinct($punches->get($employeeId, collect()), max(1, $setting->duplicate_window_minutes) * 60),
                isset($fullLeave[$employeeId][$date]),
                isset($partLeave[$employeeId][$date]),
                $setting,
            );

            DB::transaction(function () use ($employeeId, $date, $row, $assignment): void {
                $existing = AttendanceDay::query()->where('employee_id', $employeeId)->whereDate('work_date', $date)->lockForUpdate()->first();
                $model = $existing ?? new AttendanceDay(['employee_id' => $employeeId, 'work_date' => $date]);
                $model->fill([
                    ...$row,
                    'organization_id' => $assignment->organization_id,
                    'organization_unit_id' => $assignment->organization_unit_id,
                    'computed_at' => now(),
                ])->save();
            });
            $written++;
        }

        return $written;
    }

    /**
     * @param  Collection<int, AttendancePunch>  $punches  distinct, earliest first
     * @return array<string, mixed>
     */
    private function evaluate(string $employeeId, string $date, Collection $punches, bool $onLeave, bool $onPartLeave, AttendanceSetting $setting): array
    {
        $weight = $this->workWeek->dayWeight($employeeId, $date);
        $segments = $this->workWeek->daySegments($employeeId, $date);
        $scheduledMinutes = $this->workWeek->dayMinutes($employeeId, $date);
        $start = $segments === [] ? null : $segments[0][0];
        $end = $segments === [] ? null : $segments[count($segments) - 1][1];
        $pattern = $setting->check_in_pattern;
        if ($pattern === AttendanceSetting::PATTERN_FOUR && count($segments) < 2) {
            $pattern = AttendanceSetting::PATTERN_IN_OUT;
        }
        $expected = match ($pattern) {
            AttendanceSetting::PATTERN_IN_ONLY => 1,
            AttendanceSetting::PATTERN_FOUR => 4,
            default => 2,
        };

        $list = $punches->values();
        /** @var AttendancePunch|null $first */
        $first = $list->first();
        /** @var AttendancePunch|null $last */
        $last = $pattern !== AttendanceSetting::PATTERN_IN_ONLY && $list->count() >= 2 ? $list->last() : null;

        $worked = null;
        if ($pattern === AttendanceSetting::PATTERN_FOUR && $list->count() >= 4) {
            // Morning and afternoon, without the lunch break.
            $worked = max(0, $this->clock->minutesBetween($list[0]->punched_at, $list[1]->punched_at))
                + max(0, $this->clock->minutesBetween($list[2]->punched_at, $list[$list->count() - 1]->punched_at));
        } elseif ($first !== null && $last !== null) {
            $worked = max(0, $this->clock->minutesBetween($first->punched_at, $last->punched_at));
        }

        $row = [
            'scheduled_start' => $start,
            'scheduled_end' => $end,
            'scheduled_minutes' => $scheduledMinutes,
            'first_in' => $first?->punched_at,
            'last_out' => $last?->punched_at,
            'punch_count' => $list->count(),
            'worked_minutes' => $worked === null ? null : min($worked, 65535),
            'late_minutes' => 0,
            'early_leave_minutes' => 0,
            'corrected' => $list->contains(fn (AttendancePunch $punch): bool => $punch->source === AttendancePunch::SOURCE_CORRECTION),
        ];

        if ($onLeave) {
            return [...$row, 'status' => AttendanceStatus::OnLeave];
        }
        if ($weight <= 0.0) {
            return [...$row, 'status' => AttendanceStatus::DayOff];
        }

        $today = $this->clock->today();
        if ($first === null) {
            if ($onPartLeave) {
                return [...$row, 'status' => AttendanceStatus::PartDayLeave];
            }
            $dayOver = $date < $today || ($date === $today && $end !== null && $this->clock->now()->greaterThanOrEqualTo($this->clock->at($date, $end)));

            return [...$row, 'status' => $dayOver ? AttendanceStatus::Absent : AttendanceStatus::InProgress];
        }

        if (! $onPartLeave && $start !== null) {
            $late = $this->lateBy($date, $start, $first, $setting->late_grace_minutes);
            if ($pattern === AttendanceSetting::PATTERN_FOUR && $list->count() >= 3) {
                // The return from lunch is the third check-in.
                $late += $this->lateBy($date, $segments[1][0], $list[2], $setting->late_grace_minutes);
            }
            $row['late_minutes'] = min($late, 65535);
        }
        if (! $onPartLeave && $end !== null && $last !== null && $list->count() >= $expected) {
            $earlyBy = $this->clock->minutesBetween($last->punched_at, $this->clock->at($date, $end));
            $row['early_leave_minutes'] = $earlyBy > $setting->early_grace_minutes ? min($earlyBy, 65535) : 0;
        }

        if ($list->count() < $expected && $date < $today) {
            return [...$row, 'status' => AttendanceStatus::Incomplete];
        }

        return [...$row, 'status' => $row['late_minutes'] > 0 ? AttendanceStatus::Late : AttendanceStatus::Present];
    }

    private function lateBy(string $date, string $start, AttendancePunch $punch, int $grace): int
    {
        $lateBy = $this->clock->minutesBetween($this->clock->at($date, $start), $punch->punched_at);

        return $lateBy > $grace ? $lateBy : 0;
    }

    /**
     * Check-ins closer together than the institution's window are one press.
     *
     * @param  Collection<int, AttendancePunch>  $punches
     * @return Collection<int, AttendancePunch>
     */
    private function distinct(Collection $punches, int $windowSeconds): Collection
    {
        $kept = collect();
        $previous = null;
        foreach ($punches->sortBy(fn (AttendancePunch $punch): int => $punch->punched_at->getTimestamp())->values() as $punch) {
            if ($previous === null || $punch->punched_at->getTimestamp() - $previous->punched_at->getTimestamp() >= $windowSeconds) {
                $kept->push($punch);
                $previous = $punch;
            }
        }

        return $kept;
    }

    private function isActive(Employee $employee): bool
    {
        $status = $employee->status instanceof EmployeeStatus ? $employee->status : EmployeeStatus::tryFrom((string) $employee->status);

        return $status === EmployeeStatus::Active;
    }

    /** The calendar of civil dates from $from to $to, inclusive. @return list<string> */
    public static function dates(string $from, string $to): array
    {
        $dates = [];
        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return $dates;
    }
}
