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

    /**
     * Minutes the employee works on the date (ADR 0048): 0 on a rest day or
     * a public holiday, null when no working hours were entered for their
     * work week.
     */
    public function dayMinutes(string $employeeId, string $date): ?int;

    /**
     * The employee's working periods on the date, "HH:MM" pairs, earliest
     * first; empty when they do not work or no hours were entered.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function daySegments(string $employeeId, string $date): array;
}
