<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\Data;

/** What the service answered for a card at a terminal. */
final readonly class TerminalServiceOutcome
{
    public function __construct(
        public bool $allowed,
        /** The service's own reason code when refused. */
        public string $reason,
        /** True when this same request was already served. */
        public bool $duplicate = false,
        public ?string $transactionReference = null,
    ) {}

    public static function notAllowed(): self
    {
        return new self(false, 'SERVICE_NOT_ALLOWED');
    }
}
