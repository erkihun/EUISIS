<?php

declare(strict_types=1);

namespace Modules\Attendance\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\OrganizationUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Attendance\Contracts\Data\AttendanceStatus;
use Modules\Attendance\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * The calculated day of one tracked employee (ADR 0062). Derived from the
 * check-ins and the work week, holiday and leave facts; recalculating gives
 * the same row from the same facts.
 *
 * @property string $id
 * @property string $employee_id
 * @property Carbon $work_date
 * @property string|null $organization_id
 * @property string|null $organization_unit_id
 * @property AttendanceStatus $status
 * @property string|null $scheduled_start
 * @property string|null $scheduled_end
 * @property int|null $scheduled_minutes
 * @property Carbon|null $first_in
 * @property Carbon|null $last_out
 * @property int $punch_count
 * @property int|null $worked_minutes
 * @property int $late_minutes
 * @property int $early_leave_minutes
 * @property bool $corrected
 * @property Carbon $computed_at
 */
class AttendanceDay extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    protected $table = 'attendance_days';

    protected $fillable = [
        'employee_id', 'work_date', 'organization_id', 'organization_unit_id', 'status', 'scheduled_start', 'scheduled_end',
        'scheduled_minutes', 'first_in', 'last_out', 'punch_count', 'worked_minutes', 'late_minutes', 'early_leave_minutes',
        'corrected', 'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date:Y-m-d',
            'status' => AttendanceStatus::class,
            'first_in' => 'datetime',
            'last_out' => 'datetime',
            'computed_at' => 'datetime',
            'punch_count' => 'int',
            'scheduled_minutes' => 'int',
            'worked_minutes' => 'int',
            'late_minutes' => 'int',
            'early_leave_minutes' => 'int',
            'corrected' => 'bool',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }
}
