<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\IdCard;

/**
 * Manages the stable public QR reference printed on physical ID cards.
 *
 * Security contract:
 * - public_card_uuid is a safe, opaque reference — not the card's primary key.
 * - QR URL resolves to /verify/card/{public_card_uuid} (public read-only page).
 * - Services are resolved dynamically at scan time; QR never encodes service data.
 * - QR is generated once and must NOT be regenerated when services are added.
 * - QR is regenerated only on explicit rotation (security event) or card replacement.
 */
final class CardQrPayloadService
{
    public function __construct(
        private readonly CardQrSigner $signer,
        private readonly QrCodeVersionResolver $versions,
    ) {}

    /**
     * The payload shape newly issued cards are stamped with.
     *
     * A card keeps the version it was issued under for life — the QR is already
     * printed on plastic, so its meaning cannot be changed retroactively.
     */
    public function currentPayloadVersion(): int
    {
        return (int) config('security.id_card_qr_payload_version', 1);
    }

    /**
     * Ensure the card has a stable public_card_uuid.
     * Idempotent — does nothing if one already exists.
     */
    public function ensurePublicReference(IdCard $card): void
    {
        if ($card->public_card_uuid !== null) {
            // Only backfill the version marker for a card issued before this
            // metadata existed. The reference itself is never re-issued.
            if ($card->qr_payload_version === null) {
                $card->update(['qr_payload_version' => 1]);
            }

            return;
        }

        $card->update([
            'public_card_uuid' => Str::uuid()->toString(),
            'qr_payload_version' => $this->currentPayloadVersion(),
            'qr_status' => 'active',
            'qr_issued_at' => now(),
        ]);
    }

    /**
     * Build the stable QR verification URL for printing on the physical card.
     * Always uses the configured APP_URL so the link works on the real domain.
     */
    public function buildStableQrUrl(IdCard $card): string
    {
        $this->ensurePublicReference($card);

        // A card in circulation keeps the QR text it was given (ADR 0073):
        // a later change of address, short domain or signing must not give a
        // card already in someone's hand a different QR.
        $kept = $this->keptPayload($card);
        if ($kept !== null) {
            return $kept;
        }

        $payload = $this->composePayload($card);
        $this->keepPayload($card, $payload);

        return $payload;
    }

    /**
     * Whether the card has left the print queue. From then on its QR text is
     * fixed; before that it follows the settings, so a card is printed with
     * whatever is current on the day.
     */
    public function inCirculation(IdCard $card): bool
    {
        return $card->printed_at !== null
            || $card->issued_at !== null
            || $card->activated_at !== null
            || ($card->status !== null && $card->status !== CardStatus::PendingPrint);
    }

    /**
     * The kept QR text, when the card is in circulation and the text still
     * names the card's present reference. A deliberate rotation gives the card
     * a new reference, so the old text no longer matches and a new one is made.
     */
    private function keptPayload(IdCard $card): ?string
    {
        $kept = $card->qr_frozen_payload;

        if (! is_string($kept) || $kept === '' || ! $this->inCirculation($card)) {
            return null;
        }

        $names = app(QrPayloadParser::class)->parse($kept);

        if ($names === null || strcasecmp($names, (string) $card->public_card_uuid) !== 0) {
            return null;
        }

        // The text may name an address that is no longer the configured one.
        app(QrPayloadSecurityValidator::class)->trustIssuedPayload($kept, (string) $card->public_card_uuid);

        return $kept;
    }

    private function keepPayload(IdCard $card, string $payload): void
    {
        if ($card->qr_frozen_payload === $payload) {
            return;
        }

        $card->forceFill(['qr_frozen_payload' => $payload])->saveQuietly();
    }

