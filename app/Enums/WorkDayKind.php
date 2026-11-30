<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What one weekday is in a work week schedule (ADR 0046): a full working
 * day, a half day (morning only), or a rest day.
 */
enum WorkDayKind: string
{
    case Full = 'full';
    case Half = 'half';
    case Rest = 'rest';

    /** Share of a working day: 1 for a full day, 0.5 for a half day, 0 for a rest day. */
    public function weight(): float
    {
        return match ($this) {
            self::Full => 1.0,
            self::Half => 0.5,
            self::Rest => 0.0,
        };
    }

    public function isWorking(): bool
    {
        return $this !== self::Rest;
    }
}
