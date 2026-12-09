<?php

declare(strict_types=1);

namespace Modules\Training\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Training\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * A period in which institutions send their training needs for one budget
 * year (ADR 0069). Needs are entered only while the round is open and its
 * closing day has not passed.
 *
 * @property string $id
 * @property string $title
 * @property int $budget_year
 * @property Carbon $opens_on
 * @property Carbon $closes_on
 * @property string $status
 * @property string|null $instructions
 * @property Carbon|null $closed_at
 */
class TrainingRound extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    protected $table = 'training_rounds';

    protected $fillable = ['title', 'budget_year', 'opens_on', 'closes_on', 'instructions'];

    protected function casts(): array
    {
        return [
            'budget_year' => 'integer',
            'opens_on' => 'date:Y-m-d',
            'closes_on' => 'date:Y-m-d',
            'closed_at' => 'datetime',
        ];
    }

    /** Institutions may enter and send needs on this civil date. */
    public function acceptsNeedsOn(string $today): bool
    {
        return $this->status === self::STATUS_OPEN
            && $this->opens_on->toDateString() <= $today
            && $this->closes_on->toDateString() >= $today;
    }

    /** The subjects the training unit offers on the needs form of this round (ADR 0069 §3a). */
    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(TrainingTopic::class, 'training_round_topics', 'round_id', 'topic_id');
    }

    public function needs(): HasMany
    {
        return $this->hasMany(TrainingNeed::class, 'round_id');
    }
}
