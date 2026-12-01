<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Enums\WorkDayKind;
use App\Models\EmployeeAssignment;
use App\Models\OrganizationUnit;
use App\Models\WorkWeekAssignment;
use App\Models\WorkWeekSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Which work week applies to whom on a given day (ADR 0046).
 *
 * The schedule is looked up in this order and the first one in force on the
 * date wins: the employee's own assignment (shift workers), the employee's
 * unit and then each parent unit, the institution, and finally the platform
 * default schedule. Public holidays are not part of a schedule; the
 * *DayWeight methods add them (a holiday weighs 0).
 *
 * Lookups are cached for the life of the instance, which the container
 * scopes to one request or one queued job.
 */
class WorkWeekResolver
{
    public const SOURCE_EMPLOYEE = 'employee';

    public const SOURCE_UNIT = 'organization_unit';

    public const SOURCE_ORGANIZATION = 'organization';

    public const SOURCE_DEFAULT = 'default';

    private ?WorkWeekSchedule $default = null;

    /** @var array<int, WorkWeekSchedule>|null */
    private ?array $schedules = null;

    /** @var array<string, list<WorkWeekAssignment>> "type:id" => assignments, newest first */
    private array $assignments = [];

    /** @var array<string, ?string> unit id => parent unit id */
    private array $unitParents = [];

    /** @var array<string, array{organization_id: ?string, organization_unit_id: ?string}> */
    private array $employeePlaces = [];

    public function __construct(private readonly PublicHolidayCalendar $holidays) {}

    /** The schedule used where nothing is assigned; Monday to Friday when none is marked default. */
    public function defaultSchedule(): WorkWeekSchedule
    {
        if ($this->default !== null) {
            return $this->default;
        }

        $default = collect($this->schedules())->first(fn (WorkWeekSchedule $schedule): bool => $schedule->is_default);

        return $this->default = $default ?? new WorkWeekSchedule([
            'code' => 'mon_fri',
            'name_en' => 'Monday to Friday',
            'name_am' => 'ከሰኞ እስከ ዓርብ',
            'days' => WorkWeekSchedule::normalizeDays([1 => 'full', 2 => 'full', 3 => 'full', 4 => 'full', 5 => 'full']),
            'is_default' => true,
        ]);
    }

    /**
     * The schedule in force on $date and where it came from.
     *
     * @return array{schedule: WorkWeekSchedule, source: string, assignment: ?WorkWeekAssignment}
     */
    public function resolve(string $date, ?string $employeeId = null, ?string $unitId = null, ?string $organizationId = null): array
    {
        if ($employeeId !== null && ($found = $this->assignmentOn(WorkWeekAssignment::SUBJECT_EMPLOYEE, $employeeId, $date)) !== null) {
            return $this->found($found, self::SOURCE_EMPLOYEE);
        }

        $seen = [];
        for ($unit = $unitId; $unit !== null && ! isset($seen[$unit]); $unit = $this->parentUnit($unit)) {
            $seen[$unit] = true;
            if (($found = $this->assignmentOn(WorkWeekAssignment::SUBJECT_UNIT, $unit, $date)) !== null) {
                return $this->found($found, self::SOURCE_UNIT);
            }
        }

        if ($organizationId !== null && ($found = $this->assignmentOn(WorkWeekAssignment::SUBJECT_ORGANIZATION, $organizationId, $date)) !== null) {
            return $this->found($found, self::SOURCE_ORGANIZATION);
        }

        return ['schedule' => $this->defaultSchedule(), 'source' => self::SOURCE_DEFAULT, 'assignment' => null];
    }

    public function scheduleFor(string $date, ?string $employeeId = null, ?string $unitId = null, ?string $organizationId = null): WorkWeekSchedule
    {
        return $this->resolve($date, $employeeId, $unitId, $organizationId)['schedule'];
    }

    /** The employee's schedule, placed by their current assignment. */
    public function scheduleForEmployee(string $employeeId, string $date): WorkWeekSchedule
    {
        $place = $this->employeePlace($employeeId);

        return $this->scheduleFor($date, $employeeId, $place['organization_unit_id'], $place['organization_id']);
    }

    /** What the weekday of $date is for the employee, holidays not considered. */
    public function employeeDayKind(string $employeeId, string $date): WorkDayKind
    {
        return $this->scheduleForEmployee($employeeId, $date)->kindOn(Carbon::parse($date)->dayOfWeekIso);
    }

    /** 1 for a full working day, 0.5 for a half day, 0 for a rest day or a public holiday. */
    public function employeeDayWeight(string $employeeId, string $date): float
    {
        if ($this->holidays->isHoliday(Carbon::parse($date))) {
            return 0.0;
        }

        return $this->employeeDayKind($employeeId, $date)->weight();
    }

