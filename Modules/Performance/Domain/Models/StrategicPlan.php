<?php

declare(strict_types=1);

namespace Modules\Performance\Domain\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A long-term (ten-year) or medium-term (five-year) development plan of one
 * institution (Directive 177/2017, Article 11). A medium-term plan comes from
 * a long-term plan, and a year's plan comes from a medium-term plan.
 */
class StrategicPlan extends Model
{
    use HasUuidPrimaryKey;

    public const LONG_TERM = 'LONG_TERM';

    public const MEDIUM_TERM = 'MEDIUM_TERM';

    protected $table = 'performance_strategic_plans';

    protected $fillable = [
        'organization_id', 'plan_type', 'parent_plan_id', 'title', 'description',
        'start_date', 'end_date', 'approved_on', 'approval_reference', 'created_by',
    ];

    protected function casts(): array
    {
        return ['start_date' => DateOnly::class, 'end_date' => DateOnly::class, 'approved_on' => DateOnly::class];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_plan_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_plan_id')->orderBy('start_date');
    }

    public function annualSources(): HasMany
    {
        return $this->hasMany(AnnualPlanSource::class, 'strategic_plan_id');
    }
}
