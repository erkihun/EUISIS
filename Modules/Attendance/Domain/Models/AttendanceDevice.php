<?php

declare(strict_types=1);

namespace Modules\Attendance\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Attendance\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * A fingerprint, face or card reader of an institution (ADR 0062). It signs
 * in with its own bearer credential, stored only as a hash.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $device_code
 * @property string $name
 * @property string|null $location
 * @property list<string> $methods
 * @property string $status
 * @property string $credential_prefix
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $revoked_at
 */
class AttendanceDevice extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const CREDENTIAL_PREFIX = 'adev_';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_REVOKED = 'revoked';

    /**
     * card: the ID card's NFC credential; qr: the QR code printed on the ID card;
     * face_check: the face checked by the platform itself (ADR 0063), a tablet kiosk's camera.
     */
    public const METHODS = ['fingerprint', 'face', 'card', 'qr', 'face_check'];

    /** Methods a device may post in batches. A face_check check-in only comes through the face check endpoint, after the face passed. */
    public const BATCH_METHODS = ['fingerprint', 'face', 'card', 'qr'];

    public const FACE_CHECK = 'face_check';

    protected $table = 'attendance_devices';

    protected $fillable = ['organization_id', 'device_code', 'name', 'location', 'methods'];

    protected $hidden = ['credential_hash'];

    protected function casts(): array
    {
        return [
            'methods' => 'array',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function hashCredential(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function accepts(string $method): bool
    {
        return in_array($method, $this->methods ?? [], true);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }
}
