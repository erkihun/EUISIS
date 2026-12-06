<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Persistence\Models;

/**
 * Inside an institution, the work unit a unit's reports pass through next on
 * the way to the institution's report follow-up unit. One route leaves each
 * unit. Routes between institutions are the structure's reporting lines.
 */
final class ReportRoute extends ReportingModel
{
    /** Paths are never followed further than this; saving refuses loops, this only guards old data. */
    public const MAX_HOPS = 30;

    protected $table = 'reporting_routes';

    /** The unit a unit's reports go through next; null when they go straight to the follow-up unit. */
    public static function nextUnit(string $unitId): ?string
    {
        $next = self::query()->where('from_id', $unitId)->value('to_id');

        return $next === null ? null : (string) $next;
    }

    /**
     * Every unit whose reports pass through one of these units on their way,
     * directly or further back. The given units themselves are not included.
     *
     * @param  list<string>  $unitIds
     * @return list<string>
     */
    public static function upstreamOf(array $unitIds): array
    {
        $found = [];
        $frontier = $unitIds;
        for ($hop = 0; $frontier !== [] && $hop < self::MAX_HOPS; $hop++) {
            $senders = self::query()->whereIn('to_id', $frontier)->pluck('from_id')->map(strval(...))->all();
            $frontier = array_values(array_diff($senders, $found, $unitIds));
            $found = [...$found, ...$frontier];
        }

        return array_values(array_unique($found));
    }

    /**
     * Follows the routes from a unit: the units reached, in order, not
     * including the start.
     *
     * @return list<string>
     */
    public static function pathFrom(string $unitId): array
    {
        $path = [];
        $current = $unitId;
        for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
            $next = self::query()->where('from_id', $current)->value('to_id');
            if ($next === null || $next === $unitId || in_array($next, $path, true)) {
                break;
            }
            $path[] = $current = (string) $next;
        }

        return $path;
    }
}
