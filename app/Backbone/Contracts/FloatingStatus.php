<?php

declare(strict_types=1);

namespace App\Backbone\Contracts;

/**
 * Whether an employee is floating on a day: taken off a position by a
 * structure change and not yet placed on another (ADR 0071). Pay reads it to
 * leave allowances out; lists read it to mark the employee.
 */
interface FloatingStatus
{
    public function isFloatingOn(string $employeeId, string $date): bool;

    /**
     * The same answer for many employees in one query.
     *
     * @param  list<string>  $employeeIds
     * @return list<string> the ids among them that are floating on the day
     */
    public function floatingAmong(array $employeeIds, string $date): array;
}
