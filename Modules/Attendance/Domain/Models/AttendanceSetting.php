<?php

declare(strict_types=1);

namespace Modules\Attendance\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Attendance\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * Attendance rules (ADR 0062). One city-wide row (scope "city") that every
 * institution follows, and an institution's own row where its work practice
 * differs. The rules: whether attendance is taken and from which day, how
 * check-ins are expected (arrival only, arrival and departure, or four times
 * with the lunch break), the tolerance for lateness and leaving early, how
 * close two presses count as one, how long a correction may be asked for and
 * who decides it.
 *
 * @property string $scope_key
 * @property string|null $organization_id
 * @property bool $enabled
 * @property Carbon|null $starts_on
 * @property string $check_in_pattern
 * @property int $late_grace_minutes
 * @property int $early_grace_minutes
 * @property int $duplicate_window_minutes
 * @property int $correction_window_days
 * @property string $correction_route
 * @property string|null $reason
 */
class AttendanceSetting extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const CITY = 'city';

    public const PATTERN_IN_ONLY = 'in_only';

    public const PATTERN_IN_OUT = 'in_out';

    public const PATTERN_FOUR = 'four';

    public const PATTERNS = [self::PATTERN_IN_ONLY, self::PATTERN_IN_OUT, self::PATTERN_FOUR];

    public const ROUTE_SUPERVISOR = 'supervisor';

    public const ROUTE_HR = 'hr';

    public const ROUTES = [self::ROUTE_SUPERVISOR, self::ROUTE_HR];

    public const DEFAULT_CORRECTION_WINDOW_DAYS = 7;

    public const MAX_GRACE_MINUTES = 120;

    public const MAX_DUPLICATE_WINDOW_MINUTES = 30;

    public const MAX_CORRECTION_WINDOW_DAYS = 31;

    /** The editable rules, in form order. */
    public const RULES = [
        'enabled', 'starts_on', 'check_in_pattern', 'late_grace_minutes', 'early_grace_minutes',
        'duplicate_window_minutes', 'correction_window_days', 'correction_route',
    ];

    protected $table = 'attendance_settings';

    protected $fillable = [
        'scope_key', 'organization_id', 'enabled', 'starts_on', 'check_in_pattern', 'late_grace_minutes', 'early_grace_minutes',
        'duplicate_window_minutes', 'correction_window_days', 'correction_route', 'reason', 'updated_by',
    ];

    protected $attributes = [
        'enabled' => false,
        'check_in_pattern' => self::PATTERN_IN_OUT,
        'late_grace_minutes' => 0,
        'early_grace_minutes' => 0,
        'duplicate_window_minutes' => 1,
        'correction_window_days' => self::DEFAULT_CORRECTION_WINDOW_DAYS,
        'correction_route' => self::ROUTE_SUPERVISOR,
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'bool',
            'starts_on' => 'date:Y-m-d',
            'late_grace_minutes' => 'int',
            'early_grace_minutes' => 'int',
            'duplicate_window_minutes' => 'int',
            'correction_window_days' => 'int',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function isCityWide(): bool
    {
        return $this->organization_id === null;
    }

    /** Whether days on this civil date are calculated under these rules. */
    public function tracks(string $date): bool
    {
        return $this->isOn() && $this->starts_on->toDateString() <= $date;
    }

    /** Switched on with a start date. */
    public function isOn(): bool
    {
        return $this->enabled && $this->starts_on !== null;
    }
}
