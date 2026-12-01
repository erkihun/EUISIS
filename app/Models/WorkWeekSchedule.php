<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkDayKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named work week (ADR 0046): for each ISO weekday (1 = Monday) a full
 * day, a half day or a rest day. Schedules are assigned to institutions,
 * units or single employees through WorkWeekAssignment; one schedule is the
 * platform default used where nothing is assigned.
 *
 *
 * A schedule may also carry its working hours (ADR 0048): for each working
 * day one or two periods, morning and afternoon, as "HH:MM" pairs in the
 * business timezone. Hours are optional; a schedule without them still
 * counts days, and nothing is calculated in hours for the people on it.
 *
 * @property array<string, string> $days
 * @property array<string, list<array{0: string, 1: string}>>|null $hours
 */
class WorkWeekSchedule extends Model
{
    public const WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];

    protected $fillable = ['code', 'name_en', 'name_am', 'days', 'hours', 'is_default', 'counts_statutory_deadlines', 'is_active', 'created_by', 'updated_by'];

    protected $casts = [
        'days' => 'array',
        'hours' => 'array',
        'is_default' => 'boolean',
        'counts_statutory_deadlines' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function assignments(): HasMany
    {
        return $this->hasMany(WorkWeekAssignment::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function kindOn(int $isoWeekday): WorkDayKind
    {
        return WorkDayKind::tryFrom((string) ($this->days[(string) $isoWeekday] ?? '')) ?? WorkDayKind::Rest;
    }

    /** @return list<int> ISO weekdays that are full or half working days */
    public function workingWeekdays(): array
    {
        return array_values(array_filter(self::WEEKDAYS, fn (int $day): bool => $this->kindOn($day)->isWorking()));
    }

    public function displayName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return (string) ($locale === 'am' && filled($this->name_am) ? $this->name_am : $this->name_en);
    }

    /**
     * The days array from a weekday => kind map, every weekday present.
     *
     * @param  array<int|string, string>  $days
     * @return array<string, string>
     */
    public static function normalizeDays(array $days): array
    {
        $normalized = [];
        foreach (self::WEEKDAYS as $day) {
            $normalized[(string) $day] = (WorkDayKind::tryFrom((string) ($days[$day] ?? $days[(string) $day] ?? '')) ?? WorkDayKind::Rest)->value;
        }

        return $normalized;
    }

    /** Were working hours entered for this schedule? */
    public function hasHours(): bool
    {
        return is_array($this->hours) && $this->hours !== [];
    }

    /**
     * The working periods of a weekday, earliest first; none on a rest day
     * or when the schedule has no hours.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function segmentsOn(int $isoWeekday): array
    {
        if (! $this->hasHours() || ! $this->kindOn($isoWeekday)->isWorking()) {
            return [];
        }

        return array_values(array_map(
            static fn (array $segment): array => [(string) $segment[0], (string) $segment[1]],
            array_filter((array) ($this->hours[(string) $isoWeekday] ?? []), static fn (mixed $segment): bool => is_array($segment) && count($segment) === 2),
        ));
    }

    /** Minutes worked on a weekday; null when the schedule has no hours. */
    public function minutesOn(int $isoWeekday): ?int
    {
        if (! $this->hasHours()) {
            return null;
        }

        return array_sum(array_map(static fn (array $segment): int => self::minutesBetween($segment[0], $segment[1]), $this->segmentsOn($isoWeekday)));
    }

    /** Minutes worked in one week; null when the schedule has no hours. */
    public function weeklyMinutes(): ?int
    {
        if (! $this->hasHours()) {
            return null;
        }

        return array_sum(array_map(fn (int $day): int => (int) $this->minutesOn($day), self::WEEKDAYS));
    }

    /** Minutes of [$from, $to) that fall inside the weekday's working periods. */
    public function minutesWithin(int $isoWeekday, string $from, string $to): int
    {
        $minutes = 0;
        foreach ($this->segmentsOn($isoWeekday) as [$start, $end]) {
            $minutes += max(0, self::minutesBetween(max($start, $from), min($end, $to)));
        }

        return $minutes;
    }

    /** Minutes from one "HH:MM" to a later one on the same day; negative when $to is earlier. */
    public static function minutesBetween(string $from, string $to): int
    {
        return self::clockMinutes($to) - self::clockMinutes($from);
    }

    public static function clockMinutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time) + [0, 0]);

        return $hours * 60 + $minutes;
    }

    /**
     * The hours array from a weekday => periods map: rest days dropped,
     * blank periods dropped, periods in clock order. Null when nothing was
     * entered at all.
     *
     * @param  array<int|string, mixed>  $hours
     * @param  array<string, string>  $days  normalized day kinds
     * @return array<string, list<array{0: string, 1: string}>>|null
     */
    public static function normalizeHours(array $hours, array $days): ?array
    {
        $normalized = [];
        foreach (self::WEEKDAYS as $day) {
            if (! (WorkDayKind::tryFrom($days[(string) $day] ?? '') ?? WorkDayKind::Rest)->isWorking()) {
                continue;
            }
            $segments = [];
            foreach ((array) ($hours[$day] ?? $hours[(string) $day] ?? []) as $segment) {
                $from = is_array($segment) ? trim((string) ($segment[0] ?? '')) : '';
                $to = is_array($segment) ? trim((string) ($segment[1] ?? '')) : '';
                if ($from !== '' || $to !== '') {
                    $segments[] = [substr($from, 0, 5), substr($to, 0, 5)];
                }
            }
            usort($segments, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
            if ($segments !== []) {
                $normalized[(string) $day] = $segments;
            }
        }

        return $normalized === [] ? null : $normalized;
    }
}
