<?php

declare(strict_types=1);

namespace Modules\Training\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Modules\Training\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * An employee put forward for a session (ADR 0069). The institution's HR
 * officer nominates; the training unit confirms, which invites the employee;
 * after the session the unit records how it ended.
 *
 * @property string $id
 * @property string $session_id
 * @property string $employee_id
 * @property string|null $organization_id
 * @property string $status
 * @property int|null $nominated_by
 * @property Carbon|null $confirmed_at
 * @property int|null $days_attended
 * @property string|null $certificate_number
 */
class TrainingParticipant extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const STATUS_NOMINATED = 'nominated';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_INCOMPLETE = 'incomplete';

    public const STATUS_ABSENT = 'absent';

    /** What the training unit may record for a confirmed participant when the session ends. */
    public const OUTCOMES = [self::STATUS_COMPLETED, self::STATUS_INCOMPLETE, self::STATUS_ABSENT];

    protected $table = 'training_participants';

    protected $fillable = ['session_id', 'employee_id', 'organization_id', 'gender'];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
            'days_attended' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class, 'session_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function evaluation(): HasOne
    {
        return $this->hasOne(TrainingEvaluation::class, 'participant_id');
    }
}
