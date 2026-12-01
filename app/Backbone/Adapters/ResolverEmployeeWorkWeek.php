<?php

declare(strict_types=1);

namespace App\Backbone\Adapters;

use App\Backbone\Contracts\EmployeeWorkWeek;
use App\Services\Calendar\WorkWeekResolver;

/** Employee work weeks through the work week schedules (ADR 0046). */
final readonly class ResolverEmployeeWorkWeek implements EmployeeWorkWeek
{
    public function __construct(private WorkWeekResolver $resolver) {}

    public function dayWeight(string $employeeId, string $date): float
    {
        return $this->resolver->employeeDayWeight($employeeId, $date);
    }

    public function dayMinutes(string $employeeId, string $date): ?int
    {
        return $this->resolver->employeeDayMinutes($employeeId, $date);
    }

    public function daySegments(string $employeeId, string $date): array
    {
        return $this->resolver->employeeDaySegments($employeeId, $date);
    }
}
