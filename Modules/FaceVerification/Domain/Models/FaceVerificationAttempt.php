<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\FaceVerification\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * One face check (ADR 0063 §3, §6): the result, the reason, the score and
 * where. Never an image or a feature. Rows are only added, and deleted by the
 * retention command after the retention period.
 *
 * @property string|null $employee_id
 * @property string|null $organization_id
 * @property string $purpose
 * @property string|null $context_type
 * @property string|null $context_id
 * @property string $result
 * @property string|null $reason
 * @property string|null $score
 * @property int|null $actor_user_id
 * @property string|null $ip
 * @property Carbon $attempted_at
 */
class FaceVerificationAttempt extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const RESULT_VERIFIED = 'verified';

    public const RESULT_REJECTED = 'rejected';

    public const RESULT_ERROR = 'error';

    public const PURPOSE_ATTENDANCE = 'attendance';

    public const PURPOSE_SELF_TEST = 'self_test';

    public const PURPOSE_ENROLLMENT = 'enrollment';

    public const PURPOSES = [self::PURPOSE_ATTENDANCE, self::PURPOSE_SELF_TEST, self::PURPOSE_ENROLLMENT];

    public $timestamps = false;

    protected $table = 'face_verification_attempts';

    protected $fillable = ['employee_id', 'organization_id', 'purpose', 'context_type', 'context_id', 'result', 'reason', 'score', 'actor_user_id', 'ip', 'attempted_at'];

    protected function casts(): array
    {
        return [
            'score' => 'decimal:4',
            'attempted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
