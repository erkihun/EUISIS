<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\FaceVerification\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * One employee's face template (ADR 0063 §3). `template` is ciphertext made
 * with FACE_TEMPLATE_KEY by the module's TemplateVault; it is never put in an
 * array, a page or a log.
 *
 * @property string $employee_id
 * @property string|null $organization_id
 * @property string $consent_id
 * @property string $template
 * @property string $feature_model
 * @property string $channel
 * @property array<string, mixed>|null $quality
 * @property int|null $enrolled_by
 * @property Carbon $enrolled_at
 * @property Carbon|null $last_verified_at
 */
class FaceEnrollment extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const CHANNEL_SELF = 'self';

    public const CHANNEL_OFFICER = 'officer';

    protected $table = 'face_enrollments';

    protected $fillable = ['employee_id', 'organization_id', 'consent_id', 'template', 'feature_model', 'channel', 'quality', 'enrolled_by', 'enrolled_at', 'last_verified_at'];

    protected $hidden = ['template'];

    protected function casts(): array
    {
        return [
            'quality' => 'array',
            'enrolled_at' => 'datetime',
            'last_verified_at' => 'datetime',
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

    /** @return BelongsTo<FaceConsent, $this> */
    public function consent(): BelongsTo
    {
        return $this->belongsTo(FaceConsent::class);
    }

    /** @return BelongsTo<User, $this> */
    public function enroller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enrolled_by');
    }
}
