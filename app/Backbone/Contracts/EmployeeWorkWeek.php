<?php

declare(strict_types=1);

namespace App\Backbone\Contracts;

/**
 * One employee's work week (ADR 0046): their own schedule, else their
 * unit's, else their institution's, else the platform default. Dates are
 * civil dates ("Y-m-d") in the business timezone.
 */
interface EmployeeWorkWeek
{
    /** 1.0 for a full working day, 0.5 for a half day, 0.0 for a rest day or a public holiday. */
    public function dayWeight(string $employeeId, string $date): float;
}
