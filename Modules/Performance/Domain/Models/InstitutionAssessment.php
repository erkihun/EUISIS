<?php

declare(strict_types=1);

namespace Modules\Performance\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The assessment of one institution for the half year or the year
 * (Directive 177/2017, Articles 35 to 41). The score, its parts and the
 * level are kept with the trace that produced them.
 */
class InstitutionAssessment extends Model
{
    use HasUuidPrimaryKey;

    public const MID_YEAR = 'MID_YEAR';

    public const ANNUAL = 'ANNUAL';

    public const PERIODS = [self::MID_YEAR, self::ANNUAL];

    public const DRAFT = 'DRAFT';

    public const FINALIZED = 'FINALIZED';

    public const RELEASED = 'RELEASED';

    public const CANCELLED = 'CANCELLED';

    protected $table = 'performance_institution_assessments';

    protected $fillable = [
        'cycle_id', 'organization_id', 'period', 'status', 'sector_score', 'institutional_score', 'field_score', 'field_note',
        'late_deduction', 'final_score', 'rating_band_id', 'level_en', 'level_am', 'trace_json', 'assessed_by', 'calculated_at',
        'finalized_at', 'finalized_by', 'released_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'sector_score' => 'decimal:4',
            'institutional_score' => 'decimal:4',
            'field_score' => 'decimal:4',
            'late_deduction' => 'decimal:2',
            'final_score' => 'decimal:4',
            'trace_json' => 'array',
            'calculated_at' => 'datetime',
            'finalized_at' => 'datetime',
            'released_at' => 'datetime',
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

    public function complaints(): HasMany
    {
        return $this->hasMany(AssessmentComplaint::class, 'assessment_id')->orderByDesc('filed_at');
    }
}
