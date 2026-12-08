<?php

declare(strict_types=1);

namespace Modules\Performance\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The medium-term plan an institution's plan for one cycle is derived from (Directive 177/2017, Article 8(8)). */
class AnnualPlanSource extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'performance_annual_plan_sources';

    protected $fillable = ['cycle_id', 'organization_id', 'strategic_plan_id'];

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(PerformanceCycle::class, 'cycle_id');
    }

    public function strategicPlan(): BelongsTo
    {
        return $this->belongsTo(StrategicPlan::class, 'strategic_plan_id');
    }
}
