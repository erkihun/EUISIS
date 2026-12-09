<?php

declare(strict_types=1);

namespace Modules\Training\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Training\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * A line of the yearly training plan (ADR 0069): one training the unit means
 * to give in a budget year, made from the needs it accepted.
 *
 * @property string $id
 * @property int $budget_year
 * @property string $title
 * @property string $category
 * @property string|null $objective
 * @property int $planned_participants
 * @property int|null $planned_quarter
 * @property int|null $duration_days
 * @property string|null $budget_amount
 * @property string $status
 */
class TrainingProgram extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const STATUS_PLANNED = 'planned';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'training_programs';

    protected $fillable = ['budget_year', 'title', 'category', 'objective', 'planned_participants', 'planned_quarter', 'duration_days', 'budget_amount'];

    protected function casts(): array
    {
        return [
            'budget_year' => 'integer',
            'planned_participants' => 'integer',
            'planned_quarter' => 'integer',
            'duration_days' => 'integer',
            'budget_amount' => 'decimal:2',
        ];
    }

    public function isPlanned(): bool
    {
        return $this->status === self::STATUS_PLANNED;
    }

    public function needs(): HasMany
    {
        return $this->hasMany(TrainingNeed::class, 'program_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class, 'program_id');
    }
}
