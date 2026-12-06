<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Queries;

use Modules\IdCards\Application\Services\Nfc\NfcCredentialService;
use Modules\IdCards\Contracts\Data\NfcScanResolution;
use Modules\IdCards\Contracts\NfcCardScans;

final class NfcCardScanResolver implements NfcCardScans
{
    public function __construct(private readonly NfcCredentialService $credentials) {}

    public function resolveForAttendedScan(string $credentialReference): NfcScanResolution
    {
        $resolved = $this->credentials->resolveForAttendedScan($credentialReference);
        $card = $resolved['card'];

        return new NfcScanResolution(
            $card === null ? null : (string) $card->getKey(),
            $card?->public_card_uuid,
            $card === null ? ($resolved['reason'] ?? 'nfc_credential_not_found') : null,
        );
    }
}
