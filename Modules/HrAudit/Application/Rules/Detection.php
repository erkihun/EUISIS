<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

/** One thing an automatic check noticed: what it is about, where, and the facts behind it. */
final class Detection
{
    /** @param array<string, mixed> $detail */
    public function __construct(
        public readonly string $subjectKey,
        public readonly ?string $organizationId,
        public readonly ?string $employeeId,
        public readonly array $detail = [],
    ) {}

    /** @param array<string, mixed> $detail */
    public static function employee(string $employeeId, ?string $organizationId, array $detail = []): self
    {
        return new self('employee:'.$employeeId, $organizationId, $employeeId, $detail);
    }
}
