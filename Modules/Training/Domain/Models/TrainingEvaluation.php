<?php

declare(strict_types=1);

namespace Modules\Training\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Training\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * What a participant thought of a finished session (ADR 0069): four marks
 * from 1 to 5 and a free comment. One per participant, never changed.
 *
 * @property string $id
 * @property string $participant_id
 * @property int $content_rating
 * @property int $trainer_rating
 * @property int $organization_rating
 * @property int $usefulness_rating
 * @property string|null $comment
 */
class TrainingEvaluation extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const RATINGS = ['content_rating', 'trainer_rating', 'organization_rating', 'usefulness_rating'];

    protected $table = 'training_evaluations';

    protected $fillable = ['participant_id', 'content_rating', 'trainer_rating', 'organization_rating', 'usefulness_rating', 'comment'];

    protected function casts(): array
    {
        return [
            'content_rating' => 'integer',
            'trainer_rating' => 'integer',
            'organization_rating' => 'integer',
            'usefulness_rating' => 'integer',
        ];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(TrainingParticipant::class, 'participant_id');
    }
}
