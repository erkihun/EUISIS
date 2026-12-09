<?php

declare(strict_types=1);

namespace App\Enums;

/** Why an employee was left without a position (ADR 0071). */
enum FloatingReason: string
{
    case Restructuring = 'restructuring';
    case PositionAbolished = 'position_abolished';
    case PositionsMerged = 'positions_merged';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
