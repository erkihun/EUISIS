<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\User;
use App\Services\Employees\EmploymentStatusTransition;
use Illuminate\Support\Facades\DB;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\IdCard;

/**
 * Revokes the cards of an employee whose employment ended (ADR 0074).
 *
 * A card says "this person works in the administration". The day that stops
 * being true — retired, terminated, deceased, transferred out — every card
 * still in use or on its way to the holder is revoked, in the transaction that
 * saves the new status. A suspended employee keeps the card: the credential
 * rule refuses it while they are away and accepts it again when they return.
 */
final readonly class SeparatedEmployeeCards
{
    /**
     * Cards still in use or on their way to the holder. A lost, damaged,
     * expired or replaced card is already out of use and keeps its own status.
     */
    private const LIVE = [CardStatus::Active, CardStatus::Suspended, CardStatus::Issued, CardStatus::Printed, CardStatus::PendingPrint];

    public function __construct(private WriteAuditLogAction $audit) {}

    /** @return int how many cards were revoked */
    public function revoke(Employee $employee, ?EmployeeStatus $from, ?User $actor): int
    {
        $to = $employee->status;
        if (! $to instanceof EmployeeStatus || ! in_array($to, EmploymentStatusTransition::SEPARATED, true)) {
            return 0;
        }

        $reason = 'Employment ended: status changed'.($from === null ? '' : ' from '.$from->value).' to '.$to->value.'.';

        return DB::transaction(function () use ($employee, $actor, $reason): int {
            // The row lock orders the revocation against a service transaction in flight,
            // exactly as RevokeCardAction does for a revocation by hand.
            $cards = IdCard::query()
                ->where('employee_id', $employee->getKey())
                ->whereIn('status', array_map(fn (CardStatus $status): string => $status->value, self::LIVE))
                ->lockForUpdate()
                ->get();

            foreach ($cards as $card) {
                $oldValues = $card->only(['status', 'revoked_at', 'revoke_reason']);
                $card->update([
                    'status' => CardStatus::Revoked,
                    'revoked_at' => now(),
                    'revoke_reason' => $reason,
                    'is_current' => false,
                ]);

                $this->audit->execute(
                    AuditEventType::CardRevoked,
                    $actor,
                    $card,
                    $employee->currentAssignment?->organization_id,
                    oldValues: $oldValues,
                    newValues: ['status' => CardStatus::Revoked->value, 'revoke_reason' => $reason],
                    reason: $reason,
                );
            }

            return $cards->count();
        });
    }
}
