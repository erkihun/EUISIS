<?php

declare(strict_types=1);

namespace Modules\Performance\Domain\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Organization;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The monthly report of one work unit to its own institution, and what the
 * head of the institution decided when reviewing it (ADR 0064). No points are
 * lost here: lateness is recorded, not punished.
 */
class UnitReport extends Model
{
    use HasUuidPrimaryKey;

    public const SUBMITTED = 'SUBMITTED';

    public const ACCEPTED = 'ACCEPTED';

    /** Sent back to the unit to be corrected and handed in again. */
    public const RETURNED = 'RETURNED';

    protected $table = 'performance_unit_reports';

    protected $fillable = [
        'cycle_id', 'organization_id', 'organization_unit_id', 'period_no', 'window_start', 'due_date', 'status',
        'achievements', 'problems', 'solutions', 'submitted_at', 'submitted_by', 'days_late',
        'review_note', 'reviewed_at', 'reviewed_by',
    ];

    protected function casts(): array
    {
        return [
            'period_no' => 'integer',
            'window_start' => DateOnly::class,
            'due_date' => DateOnly::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'days_late' => 'integer',
        ];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(PerformanceCycle::class, 'cycle_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class, 'organization_unit_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
