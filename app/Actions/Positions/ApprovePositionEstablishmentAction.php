<?php

declare(strict_types=1);

namespace App\Actions\Positions;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\EstablishmentStatus;
use App\Models\PositionEstablishment;
use App\Models\User;
use App\Services\Positions\PositionLockService;
use App\Services\Positions\PositionSeatSplitter;
use Illuminate\Validation\ValidationException;

readonly class ApprovePositionEstablishmentAction
{
    public function __construct(private WriteAuditLogAction $writeAuditLogAction, private PositionLockService $locks, private PositionSeatSplitter $seats) {}

    public function execute(PositionEstablishment $establishment, User $actor): PositionEstablishment
    {
        if ($establishment->status !== EstablishmentStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => __('position-establishments.alreadyApproved'),
            ]);
        }

        $old = $establishment->toArray();

        $establishment->update([
            'status' => EstablishmentStatus::Approved->value,
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);

        $this->writeAuditLogAction->execute(
            AuditEventType::PositionEstablishmentApproved,
            $actor,
            $establishment->fresh(),
            $establishment->organization_id,
            oldValues: $old,
            newValues: $establishment->fresh()->toArray(),
        );

        // Approved and vacant means locked for assignment at once (ADR 0055): a
        // user with the unlock authority opens it when someone is to be placed.
        // A position that already has its employee carries no lock.
        $this->locks->settle($establishment->position_id === null ? null : (string) $establishment->position_id, $actor, 'approval');

        // One position, one employee: every further seat becomes a position of
        // its own, with its own code and its own approved record.
        $this->seats->split($establishment->fresh(), $actor);

        return $establishment->fresh();
    }
}