    /**
     * The employee's working periods on $date (ADR 0048), "HH:MM" pairs in
     * the business timezone: none on a rest day or a public holiday, and
     * none when their schedule has no hours.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function employeeDaySegments(string $employeeId, string $date): array
    {
        $day = Carbon::parse($date);
        if ($this->holidays->isHoliday($day)) {
            return [];
        }

        return $this->scheduleForEmployee($employeeId, $date)->segmentsOn($day->dayOfWeekIso);
    }

    /**
     * Minutes the employee works on $date: 0 on a rest day or a public
     * holiday, null when their schedule has no hours (nothing to count in).
     */
    public function employeeDayMinutes(string $employeeId, string $date): ?int
    {
        $schedule = $this->scheduleForEmployee($employeeId, $date);
        if (! $schedule->hasHours()) {
            return null;
        }
        $day = Carbon::parse($date);

        return $this->holidays->isHoliday($day) ? 0 : (int) $schedule->minutesOn($day->dayOfWeekIso);
    }

    /**
     * Is the institution at work at this moment of its own day: true or
     * false when its schedule has hours, null when it has none (the caller
     * then checks the day only).
     */
    public function isWithinOrganizationHours(string $organizationId, Carbon $at): ?bool
    {
        $schedule = $this->scheduleFor($at->toDateString(), organizationId: $organizationId);
        if (! $schedule->hasHours()) {
            return null;
        }
        if ($this->holidays->isHoliday($at)) {
            return false;
        }
        $clock = $at->format('H:i');
        foreach ($schedule->segmentsOn($at->dayOfWeekIso) as [$from, $to]) {
            if ($clock >= $from && $clock < $to) {
                return true;
            }
        }

        return false;
    }

    /**
     * When the institution's working day ends on $date ("HH:MM"): null on a
     * rest day, a public holiday, or when its schedule has no hours.
     */
    public function organizationClosingTime(string $organizationId, Carbon $date): ?string
    {
        if ($this->holidays->isHoliday($date)) {
            return null;
        }
        $segments = $this->scheduleFor($date->toDateString(), organizationId: $organizationId)->segmentsOn($date->dayOfWeekIso);

        return $segments === [] ? null : (string) end($segments)[1];
    }

    /** The schedule whose days count statutory deadlines, when one is marked. */
    public function statutorySchedule(): ?WorkWeekSchedule
    {
        return collect($this->schedules())->first(fn (WorkWeekSchedule $schedule): bool => (bool) $schedule->counts_statutory_deadlines);
    }

    /** Is the institution open on $date: a full or half day of its schedule and not a public holiday. */
    public function isOrganizationWorkingDay(string $organizationId, Carbon $date): bool
    {
        $day = $date->toDateString();

        return $this->scheduleFor($day, organizationId: $organizationId)->kindOn($date->dayOfWeekIso)->isWorking()
            && ! $this->holidays->isHoliday($date);
    }

    /**
     * Does anyone work on $date: it is not a public holiday and the default
     * schedule, or a schedule assigned to someone on that day, has it as a
     * full or half day. Jobs that walk every employee use it to skip days on
     * which nobody works.
     */
    public function isWorkingDayAnywhere(Carbon $date): bool
    {
        if ($this->holidays->isHoliday($date)) {
            return false;
        }
        $weekday = $date->dayOfWeekIso;
        if ($this->defaultSchedule()->kindOn($weekday)->isWorking()) {
            return true;
        }
        $inUse = WorkWeekAssignment::query()->on($date->toDateString())->distinct()->pluck('work_week_schedule_id');

        return collect($this->schedules())->only($inUse->all())
            ->contains(fn (WorkWeekSchedule $schedule): bool => $schedule->kindOn($weekday)->isWorking());
    }

    /**
     * When the working day ends on $date for each schedule someone works on
     * that day (ADR 0048): "HH:MM", or null for a schedule without hours.
     * Empty on a public holiday or when nobody works. Jobs that act at the
     * end of the working day use it to know when the first one ends.
     *
     * @return list<?string>
     */
    public function closingTimesOn(Carbon $date): array
    {
        if ($this->holidays->isHoliday($date)) {
            return [];
        }
        $weekday = $date->dayOfWeekIso;
        $inUse = WorkWeekAssignment::query()->on($date->toDateString())->distinct()->pluck('work_week_schedule_id');
        $schedules = collect($this->schedules())->only($inUse->all())->values()->push($this->defaultSchedule());

        return $schedules
            ->filter(fn (WorkWeekSchedule $schedule): bool => $schedule->kindOn($weekday)->isWorking())
            ->map(function (WorkWeekSchedule $schedule) use ($weekday): ?string {
                $segments = $schedule->segmentsOn($weekday);

                return $segments === [] ? null : (string) end($segments)[1];
            })
            ->unique()->values()->all();
    }

