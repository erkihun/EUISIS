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
 * @property array<string, string> $days
 */
class WorkWeekSchedule extends Model
{
    public const WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];

    protected $fillable = ['code', 'name_en', 'name_am', 'days', 'is_default', 'is_active', 'created_by', 'updated_by'];

    protected $casts = [
        'days' => 'array',
        'is_default' => 'boolean',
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
}
