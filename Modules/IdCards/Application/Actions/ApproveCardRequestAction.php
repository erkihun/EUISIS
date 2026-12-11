<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Actions;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\IdCards\Application\Services\CardRequestEligibility;
use Modules\IdCards\Application\Services\CardValidity;
use Modules\IdCards\Contracts\Data\CardRequestStatus;
use Modules\IdCards\Contracts\Data\CardRequestType;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\CardReplacement;
use Modules\IdCards\Domain\Models\CardRequest;
use Modules\IdCards\Domain\Models\IdCard;

readonly class ApproveCardRequestAction
{
    public function __construct(
        private WriteAuditLogAction $writeAuditLogAction,
        private GenerateCardNumberAction $generateCardNumberAction,
        private GenerateCardTokenAction $generateCardTokenAction,
    ) {}

    /**
     * @return array{card_request: CardRequest, card: IdCard, plaintext_token: string}
     */
    public function execute(CardRequest $cardRequest, User $actor, ?string $notes = null): array
    {
        if (! in_array($cardRequest->status, [CardRequestStatus::Submitted, CardRequestStatus::Verified], true)) {
            throw new DomainException('Card request must be in submitted or verified status to be approved. Current status: '.$cardRequest->status->value);
        }

        // Also enforced by CardRequestPolicy::approve; repeated here so no other caller can skip it.
        if ($cardRequest->isRequestedBy($actor)) {
            throw new DomainException('A card request must be approved by someone other than the person who submitted it.');
        }

        $employee = $cardRequest->employee;

        if ($employee->status !== EmployeeStatus::Active) {
            throw new DomainException('Cannot approve card request for an inactive employee.');
        }

        if ($employee->currentAssignment === null) {
            throw new DomainException('Employee must have a current organization assignment before card approval.');
        }

        return DB::transaction(function () use ($cardRequest, $employee, $actor, $notes): array {
            /*
             * The one-active-card invariant is checked inside the transaction,
             * behind a row lock on the employee.
             *
             * It used to be checked before the transaction opened, with no
             * lock and no unique index behind it, so two approvals for the
             * same employee racing each other both saw "no active card" and
             * both issued one — leaving an employee holding two live
             * credentials. Locking the employee row serialises concurrent
             * approvals for that employee, which is the same pattern
             * RegisterEmployeeAction already uses for position occupancy.
             */
            Employee::query()->whereKey($employee->id)->lockForUpdate()->first();

            // The status check above ran on the caller's copy, before any lock.
            // Two approvals of one replacement/lost/damaged request (a double
            // submit, or two approvers) skip the active-card check below, so
            // without re-reading the request here each would issue a new card.
            $cardRequest = CardRequest::query()->whereKey($cardRequest->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($cardRequest->status, [CardRequestStatus::Submitted, CardRequestStatus::Verified], true)) {
                throw new DomainException('Card request must be in submitted or verified status to be approved. Current status: '.$cardRequest->status->value);
            }

            if ($cardRequest->request_type === CardRequestType::Correction) {
                $cards = IdCard::query()->where('employee_id', $employee->id)->lockForUpdate()->get();
                $eligibility = new CardRequestEligibility;
                $previousCard = $eligibility->previousCard($cards);
                if (! $eligibility->allows($employee, CardRequestType::Correction, $cards, false)
                    || $previousCard?->id !== $cardRequest->previous_card_id) {
                    throw new DomainException(__('id-cards.request_type_ineligible'));
                }
                $previousCard->update(['status' => CardStatus::Replaced, 'is_current' => false]);
            }

            if (! in_array($cardRequest->request_type, [CardRequestType::Replacement, CardRequestType::Lost, CardRequestType::Damaged], true)) {
                $hasActiveCard = IdCard::query()
                    ->where('employee_id', $employee->id)
                    ->whereIn('status', [CardStatus::Active->value, CardStatus::Issued->value, CardStatus::Printed->value, CardStatus::PendingPrint->value])
                    ->exists();

                if ($hasActiveCard) {
                    throw new DomainException('Employee already has an active card. Use replacement flow for a new card.');
                }
            } else {
                // A replacement retires the old card first, so a live current
                // card here means another replacement was already approved.
                $hasLiveCurrentCard = IdCard::query()
                    ->where('employee_id', $employee->id)
                    ->where('is_current', true)
                    ->whereIn('status', [CardStatus::Active->value, CardStatus::Issued->value, CardStatus::Printed->value, CardStatus::PendingPrint->value])
                    ->exists();

                if ($hasLiveCurrentCard) {
                    throw new DomainException('Employee already has a live card from an earlier replacement.');
                }
            }

            $cardRequest->update([
                'status' => CardRequestStatus::Approved,
                'approved_by' => $actor->getKey(),
                'approved_at' => now(),
                'notes' => $notes,
            ]);

            $card = IdCard::query()->create([
                'employee_id' => $cardRequest->employee_id,
                'card_request_id' => $cardRequest->id,
                'previous_card_id' => $cardRequest->previous_card_id,
                'card_number' => $this->generateCardNumberAction->execute($actor, [
                    'organization_id' => $cardRequest->employee->currentAssignment?->organization_id,
                ]),
                'status' => CardStatus::PendingPrint,
                'expires_at' => app(CardValidity::class)->expiresAt(),
                'is_current' => true,
                'token_version' => 0,
                'display_snapshot' => [
                    'full_name' => $cardRequest->employee->full_name,
                    'employee_number' => $cardRequest->employee->employee_number,
                    'organization' => $cardRequest->employee->currentAssignment?->organization?->name_en,
                ],
            ]);

            // Credential lineage: the replacement record opened by ReplaceCardAction
            // now names the card that replaced the old one.
            if ($cardRequest->previous_card_id !== null) {
                CardReplacement::query()
                    ->where('old_card_id', $cardRequest->previous_card_id)
                    ->whereColumn('new_card_id', 'old_card_id')
                    ->update(['new_card_id' => $card->getKey(), 'updated_at' => now()]);
            }

            $plaintextToken = $this->generateCardTokenAction->execute($card);
            $card->refresh();

            $this->writeAuditLogAction->execute(
                AuditEventType::CardApproved,
                $actor,
                $cardRequest->fresh(),
                $cardRequest->employee->currentAssignment?->organization_id,
                newValues: ['card_id' => $card->id, 'card_number' => $card->card_number, 'status' => CardStatus::PendingPrint->value],
            );

            return [
                'card_request' => $cardRequest->fresh(),
                'card' => $card,
                'plaintext_token' => $plaintextToken,
            ];
        });
    }
}
