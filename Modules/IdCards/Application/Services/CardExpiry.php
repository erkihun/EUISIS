<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use Illuminate\Support\Facades\DB;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\IdCard;

/**
 * Keeps card records in step with the date printed on them (ADR 0074).
 *
 * Every check already refuses a card past its valid-until date
 * (IdCardCredentialStatus), so nothing here decides whether a card works.
 * What it does: the record becomes Expired — the status a renewal request
 * starts from — and the holder hears about it, once ahead of the date and
 * once on it.
 *
 * A card stays its holder's current card when it expires: the portal goes on
 * showing it, as expired. Cards that ended another way (lost, damaged,
 * revoked, replaced) are left as they are.
 */
final readonly class CardExpiry
{
    /** Cards the date can end. */
    private const LIVE = [CardStatus::Active, CardStatus::Suspended, CardStatus::Issued, CardStatus::Printed, CardStatus::PendingPrint];

    /** Cards in their holder's hands, worth a reminder. */
    private const HELD = [CardStatus::Active, CardStatus::Issued];

    public function __construct(
        private CardValidity $validity,
        private EmployeePortalNotifier $notifier,
        private WriteAuditLogAction $audit,
    ) {}

    /** Marks every live card whose date has passed as Expired. Returns how many. */
    public function expireDue(): int
    {
        $expired = 0;
        IdCard::query()
            ->whereIn('status', array_map(fn (CardStatus $status): string => $status->value, self::LIVE))
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById(200, function ($cards) use (&$expired): void {
                foreach ($cards as $card) {
                    $expired += $this->expire($card) ? 1 : 0;
                }
            });

        return $expired;
    }

    /** Tells each holder, once, whose card ends within the reminder window. Returns how many. */
    public function remindUpcoming(): int
    {
        $reminded = 0;
        IdCard::query()
            ->whereIn('status', array_map(fn (CardStatus $status): string => $status->value, self::HELD))
            ->where('is_current', true)
            ->whereNull('expiry_reminded_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addDays($this->validity->reminderDays()))
            ->chunkById(200, function ($cards) use (&$reminded): void {
                foreach ($cards as $card) {
                    // Marked first: a notice that fails to send is not worth a second one every night.
                    $claimed = IdCard::query()->whereKey($card->getKey())->whereNull('expiry_reminded_at')
                        ->update(['expiry_reminded_at' => now()]);
                    if ($claimed === 1) {
                        $this->notifier->cardExpiring($card);
                        $reminded++;
                    }
                }
            });

        return $reminded;
    }

    private function expire(IdCard $card): bool
    {
        $from = DB::transaction(function () use ($card): ?CardStatus {
            // Re-read under a lock: an officer may have ended the card another way meanwhile.
            $locked = IdCard::query()->whereKey($card->getKey())->lockForUpdate()->first();
            if ($locked === null || ! in_array($locked->status, self::LIVE, true) || ! $locked->expires_at?->isPast()) {
                return null;
            }
            $from = $locked->status;
            $locked->update(['status' => CardStatus::Expired]);
            $locked->loadMissing('employee.currentAssignment');
            $this->audit->execute(
                AuditEventType::CardExpired,
                null,
                $locked,
                $locked->employee?->currentAssignment?->organization_id,
                ['status' => $from->value],
                ['status' => CardStatus::Expired->value],
                'The valid-until date passed.',
            );

            return $from;
        });

        if ($from === null) {
            return false;
        }
        $this->notifier->cardExpired($card);

        return true;
    }
}
