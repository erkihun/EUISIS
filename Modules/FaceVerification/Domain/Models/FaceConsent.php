<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\FaceVerification\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * A consent to face verification (ADR 0063 §4): given by the employee in My
 * Portal, or the employee's signed paper form recorded by an HR officer.
 * Withdrawing keeps the row (the record that consent existed and ended) and
 * deletes the template.
 *
 * @property string $employee_id
 * @property string|null $organization_id
 * @property string $channel
 * @property string|null $document_reference
 * @property string $notice_version
 * @property Carbon $given_at
 * @property int|null $given_by
 * @property Carbon|null $withdrawn_at
 * @property int|null $withdrawn_by
 * @property string|null $withdrawal_channel
 */
class FaceConsent extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const CHANNEL_SELF = 'self';

    public const CHANNEL_RECORDED = 'recorded';

    /** The notice shown with the consent; raise it when the notice's text changes. */
    public const NOTICE_VERSION = '2026-12-07';

    protected $table = 'face_consents';

    protected $fillable = ['employee_id', 'organization_id', 'channel', 'document_reference', 'notice_version', 'given_at', 'given_by', 'withdrawn_at', 'withdrawn_by', 'withdrawal_channel'];

    protected function casts(): array
    {
        return [
            'given_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->withdrawn_at === null;
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by');
    }
}
