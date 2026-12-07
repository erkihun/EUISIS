<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Modules\FaceVerification\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * The city-wide face verification rules (ADR 0063 §7): one row, scope "city".
 *
 * @property string $scope_key
 * @property bool $enabled
 * @property string $match_threshold
 * @property int $max_failures
 * @property int $lockout_minutes
 * @property int $attempt_retention_days
 * @property int|null $updated_by
 */
class FaceVerificationSetting extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const CITY = 'city';

    public const DEFAULT_THRESHOLD = 0.40;

    public const MIN_THRESHOLD = 0.30;

    public const MAX_THRESHOLD = 0.70;

    protected $table = 'face_verification_settings';

    protected $fillable = ['scope_key', 'enabled', 'match_threshold', 'max_failures', 'lockout_minutes', 'attempt_retention_days', 'updated_by'];

    protected $attributes = [
        'enabled' => false,
        'match_threshold' => '0.400',
        'max_failures' => 5,
        'lockout_minutes' => 15,
        'attempt_retention_days' => 90,
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'match_threshold' => 'decimal:3',
            'max_failures' => 'integer',
            'lockout_minutes' => 'integer',
            'attempt_retention_days' => 'integer',
        ];
    }

    public function threshold(): float
    {
        return (float) $this->match_threshold;
    }
}
