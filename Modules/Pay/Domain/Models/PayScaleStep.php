<?php

declare(strict_types=1);

namespace Modules\Pay\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One cell of a salary scale: a grade, a step and its basic salary. */
class PayScaleStep extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['pay_scale_id', 'grade', 'step_no', 'basic_salary'];

    protected function casts(): array
    {
        return [
            'step_no' => 'integer',
            'basic_salary' => 'decimal:2',
        ];
    }

    public function scale(): BelongsTo
    {
        return $this->belongsTo(PayScale::class, 'pay_scale_id');
    }
}