    /** The QR text as the present settings make it. */
    private function composePayload(IdCard $card): string
    {
        // Points at the OTP-gated Global ID Checker. The older
        // /verify/card/{uuid} page showed the organization and card number to
        // anyone who scanned, with no consent from the card holder.
        //
        // A dedicated short domain can be configured to keep the payload small,
        // which keeps the printed symbol's version low. Unset, this is exactly
        // the app URL and /id-checker path the cards already carry.
        $url = $this->qrBaseUrl().'/'.$card->public_card_uuid;
        $signature = $this->signatureFor($card);
        if ($signature === null) {
            return $url;
        }

        // The signature is a convenience for offline checkers; the reference
        // alone still verifies online. So a signed payload too long for the
        // card's symbol sizes falls back to the plain one instead of stopping
        // the print. A shorter base URL (ID_CARD_QR_BASE_URL) makes room.
        try {
            $this->versions->resolve($url.'/'.$signature);
        } catch (IdCardQrPayloadTooLongException) {
            Log::warning('ID card QR printed without its signature: the signed payload exceeds the largest allowed symbol.');

            return $url;
        }

        return $url.'/'.$signature;
    }

    /**
     * The verification origin and path the QR points at, without a trailing
     * slash. Falls back to the app URL so nothing changes until a short domain
     * is deliberately configured.
     */
    /**
     * The card's signature segment, made once and kept. An ECDSA signature
     * comes out different each time, and a printed QR must not change, so the
     * kept one is used for as long as one of the known keys verifies it — also
     * after the signing key is replaced. Null while signing is off.
     */
    private function signatureFor(IdCard $card): ?string
    {
        if (! $this->signer->enabled()) {
            return null;
        }

        $uuid = (string) $card->public_card_uuid;
        $kept = $card->qr_signature;
        if (is_string($kept) && $this->signer->verify($uuid, $kept)) {
            return $kept;
        }

        $signature = $this->signer->sign($uuid);
        $card->forceFill(['qr_signature' => $signature])->saveQuietly();

        return $signature;
    }

    public function qrBaseUrl(): string
    {
        $configured = trim((string) config('id_cards.qr.base_url', ''));

        if ($configured !== '') {
            $base = rtrim($configured, '/');

            // A short domain is paired with a short path, so the saving is not
            // given straight back by a long one.
            return config('id_cards.qr.short_url_enabled', false)
                ? $base.'/'.trim((string) config('id_cards.qr.short_path', 'c'), '/')
                : $base;
        }

        return rtrim((string) config('app.url'), '/').'/id-checker';
    }

    /**
     * Rotate the QR reference (security event — physically reprint the card).
     * Logs the rotation reason. Old public_card_uuid becomes invalid.
     */
    public function rotateQrReference(IdCard $card, User $actor, string $reason): void
    {
        // Rotation reprints the card, so the new reference carries whatever
        // payload shape is current.
        $card->update([
            'public_card_uuid' => Str::uuid()->toString(),
            'qr_payload_version' => $this->currentPayloadVersion(),
            'qr_status' => 'active',
            'qr_issued_at' => now(),
            'qr_rotated_at' => now(),
        ]);
    }

    /**
     * Record which QR symbol a card was last rendered with.
     *
     * Metadata only: it never participates in resolving a scan, and the card's
     * identity columns are not in the update. A card whose symbol has not
     * changed is left alone so a render does not touch the row.
     *
     * @param  array{version: int, ecc: string, model: int, capacity_bits: int, required_bits: int}  $symbol
     */
    public function recordRenderedSymbol(IdCard $card, array $symbol, string $payload): void
    {
        $hash = hash('sha256', $payload);

        if ($card->qr_version === $symbol['version']
            && $card->qr_error_correction === $symbol['ecc']
            && $card->qr_payload_hash === $hash) {
            return;
        }

        $card->update([
            'qr_model' => $symbol['model'],
            'qr_version' => $symbol['version'],
            'qr_error_correction' => $symbol['ecc'],
            'qr_payload_hash' => $hash,
        ]);
    }

    /**
     * Revoke the QR reference (card revoked / lost / replaced).
     * The card's qr_status is set to 'revoked' so scans fail immediately.
     */
    public function revokeQrReference(IdCard $card): void
    {
        $card->update(['qr_status' => 'revoked']);
    }

    /**
     * Resolve a card from a raw QR scan value.
     *
     * Delegates to QrPayloadParser so every terminal — cafeteria, transport,
     * provider — recognises exactly the same set of payload shapes, including
     * the /id-checker/{uuid} URL the cards actually print.
     */
    public function resolvePublicUuidFromScanValue(string $scanValue): ?string
    {
        return app(QrPayloadParser::class)->parse($scanValue);
    }
}
