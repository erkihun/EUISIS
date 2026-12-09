<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FloatingReason;
use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One period an employee spends without a position after a structure change
 * (ADR 0071). Open while `ended_on` is null; one open period per employee.
 */
class EmployeeFloatingPeriod extends Model
{
    use HasUuidPrimaryKey;

    public const END_PLACED = 'placed';

    public const END_SEPARATED = 'separated';

    public const PAY_RAISED = 'raised';

    public const PAY_KEPT = 'kept';

    public const PAY_NOT_CHECKED = 'not_checked';

    protected $fillable = [
        'employee_id', 'organization_id', 'host_organization_unit_id',
        'from_assignment_id', 'from_position_id', 'from_organization_unit_id', 'floating_assignment_id',
        'reason', 'decision_reference', 'decision_date', 'started_on', 'ended_on', 'end_kind',
        'ended_assignment_id', 'to_position_id', 'to_organization_id', 'placement_reference',
        'pay_outcome', 'notes', 'recorded_by', 'ended_by',
    ];

    protected function casts(): array
    {
        return [
            'reason' => FloatingReason::class,
            'decision_date' => 'date:Y-m-d',
            'started_on' => 'date:Y-m-d',
            'ended_on' => 'date:Y-m-d',
        ];
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('ended_on');
    }

    /** Periods that cover the day: started on or before it and not ended before it. */
    public function scopeCovering(Builder $query, string $date): Builder
    {
        return $query->whereDate('started_on', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('ended_on')->orWhereDate('ended_on', '>', $date));
    }

    public function isOpen(): bool
    {
        return $this->ended_on === null;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function hostUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class, 'host_organization_unit_id');
    }

    public function fromPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'from_position_id')->withTrashed();
    }

    public function toPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'to_position_id')->withTrashed();
    }

    /** The institution of the placement; differs from the institution left when the employee was placed elsewhere. */
    public function toOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'to_organization_id');
    }
}
