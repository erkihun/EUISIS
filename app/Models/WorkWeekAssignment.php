<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A work week schedule given to an institution, a unit or one employee from
 * a date (ADR 0046). A later assignment for the same subject closes the
 * earlier one the day before it starts; nothing is deleted, so days already
 * counted keep the schedule they were counted with.
 */
class WorkWeekAssignment extends Model
{
    public const SUBJECT_ORGANIZATION = 'organization';

    public const SUBJECT_UNIT = 'organization_unit';

    public const SUBJECT_EMPLOYEE = 'employee';

    public const SUBJECTS = [self::SUBJECT_ORGANIZATION, self::SUBJECT_UNIT, self::SUBJECT_EMPLOYEE];

    protected $fillable = [
        'work_week_schedule_id', 'subject_type', 'subject_id', 'organization_id',
        'effective_from', 'effective_to', 'note', 'created_by', 'ended_by',
    ];

    protected $casts = [
        'effective_from' => 'date:Y-m-d',
        'effective_to' => 'date:Y-m-d',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(WorkWeekSchedule::class, 'work_week_schedule_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Assignments in force on the civil date $date (Y-m-d). */
    public function scopeOn(Builder $query, string $date): Builder
    {
        return $query->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date));
    }

    public function coversDate(string $date): bool
    {
        return $this->effective_from->toDateString() <= $date
            && ($this->effective_to === null || $this->effective_to->toDateString() >= $date);
    }
}
