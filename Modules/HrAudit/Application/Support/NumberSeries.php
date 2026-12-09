<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Gives audits and findings their running number ("HA-000012", "HF-000340").
 * The last row is locked while the next number is taken; should two requests
 * still take the same one, the unique index refuses the second and it tries
 * again. Works the same on MySQL and PostgreSQL (no aggregate under a lock).
 */
final class NumberSeries
{
    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @param  array<string, mixed>  $attributes
     * @return T
     */
    public static function create(string $model, string $prefix, array $attributes): Model
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(static function () use ($model, $prefix, $attributes): Model {
                    $last = $model::query()->orderByDesc('number')->lockForUpdate()->value('number');
                    $next = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix) + 1)) + 1;

                    return $model::query()->create([...$attributes, 'number' => sprintf('%s-%06d', $prefix, $next)]);
                });
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= 5) {
                    throw $exception;
                }
            }
        }
    }
}
