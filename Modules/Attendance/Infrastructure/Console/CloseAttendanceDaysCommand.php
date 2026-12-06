<?php

declare(strict_types=1);

namespace Modules\Attendance\Infrastructure\Console;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\Attendance\Application\Services\AttendanceClock;
use Modules\Attendance\Application\Services\AttendanceDayCalculator;
use Modules\Attendance\Application\Services\AttendanceSettings;
use Modules\Attendance\Domain\Models\AttendanceSetting;

/**
 * Calculates the days of every tracked employee (ADR 0062). Run nightly, it
 * recalculates the correction window up to yesterday, so absences are
 * recorded and leave approved after the fact or late corrections reach the
 * day. Idempotent: running it twice gives the same rows.
 */
final class CloseAttendanceDaysCommand extends Command
{
    protected $signature = 'attendance:close-day
        {--from= : first civil date (Y-m-d); default: the correction window before yesterday}
        {--to= : last civil date (Y-m-d); default: yesterday}
        {--organization= : one institution id only}';

    protected $description = 'Calculate the attendance days of tracked employees (absences, lateness, leave)';

    public function handle(AttendanceSettings $settings, AttendanceDayCalculator $calculator, AttendanceClock $clock): int
    {
        foreach (['from', 'to'] as $name) {
            $value = $this->option($name);
            if (is_string($value) && $value !== '' && $this->dateOption($name) === null) {
                $this->error("--{$name} must be a date in Y-m-d form.");

                return self::FAILURE;
            }
        }

        $yesterday = CarbonImmutable::parse($clock->today())->subDay()->toDateString();
        $to = $this->dateOption('to') ?? $yesterday;
        if ($to > $clock->today()) {
            $to = $clock->today();
        }

        $organizations = AttendanceSetting::query()->where('enabled', true)->whereNotNull('starts_on')
            ->when($this->option('organization'), fn ($query, $id) => $query->where('organization_id', (string) $id))
            ->get();
        if ($organizations->isEmpty()) {
            $this->info('No institution takes attendance.');

            return self::SUCCESS;
        }

        $written = 0;
        foreach ($organizations as $setting) {
            $from = $this->dateOption('from') ?? CarbonImmutable::parse($yesterday)->subDays(max(0, $setting->correction_window_days))->toDateString();
            $start = $setting->starts_on->toDateString();
            $from = $from < $start ? $start : $from;
            if ($from > $to) {
                continue;
            }
            $dates = AttendanceDayCalculator::dates($from, $to);

            Employee::query()->select('employees.id')
                ->join('employee_assignments', 'employee_assignments.id', '=', 'employees.current_assignment_id')
                ->where('employee_assignments.organization_id', $setting->organization_id)
                ->where('employees.status', EmployeeStatus::Active->value)
                ->orderBy('employees.id')
                ->chunk(200, function ($chunk) use ($calculator, $dates, &$written): void {
                    $ids = $chunk->pluck('id')->map(fn ($id): string => (string) $id)->all();
                    foreach ($dates as $date) {
                        $written += $calculator->compute($ids, $date);
                    }
                });
        }

        $this->info("Attendance days written: {$written}.");

        return self::SUCCESS;
    }

    private function dateOption(string $name): ?string
    {
        $value = $this->option($name);
        if (! is_string($value) || $value === '') {
            return null;
        }

        return AttendanceClock::validDate($value);
    }
}
