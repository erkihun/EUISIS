<?php

declare(strict_types=1);

namespace Modules\Pay\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An allowance an employee receives from a date: a fixed amount or a percent of the basic salary. */
class EmployeeAllowance extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['employee_id', 'organization_id', 'allowance_type_id', 'amount', 'percent', 'effective_from', 'effective_to', 'notes', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'percent' => 'decimal:2',
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(PayAllowanceType::class, 'allowance_type_id');
    }

    public function scopeCovering(Builder $query, string $date): Builder
    {
        return $query->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date));
    }
}
