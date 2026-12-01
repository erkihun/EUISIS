<?php

declare(strict_types=1);

namespace Modules\Court\Contracts;

use App\Models\User;

/**
 * What an employee's assignment in the court's work unit gives their account
 * (ADR 0049): while the assignment is in force and the employee is still placed
 * in the work unit, the permissions of the matching default court role.
 */
interface CourtWorkUnitSeats
{
    /**
     * Permissions the account holds through its employee's court assignment; empty without one.
     *
     * @return list<string>
     */
    public function permissionsFor(User $user): array;

    /**
     * The court responsibilities the account's employee holds today.
     *
     * @return list<string>
     */
    public function responsibilitiesOf(User $user): array;

    /** Forget what was resolved, after an assignment or the work unit changes. */
    public function flush(): void;
}
