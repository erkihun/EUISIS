<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts;

use Modules\IdCards\Contracts\Data\DigitalCard;

/**
 * The digital copy of an employee's card, for the holder alone (My Portal).
 * It carries the same QR the printed card does, so it is never handed to a
 * page another person can open.
 */
interface DigitalCards
{
    /**
     * The employee's current card drawn for the screen, or null when there
     * is no current card or it is not active (lost, suspended, expired…).
     */
    public function forHolder(string $employeeId): ?DigitalCard;
}
