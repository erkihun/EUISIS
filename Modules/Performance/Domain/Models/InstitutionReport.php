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
 * One plan implementation report of an institution: monthly, quarterly or
 * annual (Directive 177/2017, Article 19). The days it was late and the
 * points that costs are fixed when it is received (Article 35(6)).
 */
class InstitutionReport extends Model
{
    use HasUuidPrimaryKey;

    public const MONTHLY = 'MONTHLY';

    public const QUARTERLY = 'QUARTERLY';

    public const ANNUAL = 'ANNUAL';

    public const SUBMITTED = 'SUBMITTED';

    /** Later than the accepted number of days: kept as a record, counted as not submitted. */
    public const REFUSED = 'REFUSED';

    protected $table = 'performance_institution_reports';

    protected $fillable = [
        'cycle_id', 'organization_id', 'report_type', 'period_no', 'window_start', 'due_date', 'status',
        'achievements', 'problems', 'solutions', 'approved_by_name', 'attachment_path', 'attachment_name',
        'submitted_at', 'submitted_by', 'days_late', 'deduction_points',
    ];

    protected $hidden = ['attachment_path'];

    protected function casts(): array
    {
        return [
            'period_no' => 'integer',
            'window_start' => DateOnly::class,
            'due_date' => DateOnly::class,
            'submitted_at' => 'datetime',
            'days_late' => 'integer',
            'deduction_points' => 'decimal:2',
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

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
