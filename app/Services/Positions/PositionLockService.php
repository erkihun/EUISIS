<?php

declare(strict_types=1);

namespace App\Services\Positions;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\EstablishmentStatus;
use App\Models\Position;
use App\Models\PositionEstablishment;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * The assignment lock on a position (ADR 0055, the owner's rules of
 * 2026-12-05).
 *
 * - Only a vacant approved position is locked: approval locks it at once and
 *   nobody can place an employee on it.
 * - A user with the unlock authority (`positions.unlock`) opens the one that
 *   is needed, with a reason; the opening lasts a set number of days.
 * - A position that has an employee on it carries no lock: locking it would
 *   mean nothing. When it is vacated it locks again.
 * - A position that was never approved has no lock.
 *
 * settle() is the one rule; it runs on approval, after a placement, when an
 * assignment ends or moves, before every placement and in the daily run.
 */
final class PositionLockService
{
    public function __construct(private readonly WriteAuditLogAction $audit) {}

    /** Locks the position (a vacant approved one, or the unlocker closing an opening). */
    public function lock(Position $position, ?User $actor, string $cause): void
    {
        if ($position->locked_at !== null) {
            return;
        }
        $before = $position->only(['locked_at', 'unlocked_at', 'unlocked_by', 'unlock_reason']);
        $position->forceFill(['locked_at' => now(), 'locked_by' => $actor?->getKey(), 'unlocked_at' => null, 'unlocked_by' => null, 'unlock_reason' => null])->save();
        // A null actor is the system: a vacated position or an expired opening.
        $this->audit->execute(AuditEventType::PositionLocked, $actor, $position, $position->organization_id, $before, ['locked_at' => $position->locked_at?->toIso8601String(), 'cause' => $cause]);
    }

    /** Opens a locked position for the placement that is needed. */
    public function unlock(Position $position, User $actor, ?string $reason): void
    {
        // An expired opening counts as locked and can be opened afresh.
        if ($position->locked_at === null && ! $this->openingExpired($position->unlocked_at)) {
            return;
        }
        $before = $position->only(['locked_at', 'locked_by']);
        $position->forceFill(['locked_at' => null, 'locked_by' => null, 'unlocked_at' => now(), 'unlocked_by' => $actor->getKey(), 'unlock_reason' => $reason])->save();
        $this->audit->execute(AuditEventType::PositionUnlocked, $actor, $position, $position->organization_id, $before, ['unlocked_at' => $position->unlocked_at?->toIso8601String(), 'reason' => $reason]);
    }

    /** True when an opening made at $unlockedAt has passed its deadline. */
    public function openingExpired(?DateTimeInterface $unlockedAt): bool
    {
        $until = $this->openUntil($unlockedAt);

        return $until !== null && $until->isPast();
    }

    /** When an opening made at $unlockedAt locks again on its own; null when openings never expire. */
    public function openUntil(?DateTimeInterface $unlockedAt): ?Carbon
    {
        $days = (int) config('positions.unlock_expiry_days', 7);
        if ($unlockedAt === null || $days <= 0) {
            return null;
        }

        return Carbon::instance($unlockedAt)->addDays($days);
    }

    /**
     * Puts the position in the state the rules give it now: locked when it is
     * approved and vacant (unless an opening is still running), no lock at all
     * when it is filled or was never approved.
     */
    public function settle(?string $positionId, ?User $actor = null, string $cause = 'vacant'): void
    {
        $position = $this->approvedPosition($positionId);
        if ($position === null) {
            return;
        }

        if (! app(PositionCapacityService::class)->hasFreeSlot((string) $position->getKey())) {
            $this->clear($position);

            return;
        }

        if ($position->locked_at !== null) {
            return;
        }
        if ($position->unlocked_at !== null && ! $this->openingExpired($position->unlocked_at)) {
            return;
        }
        $this->lock($position, $actor, $position->unlocked_at !== null ? 'expired' : $cause);
    }

    /**
     * Before a placement: an opening past its deadline locks again. Only the
     * expiry is checked here; approval, the end of an assignment and the daily
     * run keep the rest of the state.
     */
    public function expireIfDue(?string $positionId): void
    {
        if ($positionId === null || $positionId === '') {
            return;
        }
        $position = Position::query()->whereKey($positionId)->whereNull('locked_at')->whereNotNull('unlocked_at')->first();
        if ($position instanceof Position && $this->openingExpired($position->unlocked_at)) {
            $this->settle((string) $position->getKey());
        }
    }

    /**
     * After an employee is placed: the opening is used up. A position that
     * still has a free slot locks again; a filled one carries no lock.
     */
    public function relockAfterPlacement(?string $positionId, ?User $actor = null): void
    {
        $position = $this->approvedPosition($positionId);
        if ($position === null) {
            return;
        }

        if (! app(PositionCapacityService::class)->hasFreeSlot((string) $position->getKey())) {
            $this->clear($position);

            return;
        }
        $this->lock($position, $actor, 'placement');
    }

    /** The daily run: every approved position is settled. Returns how many were newly locked. */
    public function settleAll(): int
    {
        $locked = 0;
        PositionEstablishment::query()
            ->where('status', EstablishmentStatus::Approved->value)
            ->whereNotNull('position_id')
            ->distinct()
            ->orderBy('position_id')
            ->pluck('position_id')
            ->each(function (string $positionId) use (&$locked): void {
                $wasLocked = Position::query()->whereKey($positionId)->whereNotNull('locked_at')->exists();
                $this->settle($positionId);
                if (! $wasLocked && Position::query()->whereKey($positionId)->whereNotNull('locked_at')->exists()) {
                    $locked++;
                }
            });

        return $locked;
    }

    private function approvedPosition(?string $positionId): ?Position
    {
        if ($positionId === null || $positionId === '') {
            return null;
        }
        $approved = PositionEstablishment::query()->where('position_id', $positionId)->where('status', EstablishmentStatus::Approved->value)->exists();

        return $approved ? Position::query()->find($positionId) : null;
    }

    /** A filled position carries no lock and no opening; the audit log keeps the history. */
    private function clear(Position $position): void
    {
        if ($position->locked_at === null && $position->unlocked_at === null) {
            return;
        }
        $position->forceFill(['locked_at' => null, 'locked_by' => null, 'unlocked_at' => null, 'unlocked_by' => null, 'unlock_reason' => null])->save();
    }
}
