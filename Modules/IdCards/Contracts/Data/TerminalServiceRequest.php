<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\Data;

/** A verified card at a registered terminal, asking for a service. */
final readonly class TerminalServiceRequest
{
    public function __construct(
        public string $cardId,
        public string $terminalId,
        public ?string $servicePointId,
        public ?string $cafeteriaId,
        public string $serviceTypeCode,
        /** True to record the service, false to ask only whether it is allowed. */
        public bool $record,
        public ?string $reference,
        public string $usageMode,
    ) {}
}
