<?php

declare(strict_types=1);

namespace Modules\Training\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Training\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * One training an institution asks for in a round: the needs collection form
 * (ADR 0069 §3). The training unit accepts it into a program of the yearly
 * plan, sends it back with a reason, or declines it with a reason.
 *
 * @property string $id
 * @property string $round_id
 * @property string $organization_id
 * @property string|null $topic_id
 * @property string $title
 * @property string $category
 * @property string $source
 * @property string $gap
 * @property string $target_group
 * @property int $male_count
 * @property int $female_count
 * @property string $priority
 * @property int|null $preferred_quarter
 * @property string|null $expected_result
 * @property string $status
 * @property string|null $program_id
 * @property string|null $decision_note
 * @property Carbon|null $decided_at
 * @property int|null $submitted_by
 * @property Carbon|null $submitted_at
 */
class TrainingNeed extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_DECLINED = 'declined';

    /** Fields of training. The list is the module's; the words are in the language files. */
    public const CATEGORIES = ['professional', 'leadership', 'service_delivery', 'ethics', 'law', 'ict', 'finance', 'languages', 'other'];

    /** Where the institution saw the need. */
    public const SOURCES = ['performance', 'new_duty', 'new_system', 'law_change', 'service_feedback', 'other'];

    public const PRIORITIES = ['high', 'medium', 'low'];

    protected $table = 'training_needs';

    protected $fillable = [
        'topic_id', 'title', 'category', 'source', 'gap', 'target_group', 'male_count', 'female_count',
        'priority', 'preferred_quarter', 'expected_result',
    ];

    protected function casts(): array
    {
        return [
            'male_count' => 'integer',
            'female_count' => 'integer',
            'preferred_quarter' => 'integer',
            'decided_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    /** The institution may still change or remove it: not yet sent, or sent back. */
    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_RETURNED], true);
    }

    public function participants(): int
    {
        return $this->male_count + $this->female_count;
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(TrainingRound::class, 'round_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** The subject picked from the training unit's list; none when the institution wrote its own. */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(TrainingTopic::class, 'topic_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TrainingProgram::class, 'program_id');
    }
}
