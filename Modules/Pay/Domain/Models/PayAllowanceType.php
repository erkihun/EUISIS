<?php

declare(strict_types=1);

namespace Modules\Pay\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A kind of allowance: a fixed monthly amount or a share of the basic salary (ADR 0054, decision 5). */
class PayAllowanceType extends Model
{
    use HasUuidPrimaryKey;

    public const CALC_FIXED = 'fixed';

    public const CALC_PERCENT = 'percent';

    protected $fillable = ['code', 'name_en', 'name_am', 'calc_method', 'default_amount', 'default_percent', 'is_taxable', 'is_pensionable', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'default_amount' => 'decimal:2',
            'default_percent' => 'decimal:2',
            'is_taxable' => 'bool',
            'is_pensionable' => 'bool',
            'is_active' => 'bool',
            'is_system' => 'bool',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isPercent(): bool
    {
        return $this->calc_method === self::CALC_PERCENT;
    }
}
