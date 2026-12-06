<?php

declare(strict_types=1);

namespace Modules\Attendance\Application\Services;

use App\Models\Employee;
use App\Models\Organization;
use App\Models\User;
use Modules\Attendance\Domain\Models\AttendanceCorrection;
use Modules\Attendance\Domain\Models\AttendanceDay;
use Modules\Attendance\Domain\Models\AttendanceDevice;
use Modules\Attendance\Domain\Models\AttendancePunch;

/** The arrays the attendance pages receive (ADR 0062). Times are Addis Ababa "HH:MM". */
class AttendancePresenter
{
    public function __construct(private readonly AttendanceClock $clock) {}

    /** @return array<string, mixed> */
    public function day(AttendanceDay $day): array
    {
        return [
            'id' => $day->id,
            'employee_id' => $day->employee_id,
            'work_date' => $day->work_date->toDateString(),
            'status' => $day->status->value,
            'scheduled_start' => $day->scheduled_start,
            'scheduled_end' => $day->scheduled_end,
            'first_in' => $this->clock->clockOf($day->first_in),
            'last_out' => $this->clock->clockOf($day->last_out),
            'punch_count' => $day->punch_count,
            'worked_minutes' => $day->worked_minutes,
            'late_minutes' => $day->late_minutes,
            'early_leave_minutes' => $day->early_leave_minutes,
            'corrected' => $day->corrected,
        ];
    }

    /** @return array<string, mixed> */
    public function punch(AttendancePunch $punch): array
    {
        return [
            'id' => $punch->id,
            'work_date' => $punch->work_date->toDateString(),
            'time' => $this->clock->clockOf($punch->punched_at),
            'method' => $punch->method,
            'source' => $punch->source,
            'direction' => $punch->direction,
            'device' => $punch->device?->name,
        ];
    }

    /** @return array<string, mixed>|null */
    public function employee(?Employee $employee): ?array
    {
        if ($employee === null) {
            return null;
        }

        return [
            'id' => $employee->id,
            'employee_number' => $employee->employee_number,
            'name_am' => $employee->full_name ?: $employee->name_en,
            'name_en' => $employee->name_en ?: $employee->full_name,
        ];
    }

    /** @return array{id: string, name_en: string|null, name_am: string|null}|null */
    public function organization(?Organization $organization): ?array
    {
        return $organization === null ? null : ['id' => $organization->id, 'name_en' => $organization->name_en, 'name_am' => $organization->name_am];
    }

    /** @return array<string, mixed> */
    public function correction(AttendanceCorrection $correction, ?User $viewer = null, ?AttendanceAccess $access = null): array
    {
        return [
            'id' => $correction->id,
            'employee' => $this->employee($correction->employee),
            'organization' => $this->organization($correction->organization),
            'work_date' => $correction->work_date->toDateString(),
            'check_in' => $correction->check_in,
            'check_out' => $correction->check_out,
            'reason' => $correction->reason,
            'status' => $correction->status,
            'route' => $correction->route,
            'requested_by' => $correction->requester?->name,
            'supervisor' => $correction->supervisor?->name,
            'decided_by' => $correction->decider?->name,
            'decided_at' => $correction->decided_at?->toIso8601String(),
            'decision_note' => $correction->decision_note,
            'created_at' => $correction->created_at?->toIso8601String(),
            'can_decide' => $viewer !== null && $access !== null && $access->canDecide($viewer, $correction),
        ];
    }

    /** @return array<string, mixed> */
    public function device(AttendanceDevice $device): array
    {
        return [
            'id' => $device->id,
            'device_code' => $device->device_code,
            'name' => $device->name,
            'location' => $device->location,
            'methods' => $device->methods ?? [],
            'status' => $device->status,
            'organization' => $this->organization($device->organization),
            'credential_prefix' => $device->credential_prefix,
            'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            'software_version' => $device->software_version,
            'revoked_at' => $device->revoked_at?->toIso8601String(),
        ];
    }
}
