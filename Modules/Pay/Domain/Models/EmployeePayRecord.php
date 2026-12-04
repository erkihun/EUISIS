<?php

declare(strict_types=1);

namespace Modules\Pay\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Pay\Domain\Enums\PayRecordReason;

/**
 * One pay line of an employee: the basic salary from a date, by a scale step
 * or as a free figure, paid by an institution (ADR 0054, decision 4). The
 * line that covers today is the current pay.
 */
class EmployeePayRecord extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'employee_id', 'organization_id', 'employee_assignment_id', 'pay_scale_id', 'pay_scale_step_id', 'grade', 'step_no',
        'basic_salary', 'currency', 'effective_from', 'effective_to', 'reason', 'notes', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'step_no' => 'integer',
            'basic_salary' => 'decimal:2',
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
            'reason' => PayRecordReason::class,
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function scale(): BelongsTo
    {
        return $this->belongsTo(PayScale::class, 'pay_scale_id');
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(PayScaleStep::class, 'pay_scale_step_id');
    }

    /** Lines that cover a date. */
    public function scopeCovering(Builder $query, string $date): Builder
    {
        return $query->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date));
    }
}
