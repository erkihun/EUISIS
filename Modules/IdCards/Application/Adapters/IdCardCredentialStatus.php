<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Adapters;

use App\Backbone\Contracts\CardCredentialStatus;
use App\Backbone\Data\CardCredential;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use Illuminate\Support\Str;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\IdCard;

final class IdCardCredentialStatus implements CardCredentialStatus
{
    /** The status of a card that is itself in order but whose holder is not active. */
    public const EMPLOYEE_INACTIVE = 'employee_inactive';

    public function forCardUuid(string $cardUuid): ?CardCredential
    {
        if (! Str::isUuid($cardUuid)) {
            return null;
        }

        $card = IdCard::query()->where('public_card_uuid', $cardUuid)->first();

        return $card === null ? null : $this->evaluate($card);
    }

    public function evaluate(IdCard $card): CardCredential
    {
        $isExpired = $card->expires_at !== null && $card->expires_at->isPast();
        $qrRevoked = $card->qr_status !== null && $card->qr_status !== 'active';

        // A card is the credential of someone who works here: it is refused
        // while its holder is not active, whatever the card's own state (ADR 0074).
        $holderActive = $this->holderIsActive($card);

        $valid = $card->status === CardStatus::Active
            && $card->revoked_at === null
            && ! $isExpired
            && ! $qrRevoked
            && (bool) $card->is_current
            && $holderActive;

        $status = match (true) {
            $card->status !== CardStatus::Active => $card->status->value,
            $card->revoked_at !== null || $qrRevoked => CardStatus::Revoked->value,
            $isExpired => CardStatus::Expired->value,
            ! $card->is_current => CardStatus::Replaced->value,
            ! $holderActive => self::EMPLOYEE_INACTIVE,
            default => CardStatus::Active->value,
        };

        return new CardCredential(
            cardRecordUuid: (string) $card->getKey(),
            cardUuid: $card->public_card_uuid,
            cardNumber: (string) $card->card_number,
            employeeUuid: (string) $card->employee_id,
            previousCardRecordUuid: $card->previous_card_id === null ? null : (string) $card->previous_card_id,
            valid: $valid,
            status: $status,
            isCurrent: (bool) $card->is_current,
            expiresAt: $card->expires_at?->toDateString(),
        );
    }

    /**
     * Reads the status from the loaded holder when it carries one; a relation
     * loaded with a column list that leaves the status out is asked again
     * rather than read as "not active".
     */
    private function holderIsActive(IdCard $card): bool
    {
        $employee = $card->relationLoaded('employee') ? $card->employee : null;
        $status = $employee !== null && array_key_exists('status', $employee->getAttributes())
            ? $employee->status
            : Employee::query()->whereKey($card->employee_id)->value('status');

        return $status === EmployeeStatus::Active;
    }
}
