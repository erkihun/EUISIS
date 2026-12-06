<?php

declare(strict_types=1);

namespace Modules\Attendance\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Attendance\Domain\Models\Concerns\StoresInstantsInUtc;

/**
 * A missing check-in or check-out of one day, asked for by the employee or
 * recorded by HR, and its decision (ADR 0062).
 *
 * @property string $id
 * @property string $employee_id
 * @property string|null $organization_id
 * @property string|null $organization_unit_id
 * @property Carbon $work_date
 * @property string|null $check_in
 * @property string|null $check_out
 * @property string $reason
 * @property string $status
 * @property string $route
 * @property int|null $requested_by
 * @property int|null $supervisor_user_id
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 */
class AttendanceCorrection extends Model
{
    use HasUuidPrimaryKey;
    use StoresInstantsInUtc;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const ROUTE_SUPERVISOR = 'supervisor';

    public const ROUTE_HR = 'hr';

    public const ROUTE_HR_ENTRY = 'hr_entry';

    protected $table = 'attendance_corrections';

    protected $fillable = ['work_date', 'check_in', 'check_out', 'reason'];

    protected function casts(): array
    {
        return [
            'work_date' => 'date:Y-m-d',
            'decided_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_user_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
