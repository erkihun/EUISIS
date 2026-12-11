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
    /** Recorded by the system: the employee holds an assignment that names no position. */
    case Unassigned = 'unassigned';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }

    /**
     * The reasons a person chooses on the decision form.
     *
     * @return list<string>
     */
    public static function selectable(): array
    {
        return array_values(array_filter(self::values(), fn (string $value): bool => $value !== self::Unassigned->value));
    }
}
