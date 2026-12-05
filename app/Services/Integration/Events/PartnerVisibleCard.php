<?php

declare(strict_types=1);

namespace App\Services\Integration\Events;

/**
 * Marks the model whose saves become `id_card.*` integration events
 * (MasterDataEventProjector). The ID card module's card model carries it, so
 * the projector needs no knowledge of that module. The projector reads
 * public_card_uuid, employee_id, status, is_current, issued_at, expires_at,
 * revoked_at and qr_status.
 */
interface PartnerVisibleCard {}
