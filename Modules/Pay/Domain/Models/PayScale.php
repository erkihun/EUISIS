<?php

declare(strict_types=1);

namespace Modules\Pay\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of the city administration's salary scale (ADR 0054, decision
 * 3). A change of scale is a new scale; the figures a pay line used are never
 * edited.
 */
class PayScale extends Model
{
    use HasUuidPrimaryKey;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_RETIRED = 'retired';

    protected $fillable = ['name', 'legal_reference', 'effective_from', 'effective_to', 'status', 'is_confirmed', 'formula', 'notes', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
            'is_confirmed' => 'bool',
            'formula' => 'array',
        ];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(PayScaleStep::class, 'pay_scale_id')->orderBy('grade')->orderBy('step_no');
    }

    public function records(): HasMany
    {
        return $this->hasMany(EmployeePayRecord::class, 'pay_scale_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /** The scale in force on a date: active, started by then, and not yet ended. */
    public function scopeInForceOn(Builder $query, string $date): Builder
    {
        return $query->active()->whereDate('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date));
    }
}
