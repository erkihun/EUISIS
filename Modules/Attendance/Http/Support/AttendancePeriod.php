<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Modules\Attendance\Application\Services\AttendanceClock;

/**
 * The period a page shows: ?from=&to= civil dates, at most 62 days, never
 * after today. Default: the last 30 days up to today. Calendar-neutral: the
 * pages show the dates in the reader's calendar.
 */
final readonly class AttendancePeriod
{
    public const MAX_DAYS = 62;

    private function __construct(public string $from, public string $to) {}

    public static function from(Request $request, string $today, int $defaultDays = 30): self
    {
        $to = self::date($request->query('to')) ?? $today;
        $to = $to > $today ? $today : $to;
        $from = self::date($request->query('from')) ?? CarbonImmutable::parse($to)->subDays($defaultDays - 1)->toDateString();
        if ($from > $to) {
            $from = $to;
        }
        $earliest = CarbonImmutable::parse($to)->subDays(self::MAX_DAYS - 1)->toDateString();

        return new self($from < $earliest ? $earliest : $from, $to);
    }

    public static function date(mixed $value): ?string
    {
        return AttendanceClock::validDate($value);
    }

    /** @return array{from: string, to: string} */
    public function toArray(): array
    {
        return ['from' => $this->from, 'to' => $this->to];
    }
}
