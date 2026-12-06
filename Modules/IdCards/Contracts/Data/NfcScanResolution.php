<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\Data;

/** The card an NFC credential names, or why it names none. */
final readonly class NfcScanResolution
{
    public function __construct(
        public ?string $cardId,
        public ?string $publicCardUuid,
        public ?string $reason,
    ) {}
}
