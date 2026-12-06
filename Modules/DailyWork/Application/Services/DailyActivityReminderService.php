<?php

declare(strict_types=1);

namespace Modules\DailyWork\Application\Services;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Services\Calendar\WorkCalendarService;
use App\Services\Calendar\WorkWeekResolver;
use App\Services\Employees\EmployeeUserResolver;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\DailyWork\Contracts\Data\DailyActivityDayStatus;
use Modules\DailyWork\Domain\Models\DailyActivityLog;
use Modules\DailyWork\Domain\Models\DailyActivityReminder;

/**
 * Scheduled reminders for missing daily activity.
 *
 *   end_of_day -> after the configured reminder time, for today's required
 *                 day that is still unsubmitted (none, or only a draft)
 *   next_day   -> during the next working day, for the previous working
 *                 day that is still missing
 *
 * Only days the calendar service classifies as required are considered, so
 * leave, public holidays and non-working days never produce a reminder.
 * Each (employee, date, type) is recorded before sending, which makes the
 * job safe to run every few minutes: it sends at most once.
 */
class DailyActivityReminderService
{
    /** Morning reminders wait until the working day has plausibly started. */
    public const NEXT_DAY_NOT_BEFORE = '08:30';

    /** Employees per batch; each batch is a few bounded queries and queued notifications. */
    public int $chunkSize = 300;

    /** A log in one of these states is done for the day: never reminded. */
    private const DONE_STATUSES = ['submitted', 'under_review', 'resubmitted', 'approved'];

    public function __construct(
        private readonly DailyActivitySettings $settings,
        private readonly DailyActivityCalendarService $calendar,
        private readonly WorkCalendarService $workCalendar,
        private readonly DailyActivityNotifier $notifier,
        private readonly EmployeeUserResolver $users,
        private readonly WorkWeekResolver $workWeek,
    ) {}

    /** @return array{end_of_day: int, next_day: int} */
    public function sendDue(?Carbon $now = null): array
    {
        $sent = ['end_of_day' => 0, 'next_day' => 0];

        if (! $this->settings->enabled() || ! $this->settings->autoReminderEnabled() || ! $this->settings->requireDailySubmission()) {
            return $sent;
        }

        $now = ($now ?? $this->settings->now())->copy()->setTimezone($this->settings->timezone());
        $today = Carbon::parse($now->toDateString());
        $clock = $now->format('H:i');

        // Each employee's own work week decides in rows(); this only skips days
        // on which no schedule in use works (ADR 0046).
        //
        // The end of the day is the end of the employee's own working hours
        // (ADR 0048): an office that closes at midday on Saturday is reminded
        // then, not in the evening. Where no hours are entered for a work
        // week, the configured reminder time stands. The walk starts when the
        // first working day ends; an employee whose day has not ended yet is
        // left for a later run.
        $fallback = $this->settings->reminderTime();
        $dueTimes = array_map(static fn (?string $closesAt): string => $closesAt ?? $fallback, $this->workWeek->closingTimesOn($today));
        if ($dueTimes !== [] && $clock >= min($dueTimes) && $this->workWeek->isWorkingDayAnywhere($today)) {
            $sent['end_of_day'] = $this->remind(
                $today,
                'end_of_day',
                fn (DailyActivityDayStatus $status): bool => in_array($status, [DailyActivityDayStatus::Required, DailyActivityDayStatus::Draft], true),
                fn (array $row): bool => $clock >= ($row['closes_at'] ?? $fallback),
            );
        }

        $previous = $this->workCalendar->previousWorkingDay($today);
        if ($clock >= self::NEXT_DAY_NOT_BEFORE && $previous !== null && $this->workCalendar->isWorkingDay($today)) {
            $sent['next_day'] = $this->remind($previous, 'next_day', fn (DailyActivityDayStatus $status): bool => in_array($status, [DailyActivityDayStatus::Missing, DailyActivityDayStatus::Draft], true));
        }

        return $sent;
    }

    /**
     * @param  callable(DailyActivityDayStatus): bool  $shouldRemind
     * @param  (callable(array<string, mixed>): bool)|null  $isDue  false: not yet, look again on a later run
     */
    private function remind(Carbon $date, string $type, callable $shouldRemind, ?callable $isDue = null): int
    {
        $count = 0;

        Employee::query()
            ->where('status', EmployeeStatus::Active->value)
            ->whereNotNull('email')
            // Already evaluated for this date and type (reminded or skipped).
            ->whereNotIn('id', DailyActivityReminder::query()
                ->where('activity_date', '>=', $date->toDateString())
                ->where('activity_date', '<=', $date->toDateString().' 23:59:59')
                ->where('reminder_type', $type)
                ->select('employee_id'))
            // Already submitted: done for the day, excluded by the query itself
            // so a 3M workforce is not re-walked every run (risk register SCL-7).
            ->whereNotIn('id', DailyActivityLog::query()
                ->where('activity_date', '>=', $date->toDateString())
                ->where('activity_date', '<=', $date->toDateString().' 23:59:59')
                ->whereIn('status', self::DONE_STATUSES)
                ->select('employee_id'))
            // Keyset paging (id > last), not OFFSET: every claim below removes
            // an employee from this query's result, which would make OFFSET
            // pages skip employees who were never reached.
            ->chunkById($this->chunkSize, function ($employees) use ($date, $type, $shouldRemind, $isDue, &$count): void {
                $users = $this->users->usersFor($employees);

                $skipped = [];
                foreach ($this->calendar->rows($employees, $date, $date) as $row) {
                    if (! $shouldRemind($row['status'])) {
                        // Evaluated, nothing due (leave, not required...): record it
                        // so the next run does not evaluate this employee again.
                        $skipped[] = [
                            'id' => (string) Str::uuid7(),
                            'employee_id' => $row['employee']->id, 'activity_date' => $date->toDateString(),
                            'reminder_type' => $type, 'sent_at' => now(), 'skipped' => true,
                        ];

                        continue;
                    }

                    // Their working day has not ended yet: nothing is recorded, so a later run looks again.
                    if ($isDue !== null && ! $isDue($row)) {
                        continue;
                    }

                    if (! $this->claim($row['employee'], $date, $type)) {
                        continue;
                    }

                    if ($this->notifier->notifyUser($users[$row['employee']->id] ?? null, $row['employee'], $type, $date->toDateString())) {
                        $count++;
                    }
                }

                // One bulk insert per batch; a concurrent run's row wins harmlessly.
                if ($skipped !== []) {
                    DailyActivityReminder::query()->insertOrIgnore($skipped);
                }
            });

        return $count;
    }

    /** Record the reminder first; a duplicate means another run already sent it. */
    private function claim(Employee $employee, Carbon $date, string $type): bool
    {
        try {
            // A savepoint, so a refused duplicate leaves a surrounding transaction usable on PostgreSQL.
            DB::transaction(fn () => DailyActivityReminder::query()->create([
                'employee_id' => $employee->id,
                'activity_date' => $date->toDateString(),
                'reminder_type' => $type,
                'sent_at' => now(),
            ]));

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
