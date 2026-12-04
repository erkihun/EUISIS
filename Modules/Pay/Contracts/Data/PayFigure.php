<?php

declare(strict_types=1);

namespace Modules\Pay\Contracts\Data;

/**
 * What another module may know about an employee's pay on a date: the basic
 * salary, its grade and step, the paying institution and the currency.
 * Allowances and deductions stay inside the Pay module.
 */
final class PayFigure
{
    public function __construct(
        public readonly string $basicSalary,
        public readonly ?string $grade,
        public readonly ?int $stepNo,
        public readonly string $organizationId,
        public readonly string $currency,
        public readonly string $effectiveFrom,
        public readonly ?string $effectiveTo,
    ) {}
}
