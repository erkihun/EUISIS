<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts;

use Modules\IdCards\Contracts\Data\NfcScanResolution;

/**
 * Which card an NFC credential names, for a scan made by a signed-in attendant
 * (cafeteria till, transport boarding). Only the credential is checked here;
 * card, employee and service rules belong to the service that asked.
 */
interface NfcCardScans
{
    public function resolveForAttendedScan(string $credentialReference): NfcScanResolution;
}
