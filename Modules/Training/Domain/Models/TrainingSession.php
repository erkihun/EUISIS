<?php

declare(strict_types=1);

namespace Modules\Training\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Training\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * One delivery of a program (ADR 0069): its days, place, trainer and seats.
 *
 * @property string $id
 * @property string $program_id
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string $venue
 * @property string|null $trainer
 * @property int $capacity
 * @property string $status
 * @property string|null $notes
 * @property string|null $cancellation_reason
 * @property Carbon|null $completed_at
 */
class TrainingSession extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'training_sessions';

    protected $fillable = ['starts_on', 'ends_on', 'venue', 'trainer', 'capacity', 'notes'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'capacity' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    /** Calendar days from the first to the last day, both counted. */
    public function days(): int
    {
        return (int) $this->starts_on->diffInDays($this->ends_on) + 1;
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TrainingProgram::class, 'program_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(TrainingParticipant::class, 'session_id');
    }
}
