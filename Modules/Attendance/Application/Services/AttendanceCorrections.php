<?php

declare(strict_types=1);

namespace Modules\Attendance\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Attendance\Domain\Models\AttendanceCorrection;
use Modules\Attendance\Domain\Models\AttendancePunch;
use Modules\Attendance\Domain\Models\AttendanceSetting;
use Modules\DailyWork\Contracts\DailyWorkReviewers;

/**
 * Corrections of one day (ADR 0062, decision 7). An employee asks within the
 * correction window; the request goes to the direct manager, or to HR when
 * none is found. HR may record a correction for an employee directly, with a
 * reason. An approved correction adds check-ins of source "correction"; the
 * stored check-ins are never changed.
 */
class AttendanceCorrections
{
    public function __construct(
        private readonly AttendanceSettings $settings,
        private readonly AttendanceClock $clock,
        private readonly AttendanceDayCalculator $calculator,
        private readonly AttendanceNotifier $notifier,
        private readonly DailyWorkReviewers $managers,
        private readonly WriteAuditLogAction $audit,
    ) {}

    /** @param array{work_date: string, check_in?: string|null, check_out?: string|null, reason: string} $data */
    public function request(Employee $employee, array $data, User $actor, ?Request $request = null): AttendanceCorrection
    {
        $assignment = $employee->currentAssignment;
        $this->assertDay($employee, $data, requireWindow: true);
        if (AttendanceCorrection::query()->where('employee_id', $employee->id)->whereDate('work_date', $data['work_date'])->where('status', AttendanceCorrection::STATUS_PENDING)->exists()) {
            throw ValidationException::withMessages(['work_date' => __('attendance::messages.correction.already_pending')]);
        }

        // The institution's rules say who decides: the direct manager (HR when none) or always HR.
        $toHr = $this->settings->for($assignment?->organization_id)->correction_route === AttendanceSetting::ROUTE_HR;
        $candidate = $toHr ? null : $this->managers->directManagerResolution($employee, $assignment, Carbon::parse($this->clock->today()))->user;
        // Nobody decides their own correction, and a closed account decides nothing: the request then goes to HR.
        $supervisor = $candidate !== null && $candidate->status === 'active' && (int) $candidate->getKey() !== (int) $actor->getKey() && $candidate->employee_id !== $employee->id
            ? $candidate : null;

        $correction = DB::transaction(function () use ($employee, $assignment, $data, $actor, $supervisor): AttendanceCorrection {
            $correction = new AttendanceCorrection([
                'work_date' => $data['work_date'],
                'check_in' => $data['check_in'] ?? null,
                'check_out' => $data['check_out'] ?? null,
                'reason' => trim($data['reason']),
            ]);
            $correction->forceFill([
                'employee_id' => $employee->id,
                'organization_id' => $assignment?->organization_id,
                'organization_unit_id' => $assignment?->organization_unit_id,
                'status' => AttendanceCorrection::STATUS_PENDING,
                'route' => $supervisor !== null ? AttendanceCorrection::ROUTE_SUPERVISOR : AttendanceCorrection::ROUTE_HR,
                'requested_by' => $actor->getKey(),
                'supervisor_user_id' => $supervisor?->getKey(),
            ])->save();

            return $correction;
        });

        $this->audit->execute(AuditEventType::AttendanceCorrectionRequested, $actor, $correction, $correction->organization_id,
            newValues: $correction->only(['work_date', 'check_in', 'check_out', 'route']), request: $request);
        DB::afterCommit(fn () => $this->notifier->submitted($correction));

        return $correction;
    }

    /** HR records a correction for an employee; it takes effect at once. @param array{work_date: string, check_in?: string|null, check_out?: string|null, reason: string} $data */
    public function record(Employee $employee, array $data, User $actor, ?Request $request = null): AttendanceCorrection
    {
        $assignment = $employee->currentAssignment;
        $this->assertDay($employee, $data, requireWindow: false);

        $correction = DB::transaction(function () use ($employee, $assignment, $data, $actor): AttendanceCorrection {
            $correction = new AttendanceCorrection([
                'work_date' => $data['work_date'],
                'check_in' => $data['check_in'] ?? null,
                'check_out' => $data['check_out'] ?? null,
                'reason' => trim($data['reason']),
            ]);
            $correction->forceFill([
                'employee_id' => $employee->id,
                'organization_id' => $assignment?->organization_id,
                'organization_unit_id' => $assignment?->organization_unit_id,
                'status' => AttendanceCorrection::STATUS_APPROVED,
                'route' => AttendanceCorrection::ROUTE_HR_ENTRY,
                'requested_by' => $actor->getKey(),
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
            ])->save();
            $this->addPunches($correction);

            return $correction;
        });

        $this->audit->execute(AuditEventType::AttendanceCorrectionRecorded, $actor, $correction, $correction->organization_id,
            newValues: $correction->only(['employee_id', 'work_date', 'check_in', 'check_out']), reason: $correction->reason, request: $request);
        $this->calculator->compute([$employee->id], $correction->work_date->toDateString());
        DB::afterCommit(fn () => $this->notifier->decided($correction));

        return $correction;
    }

