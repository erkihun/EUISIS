<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Services;

use Carbon\CarbonInterface;

/**
 * How long a card lasts and how far ahead its holder is told it is ending
 * (config/id_cards.php, ADR 0074). A value that makes no sense — missing, not
 * a number, zero, or absurdly long — falls back to the built-in one rather
 * than issuing a card that ends today or never.
 */
final class CardValidity
{
    public const DEFAULT_YEARS = 2;

    public const DEFAULT_REMINDER_DAYS = 30;

    private const MAX_YEARS = 10;

    private const MAX_REMINDER_DAYS = 365;

    /** Years a new card is valid for. */
    public function years(): int
    {
        $years = config('id_cards.validity_years');

        return is_numeric($years) && (int) $years >= 1 && (int) $years <= self::MAX_YEARS
            ? (int) $years
            : self::DEFAULT_YEARS;
    }

    /** The valid-until date of a card approved at $from (now, when not given). */
    public function expiresAt(?CarbonInterface $from = null): CarbonInterface
    {
        return ($from ?? now())->copy()->addYears($this->years());
    }

    /** Days before the valid-until date that the holder is reminded. */
    public function reminderDays(): int
    {
        $days = config('id_cards.renewal_reminder_days');

        return is_numeric($days) && (int) $days >= 1 && (int) $days <= self::MAX_REMINDER_DAYS
            ? (int) $days
            : self::DEFAULT_REMINDER_DAYS;
    }
}
