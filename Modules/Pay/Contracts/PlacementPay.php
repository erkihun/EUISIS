<?php

declare(strict_types=1);

namespace Modules\Pay\Contracts;

use App\Models\Employee;
use App\Models\User;

/**
 * What a placement does to pay (ADR 0071, decision 7): placed on a higher
 * grade the employee gets the higher pay, placed on the same or a lower grade
 * the pay line is kept.
 */
interface PlacementPay
{
    public const RAISED = 'raised';

    public const KEPT = 'kept';

    public const NOT_CHECKED = 'not_checked';

    /**
     * @return string RAISED when a new pay line was opened, KEPT when the pay
     *                line stays, NOT_CHECKED when there is no pay line or the
     *                scale in force does not carry the position's grade
     *
     * When the placement is in another institution, $payerOrganizationId names
     * it (ADR 0071, decision 14): the line written, or a line that carries the
     * same grade, step and salary, is paid by that institution from the day of
     * placement, and the allowance lines of the institution left end the day
     * before.
     */
    public function onPlacement(Employee $employee, ?string $positionGrade, string $date, User $actor, ?string $payerOrganizationId = null): string;
}
