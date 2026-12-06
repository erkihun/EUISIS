<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\Data;

/** An employee's current card, without anything that could verify it. */
final readonly class EmployeeCardSummary
{
    /**
     * @param  list<string>  $reprintReasons  the changed field keys
     * @param  array<string, mixed>  $printedFields  the values on the last printed card
     */
    public function __construct(
        public string $cardNumber,
        public ?string $status,
        public bool $isActive,
        public ?string $issuedAt,
        public ?string $activatedAt,
        public ?string $expiresAt,
        public bool $reprintRequired,
        public array $reprintReasons,
        public array $printedFields,
        public bool $snapshotAvailable,
    ) {}
}
