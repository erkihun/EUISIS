<?php

declare(strict_types=1);

namespace Modules\Pay\Contracts;

use Modules\Pay\Contracts\Data\PayFigure;

/**
 * The Pay module's answer to other modules (ADR 0054, decision 9): the basic
 * salary of an employee on a date. Work experience prints it, secondment
 * and transfer read it. Null when no pay line covers the date.
 */
interface EmployeePayLookup
{
    public function basicSalaryOn(string $employeeId, string $date): ?PayFigure;

    /**
     * The same answer for many employees in one query, for lists.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, PayFigure> keyed by employee id; employees without a line are left out
     */
    public function basicSalariesOn(array $employeeIds, string $date): array;
}
