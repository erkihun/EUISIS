<?php

declare(strict_types=1);

namespace Modules\Training\Contracts;

/**
 * The trainings an employee finished (ADR 0069), for other modules that show
 * an employee's record. The module's tables stay private.
 */
interface EmployeeTrainingHistory
{
    /**
     * Newest first.
     *
     * @return list<array{title: string, category: string, starts_on: string, ends_on: string, days_attended: int|null, certificate_number: string|null}>
     */
    public function completedFor(string $employeeId): array;
}
