<?php

declare(strict_types=1);

namespace Modules\Attendance\Application\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Time as attendance reads it (ADR 0062): instants are stored in UTC, the
 * working day is the civil date in Addis Ababa, and the day's hours
 * ("HH:MM") are Addis Ababa clock times.
 */
class AttendanceClock
{
    public const TIMEZONE = 'Africa/Addis_Ababa';

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE);
    }

    public function today(): string
    {
        return $this->now()->toDateString();
    }

    /** The civil date in Addis Ababa of an instant. */
    public function workDateOf(DateTimeInterface $instant): string
    {
        return CarbonImmutable::instance($instant)->setTimezone(self::TIMEZONE)->toDateString();
    }

    /** The instant of an Addis Ababa clock time on a civil date. */
    public function at(string $date, string $hhmm): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$hhmm, self::TIMEZONE)->startOfMinute();
    }

    /** The Addis Ababa clock time ("HH:MM") of an instant. */
    public function clockOf(?DateTimeInterface $instant): ?string
    {
        return $instant === null ? null : CarbonImmutable::instance($instant)->setTimezone(self::TIMEZONE)->format('H:i');
    }

    /** The value when it is a real civil date written "Y-m-d", else null. */
    public static function validDate(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return null;
        }
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed !== false && $parsed->toDateString() === $value ? $value : null;
    }

    /** Whole minutes from $from to $to; negative when $to is earlier. */
    public function minutesBetween(DateTimeInterface $from, DateTimeInterface $to): int
    {
        return intdiv($to->getTimestamp() - $from->getTimestamp(), 60);
    }
}
