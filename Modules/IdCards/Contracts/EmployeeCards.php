<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts;

use Modules\IdCards\Contracts\Data\EmployeeCardSummary;

/**
 * An employee's card as other parts of the system need it: what My Portal
 * shows, and the two things a change of assignment asks of the card office.
 */
interface EmployeeCards
{
    /** The employee's current card, or null when none was ever made. */
    public function current(string $employeeId): ?EmployeeCardSummary;

    /**
     * Compares the printed card with the employee's details as they are now
     * and marks the card for reprint when a printed field changed.
     */
    public function reviewPrintedDetails(string $employeeId): void;

    /**
     * Opens a card request for a reprint (owner command). An approved request
     * goes straight to the print queue; otherwise it waits for verification.
     */
    public function requestReprint(string $employeeId, string $assignmentId, string $requestedByUserId, string $reason, bool $approved): void;

    /**
     * The audit-log subjects of this employee's cards: stored type name =>
     * card ids. Covers the names used before and after the module moved.
     *
     * @return array<string, list<string>>
     */
    public function auditSubjects(string $employeeId): array;
}
