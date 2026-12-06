<?php

declare(strict_types=1);

namespace Modules\Attendance\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;
use Modules\Attendance\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * One check-in as it arrived (ADR 0062). Append-only: a stored check-in is
 * never changed or removed; a mistake is fixed by an approved correction,
 * which adds a check-in of its own.
 *
 * @property string $id
 * @property string $employee_id
 * @property string|null $organization_id
 * @property string|null $device_id
 * @property string|null $correction_id
 * @property string $source
 * @property string $method
 * @property string|null $direction
 * @property Carbon $punched_at
 * @property Carbon $work_date
 * @property string|null $device_event_id
 * @property Carbon $received_at
 */
class AttendancePunch extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const SOURCE_DEVICE = 'device';

    public const SOURCE_CORRECTION = 'correction';

    public const METHOD_MANUAL = 'manual';

    protected $table = 'attendance_punches';

    protected $fillable = [
        'employee_id', 'organization_id', 'device_id', 'correction_id', 'source', 'method', 'direction',
        'punched_at', 'work_date', 'device_event_id', 'received_at',
    ];

    protected function casts(): array
    {
        return [
            'punched_at' => 'datetime',
            'work_date' => 'date:Y-m-d',
            'received_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Attendance check-ins are append-only (ADR 0062).');
        });
        static::deleting(static function (): never {
            throw new LogicException('Attendance check-ins are append-only (ADR 0062).');
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'device_id');
    }

    public function correction(): BelongsTo
    {
        return $this->belongsTo(AttendanceCorrection::class, 'correction_id');
    }
}