    /**
     * Warm the caches for many subjects at once (reports over many employees).
     *
     * @param  list<string>  $employeeIds
     * @param  list<string>  $unitIds
     * @param  list<string>  $organizationIds
     */
    public function preload(array $employeeIds = [], array $unitIds = [], array $organizationIds = []): void
    {
        $subjects = [
            WorkWeekAssignment::SUBJECT_EMPLOYEE => $employeeIds,
            WorkWeekAssignment::SUBJECT_UNIT => $unitIds,
            WorkWeekAssignment::SUBJECT_ORGANIZATION => $organizationIds,
        ];

        if ($organizationIds !== []) {
            OrganizationUnit::query()->withTrashed()->whereIn('organization_id', array_values(array_unique($organizationIds)))
                ->get(['id', 'parent_unit_id'])
                ->each(function (OrganizationUnit $unit) use (&$subjects): void {
                    $this->unitParents[(string) $unit->id] = $unit->parent_unit_id !== null ? (string) $unit->parent_unit_id : null;
                    $subjects[WorkWeekAssignment::SUBJECT_UNIT][] = (string) $unit->id;
                });
        }

        foreach ($subjects as $type => $ids) {
            $missing = array_values(array_filter(array_unique($ids), fn (string $id): bool => ! isset($this->assignments[$type.':'.$id])));
            if ($missing === []) {
                continue;
            }
            foreach ($missing as $id) {
                $this->assignments[$type.':'.$id] = [];
            }
            foreach (array_chunk($missing, 500) as $chunk) {
                WorkWeekAssignment::query()->where('subject_type', $type)->whereIn('subject_id', $chunk)
                    ->orderByDesc('effective_from')->orderByDesc('id')->get()
                    ->each(function (WorkWeekAssignment $assignment) use ($type): void {
                        $this->assignments[$type.':'.$assignment->subject_id][] = $assignment;
                    });
            }
        }
    }

    /** Drop every cached lookup, after schedules or assignments change. */
    public function forget(): void
    {
        $this->default = null;
        $this->schedules = null;
        $this->assignments = [];
        $this->unitParents = [];
        $this->employeePlaces = [];
    }

    /** @return array<int, WorkWeekSchedule> */
    public function schedules(): array
    {
        return $this->schedules ??= WorkWeekSchedule::query()->get()->keyBy('id')->all();
    }

    /** @return array{organization_id: ?string, organization_unit_id: ?string} */
    public function employeePlace(string $employeeId): array
    {
        if (isset($this->employeePlaces[$employeeId])) {
            return $this->employeePlaces[$employeeId];
        }

        $assignmentId = DB::table('employees')->where('id', $employeeId)->value('current_assignment_id');
        $assignment = $assignmentId !== null
            ? EmployeeAssignment::query()->whereKey($assignmentId)->first(['organization_id', 'organization_unit_id'])
            : null;

        return $this->employeePlaces[$employeeId] = [
            'organization_id' => $assignment?->organization_id !== null ? (string) $assignment->organization_id : null,
            'organization_unit_id' => $assignment?->organization_unit_id !== null ? (string) $assignment->organization_unit_id : null,
        ];
    }

    /** @return array{schedule: WorkWeekSchedule, source: string, assignment: WorkWeekAssignment} */
    private function found(WorkWeekAssignment $assignment, string $source): array
    {
        $schedule = $this->schedules()[$assignment->work_week_schedule_id] ?? $assignment->schedule;

        return ['schedule' => $schedule ?? $this->defaultSchedule(), 'source' => $source, 'assignment' => $assignment];
    }

    private function assignmentOn(string $type, string $id, string $date): ?WorkWeekAssignment
    {
        if (! isset($this->assignments[$type.':'.$id])) {
            $this->preload(
                $type === WorkWeekAssignment::SUBJECT_EMPLOYEE ? [$id] : [],
                $type === WorkWeekAssignment::SUBJECT_UNIT ? [$id] : [],
            );
            if ($type === WorkWeekAssignment::SUBJECT_ORGANIZATION) {
                $this->assignments[$type.':'.$id] = WorkWeekAssignment::query()->where('subject_type', $type)->where('subject_id', $id)
                    ->orderByDesc('effective_from')->orderByDesc('id')->get()->all();
            }
        }

        foreach ($this->assignments[$type.':'.$id] as $assignment) {
            if ($assignment->coversDate($date)) {
                return $assignment;
            }
        }

        return null;
    }

    private function parentUnit(string $unitId): ?string
    {
        if (! array_key_exists($unitId, $this->unitParents)) {
            $parent = OrganizationUnit::query()->withTrashed()->whereKey($unitId)->value('parent_unit_id');
            $this->unitParents[$unitId] = $parent !== null ? (string) $parent : null;
        }

        return $this->unitParents[$unitId];
    }
}
