<?php

declare(strict_types=1);

namespace App\Services\Positions;

use App\Enums\AssignmentStatus;
use App\Enums\EstablishmentStatus;
use App\Enums\OccupancyStatus;
use App\Models\EmployeeAssignment;
use App\Models\Position;
use App\Models\PositionEstablishment;
use App\Models\PositionOccupancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PositionCapacityService
{
    public function approvedSlotsForPosition(string $positionId, ?Carbon $onDate = null): int
    {
        // Compared as a date: a timestamp would drop the last effective day on
        // databases that compare the date column as text.
        $day = ($onDate ?? now())->toDateString();

        return (int) PositionEstablishment::query()
            ->where('position_id', $positionId)
            ->where('status', EstablishmentStatus::Approved->value)
            ->whereDate('effective_from', '<=', $day)
            ->where(function ($q) use ($day): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day);
            })
            ->sum('approved_slots');
    }

    public function activeOccupanciesForPosition(string $positionId): int
    {
        return PositionOccupancy::query()
            ->where('position_id', $positionId)
            ->where('status', OccupancyStatus::Active->value)
            ->count();
    }

    public function availableSlotsForPosition(string $positionId, ?Carbon $onDate = null): int
    {
        $approved = $this->approvedSlotsForPosition($positionId, $onDate);
        $occupied = $this->activeOccupanciesForPosition($positionId);

        return max(0, $approved - $occupied);
    }

    public function hasVacancy(string $positionId, ?Carbon $onDate = null): bool
    {
        return $this->availableSlotsForPosition($positionId, $onDate) > 0;
    }

    /*
     * The placement rule (risk register CON-5, decision D-2). A position holds
     * as many people as its approved establishment slots effective on the
     * day, and one person when it has no approved establishment. Occupants are
     * the current, active assignments — the record of who holds the position;
     * occupancy rows are the establishment's ledger and are rebuilt from them
     * (backfillOccupanciesForPosition). Registration, both imports and
     * transfer completion all place people by this rule.
     */

    public function capacity(string $positionId, ?Carbon $onDate = null): int
    {
        $approved = $this->approvedSlotsForPosition($positionId, $onDate);

        return $approved > 0 ? $approved : 1;
    }

    public function currentOccupants(string $positionId): int
    {
        return EmployeeAssignment::query()
            ->where('position_id', $positionId)
            ->where('is_current', true)
            ->where('assignment_status', AssignmentStatus::Active->value)
            ->count();
    }

    public function hasFreeSlot(string $positionId, ?Carbon $onDate = null): bool
    {
        return $this->currentOccupants($positionId) < $this->capacity($positionId, $onDate);
    }

    /**
     * Why an employee cannot be placed on the position right now, as a
     * translation key, or null when the placement may go ahead. The assignment
     * lock (ADR 0055) is checked first: an approved position stays closed until
     * a user with the unlock authority opens it. Then the seat count (CON-5).
     */
    public function placementRefusal(string $positionId, ?Carbon $onDate = null): ?string
    {
        app(PositionLockService::class)->expireIfDue($positionId);
        if (Position::query()->whereKey($positionId)->whereNotNull('locked_at')->exists()) {
            return 'validation.position_locked';
        }

        return $this->hasFreeSlot($positionId, $onDate) ? null : 'validation.position_already_occupied';
    }

    /**
     * The same rule as SQL over `positions`, for lists: true when the position
     * has no free slot.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    public function fullExpression(?Carbon $onDate = null): array
    {
        $day = ($onDate ?? now())->toDateString();

        return [
            '((select count(*) from employee_assignments pc_ea where pc_ea.position_id = positions.id'
            .' and pc_ea.is_current = ? and pc_ea.assignment_status = ?)'
            .' >= (select case when coalesce(sum(pc_pe.approved_slots), 0) > 0 then sum(pc_pe.approved_slots) else 1 end'
            .' from position_establishments pc_pe where pc_pe.position_id = positions.id and pc_pe.status = ?'
            .' and pc_pe.deleted_at is null and date(pc_pe.effective_from) <= ?'
            .' and (pc_pe.effective_to is null or date(pc_pe.effective_to) >= ?)))',
            [true, AssignmentStatus::Active->value, EstablishmentStatus::Approved->value, $day, $day],
        ];
    }

    /**
     * @param  Builder<Position>  $positions
     * @return Builder<Position>
     */
    public function whereHasFreeSlot(Builder $positions, ?Carbon $onDate = null): Builder
    {
        [$sql, $bindings] = $this->fullExpression($onDate);

        return $positions->whereRaw("not {$sql}", $bindings);
    }

    public function recordOccupancy(
        PositionEstablishment $establishment,
        EmployeeAssignment $assignment,
        Carbon $occupiedFrom,
    ): PositionOccupancy {
        return PositionOccupancy::create([
            'position_establishment_id' => $establishment->id,
            'employee_id' => $assignment->employee_id,
            'employee_assignment_id' => $assignment->id,
            'organization_id' => $assignment->organization_id,
            'position_id' => $assignment->position_id,
            'occupied_from' => $occupiedFrom,
            'status' => OccupancyStatus::Active->value,
        ]);
    }

    /**
     * Records a new placement on the establishment ledger, as a completed transfer
     * does, so the ledger agrees with the assignments and EndAssignment can later
     * release the row (and emit position.vacated). Placements by registration and
     * resumption used to hold a seat with no ledger row.
     *
     * Uses an approved establishment in force on the start date that still has a
     * free ledger slot; returns null when there is none (a position without an
     * approved establishment has no ledger) or the assignment is already recorded.
     * Runs inside the caller's transaction, under its position lock.
     */
    public function recordOccupancyForPlacement(EmployeeAssignment $assignment): ?PositionOccupancy
    {
        if ($assignment->position_id === null || $assignment->assignment_status !== AssignmentStatus::Active) {
            return null;
        }

        $alreadyRecorded = PositionOccupancy::query()
            ->where('employee_assignment_id', $assignment->id)
            ->where('status', OccupancyStatus::Active->value)
            ->exists();
        if ($alreadyRecorded) {
            return null;
        }

        $from = $assignment->effective_from !== null ? Carbon::parse($assignment->effective_from) : today();
        // A historical start date is recorded as it is, but the establishment must be in force today.
        $day = $from->greaterThan(today()) ? $from->toDateString() : today()->toDateString();

        $establishments = PositionEstablishment::query()
            ->where('position_id', $assignment->position_id)
            ->where('status', EstablishmentStatus::Approved->value)
            ->whereDate('effective_from', '<=', $day)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day))
            ->orderBy('effective_from')
            ->lockForUpdate()
            ->get();

        foreach ($establishments as $establishment) {
            $held = PositionOccupancy::query()
                ->where('position_establishment_id', $establishment->id)
                ->where('status', OccupancyStatus::Active->value)
                ->count();

            if ($held < (int) $establishment->approved_slots) {
                return $this->recordOccupancy($establishment, $assignment, $from);
            }
        }

        return null;
    }

    public function releaseOccupancy(PositionOccupancy $occupancy, string $reason, Carbon $releasedOn): void
    {
        $occupancy->update([
            'status' => OccupancyStatus::Released->value,
            'occupied_until' => $releasedOn,
            'release_reason' => $reason,
        ]);
    }

    public function releaseOccupancyForAssignment(string $assignmentId, string $reason, Carbon $releasedOn): void
    {
        PositionOccupancy::query()
            ->where('employee_assignment_id', $assignmentId)
            ->where('status', OccupancyStatus::Active->value)
            ->each(fn (PositionOccupancy $o) => $this->releaseOccupancy($o, $reason, $releasedOn));
    }

    public function backfillOccupanciesForPosition(Position $position, bool $dryRun = false): array
    {
        $establishment = PositionEstablishment::query()
            ->where('position_id', $position->id)
            ->where('status', EstablishmentStatus::Approved->value)
            ->latest('effective_from')
            ->first();

        if ($establishment === null) {
            return ['skipped' => true, 'reason' => 'no_establishment'];
        }

        $assignments = EmployeeAssignment::query()
            ->where('position_id', $position->id)
            ->where('is_current', true)
            ->get();

        $created = [];

        foreach ($assignments as $assignment) {
            $exists = PositionOccupancy::query()
                ->where('employee_assignment_id', $assignment->id)
                ->where('status', OccupancyStatus::Active->value)
                ->exists();

            if ($exists) {
                continue;
            }

            $created[] = $assignment->id;

            if (! $dryRun) {
                $this->recordOccupancy($establishment, $assignment, $assignment->effective_from ?? now()->startOfDay());
            }
        }

        return ['dry_run' => $dryRun, 'created' => $created, 'count' => count($created)];
    }
}
