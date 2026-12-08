<?php

declare(strict_types=1);

namespace App\Services\Positions;

use App\Actions\Positions\CreatePositionAction;
use App\Actions\Positions\StorePositionEstablishmentAction;
use App\Enums\EstablishmentStatus;
use App\Models\Position;
use App\Models\PositionEstablishment;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One position, one employee (owner decision 2026-12-08, ADR 0065).
 *
 * An approval for several seats does not put several people on one position.
 * It becomes that many positions with the same title, each with its own
 * position code, its own approved record of one seat and its own plan.
 */
class PositionSeatSplitter
{
    /** What a sibling position takes over from the one that was approved. */
    private const COPIED = [
        'organization_id', 'organization_unit_id', 'occupation_id', 'title_en', 'title_am', 'bpr_name',
        'description_en', 'description_am', 'grade_level', 'job_family', 'is_active', 'effective_from', 'effective_to', 'metadata',
    ];

    public function __construct(
        private CreatePositionAction $positions,
        private StorePositionEstablishmentAction $establishments,
        private PositionLockService $locks,
    ) {}

    /**
     * Turns an approved record of N seats into N positions of one seat each.
     * The approved position keeps its code and its record; the others are new.
     *
     * @param  (Closure(int): string)|null  $code  position code for the n-th seat (2..N); the code rule decides when null
     * @return list<Position> the positions created
     */
    public function split(PositionEstablishment $establishment, User $actor, ?Closure $code = null): array
    {
        $seats = (int) $establishment->approved_slots;
        if ($seats <= 1 || $establishment->status !== EstablishmentStatus::Approved || $establishment->position_id === null) {
            return [];
        }
        $origin = Position::query()->find($establishment->position_id);
        if ($origin === null) {
            return [];
        }

        return DB::transaction(function () use ($establishment, $origin, $actor, $code, $seats): array {
            $establishment->forceFill(['approved_slots' => 1])->save();

            $created = [];
            for ($seat = 2; $seat <= $seats; $seat++) {
                // A unit has one head, so a sibling is never a second one.
                $attributes = [...$origin->only(self::COPIED), 'is_unit_head' => false];
                foreach (['effective_from', 'effective_to'] as $date) {
                    $attributes[$date] = $origin->{$date}?->toDateString();
                }
                $position = $this->create($attributes, $origin, $seat, $actor, $code);

                $record = $this->establishments->execute([
                    'organization_id' => $establishment->organization_id,
                    'organization_unit_id' => $establishment->organization_unit_id,
                    'position_id' => $position->getKey(),
                    'occupation_id' => $establishment->occupation_id,
                    'approved_slots' => 1,
                    'effective_from' => $establishment->effective_from?->toDateString() ?? now()->toDateString(),
                    'effective_to' => $establishment->effective_to?->toDateString(),
                    'approval_reference' => $establishment->approval_reference,
                    'notes' => $establishment->notes,
                ], $actor);
                $record->forceFill([
                    'status' => EstablishmentStatus::Approved->value,
                    'approved_by' => $establishment->approved_by,
                    'approved_at' => $establishment->approved_at ?? now(),
                ])->save();

                // Approved and vacant: locked for assignment like any other (ADR 0055).
                $this->locks->settle((string) $position->getKey(), $actor, 'approval');
                $created[] = $position;
            }

            return $created;
        });
    }

    /**
     * The code rule gives a sibling its code. Where none can be generated (no
     * active rule, or the unit has no code owner) the approval still goes
     * through, with a code derived from the approved position: P-014-2.
     *
     * @param  array<string, mixed>  $attributes
     * @param  (Closure(int): string)|null  $code
     */
    private function create(array $attributes, Position $origin, int $seat, User $actor, ?Closure $code): Position
    {
        if ($code !== null) {
            return $this->positions->execute([...$attributes, 'job_position_code' => $code($seat)], $actor);
        }

        try {
            return $this->positions->execute($attributes, $actor);
        } catch (ValidationException) {
            $derived = $origin->job_position_code.'-'.$seat;
            for ($n = $seat; Position::withTrashed()->where('job_position_code', $derived)->exists(); $n++) {
                $derived = $origin->job_position_code.'-'.($n + 1);
            }

            return $this->positions->execute([...$attributes, 'job_position_code' => $derived], $actor);
        }
    }
}