    public function approve(AttendanceCorrection $correction, User $actor, ?string $note, ?Request $request = null): AttendanceCorrection
    {
        DB::transaction(function () use ($correction, $actor, $note): void {
            $locked = AttendanceCorrection::query()->whereKey($correction->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['correction' => __('attendance::messages.correction.not_pending')]);
            }
            $correction->forceFill([
                'status' => AttendanceCorrection::STATUS_APPROVED,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
                'decision_note' => $note === null || trim($note) === '' ? null : trim($note),
            ])->save();
            $this->addPunches($correction);
        });

        $this->audit->execute(AuditEventType::AttendanceCorrectionDecided, $actor, $correction, $correction->organization_id,
            newValues: ['status' => $correction->status], reason: $correction->decision_note, request: $request);
        $this->calculator->compute([$correction->employee_id], $correction->work_date->toDateString());
        $this->notifier->decided($correction);

        return $correction;
    }

    public function reject(AttendanceCorrection $correction, User $actor, string $note, ?Request $request = null): AttendanceCorrection
    {
        DB::transaction(function () use ($correction, $actor, $note): void {
            $locked = AttendanceCorrection::query()->whereKey($correction->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['correction' => __('attendance::messages.correction.not_pending')]);
            }
            $correction->forceFill([
                'status' => AttendanceCorrection::STATUS_REJECTED,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
                'decision_note' => trim($note),
            ])->save();
        });

        $this->audit->execute(AuditEventType::AttendanceCorrectionDecided, $actor, $correction, $correction->organization_id,
            newValues: ['status' => $correction->status], reason: $correction->decision_note, request: $request);
        $this->notifier->decided($correction);

        return $correction;
    }

    public function cancel(AttendanceCorrection $correction, User $actor, ?Request $request = null): AttendanceCorrection
    {
        DB::transaction(function () use ($correction): void {
            $locked = AttendanceCorrection::query()->whereKey($correction->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['correction' => __('attendance::messages.correction.not_pending')]);
            }
            $correction->forceFill(['status' => AttendanceCorrection::STATUS_CANCELLED])->save();
        });

        $this->audit->execute(AuditEventType::AttendanceCorrectionDecided, $actor, $correction, $correction->organization_id,
            newValues: ['status' => $correction->status], request: $request);

        return $correction;
    }

    /** The last day an employee may still ask for. */
    public function earliestAskableDate(Employee $employee): string
    {
        $setting = $this->settings->for($employee->currentAssignment?->organization_id);
        $earliest = Carbon::parse($this->clock->today())->subDays(max(0, $setting->correction_window_days))->toDateString();
        $start = $setting->starts_on?->toDateString();

        return $start !== null && $start > $earliest ? $start : $earliest;
    }

    /** @param array{work_date: string, check_in?: string|null, check_out?: string|null, reason: string} $data */
    private function assertDay(Employee $employee, array $data, bool $requireWindow): void
    {
        $date = $data['work_date'];
        $setting = $this->settings->for($employee->currentAssignment?->organization_id);
        if (! $setting->tracks($date)) {
            throw ValidationException::withMessages(['work_date' => __('attendance::messages.correction.not_tracked')]);
        }
        if ($date > $this->clock->today()) {
            throw ValidationException::withMessages(['work_date' => __('attendance::messages.correction.future')]);
        }
        if ($requireWindow && $date < $this->earliestAskableDate($employee)) {
            throw ValidationException::withMessages(['work_date' => __('attendance::messages.correction.too_old', ['days' => $setting->correction_window_days])]);
        }
        $in = $data['check_in'] ?? null;
        $out = $data['check_out'] ?? null;
        if (($in === null || $in === '') && ($out === null || $out === '')) {
            throw ValidationException::withMessages(['check_in' => __('attendance::messages.correction.time_required')]);
        }
        if ($in !== null && $in !== '' && $out !== null && $out !== '' && $out <= $in) {
            throw ValidationException::withMessages(['check_out' => __('attendance::messages.correction.out_before_in')]);
        }
        $now = $this->clock->now();
        foreach (['check_in' => $in, 'check_out' => $out] as $field => $time) {
            if ($time !== null && $time !== '' && $this->clock->at($date, $time)->greaterThan($now)) {
                throw ValidationException::withMessages([$field => __('attendance::messages.correction.future')]);
            }
        }
    }

    private function addPunches(AttendanceCorrection $correction): void
    {
        $date = $correction->work_date->toDateString();
        foreach (['in' => $correction->check_in, 'out' => $correction->check_out] as $direction => $time) {
            if ($time === null || $time === '') {
                continue;
            }
            AttendancePunch::query()->create([
                'employee_id' => $correction->employee_id,
                'organization_id' => $correction->organization_id,
                'correction_id' => $correction->id,
                'source' => AttendancePunch::SOURCE_CORRECTION,
                'method' => AttendancePunch::METHOD_MANUAL,
                'direction' => $direction,
                'punched_at' => $this->clock->at($date, $time)->utc(),
                'work_date' => $date,
                'received_at' => now(),
            ]);
        }
    }
}
