<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts;

/**
 * Owner commands for the Core's "delete a mistaken registration": the card
 * office says whether the employee's cards are a history, and removes the
 * request and unprinted card that were part of the mistake.
 */
interface MistakenRegistrationCards
{
    /**
     * True once a card has left "waiting for print": printed, put in a print
     * batch, issued, verified, given an NFC credential or replaced.
     */
    public function hasHistory(string $employeeId): bool;

    /** Cards and requests point at each other: clears those pointers so both can go. */
    public function untie(string $employeeId): void;

    /**
     * Unties and deletes the employee's card requests and cards. Call inside
     * the deletion's transaction.
     *
     * @return array{card_requests: int, cards: int}
     */
    public function remove(string $employeeId): array;
}
