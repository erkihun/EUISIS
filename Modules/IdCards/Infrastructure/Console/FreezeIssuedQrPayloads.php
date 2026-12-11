<?php

declare(strict_types=1);

namespace Modules\IdCards\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\IdCards\Application\Services\CardQrPayloadService;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\IdCard;

/**
 * Keeps the QR text of every card already in circulation (ADR 0073).
 *
 * A card's text is kept the first time it is rendered after it leaves the
 * print queue. Cards printed before that rule existed have nothing kept yet,
 * so this is run once at go-live, and before any change to APP_URL, the short
 * QR domain or QR signing, while the settings still match what was printed.
 */
class FreezeIssuedQrPayloads extends Command
{
    protected $signature = 'id-cards:freeze-qr-payloads
        {--dry-run : Count the cards without keeping anything}
        {--readdress : After a deliberate move to a new address, give every card in circulation the present address; the card reference stays the same}';

    protected $description = 'Keep the QR text of cards already in circulation, so later setting changes cannot alter it';

    public function handle(CardQrPayloadService $qrPayload): int
    {
        $readdress = (bool) $this->option('readdress');

        $query = IdCard::query()
            ->when(! $readdress, fn ($q) => $q->whereNull('qr_frozen_payload'))
            ->where(fn ($q) => $q
                ->where('status', '!=', CardStatus::PendingPrint->value)
                ->orWhereNotNull('printed_at')
                ->orWhereNotNull('issued_at')
                ->orWhereNotNull('activated_at'));

        $count = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info($readdress
                ? "{$count} card(s) in circulation would be given the address {$qrPayload->qrBaseUrl()}"
                : "{$count} card(s) in circulation have no kept QR text. Address they would be kept with: {$qrPayload->qrBaseUrl()}");

            return self::SUCCESS;
        }

        $kept = 0;
        $query->chunkById(500, function ($cards) use ($qrPayload, $readdress, &$kept): void {
            foreach ($cards as $card) {
                if ($readdress) {
                    // Only the address in front of the reference is made anew;
                    // the reference and its signature are the card's own.
                    $card->forceFill(['qr_frozen_payload' => null])->saveQuietly();
                }
                $qrPayload->buildStableQrUrl($card);
                $kept++;
            }
        });

        $this->info("Kept the QR text of {$kept} card(s), with the address {$qrPayload->qrBaseUrl()}.");

        return self::SUCCESS;
    }
}
