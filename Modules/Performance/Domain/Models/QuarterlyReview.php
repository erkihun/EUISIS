<?php

declare(strict_types=1);

namespace Modules\Performance\Domain\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an institution found and decided when it reviewed a quarter with its
 * management and all staff (ADR 0064). One record per institution and quarter.
 */
class QuarterlyReview extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'performance_quarterly_reviews';

    protected $fillable = [
        'cycle_id', 'organization_id', 'quarter_no', 'held_on', 'management_count', 'staff_count',
        'strengths', 'gaps', 'decisions', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'quarter_no' => 'integer',
            'held_on' => DateOnly::class,
            'management_count' => 'integer',
            'staff_count' => 'integer',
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

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
