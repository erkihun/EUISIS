<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Models\WorkWeekAssignment;
use App\Models\WorkWeekSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives institutions, units and employees a work week from a date, and ends
 * such assignments (ADR 0046). Assignments are never deleted: a new one
 * closes the one in force the day before it starts, so every past day keeps
 * the week it was counted with.
 */
class WorkWeekAssignmentService
{
    public function __construct(
        private readonly WorkWeekResolver $resolver,
        private readonly WriteAuditLogAction $audit,
    ) {}

    /**
     * The institution a subject belongs to, or null when the subject does not exist.
     */
    public function organizationOf(string $subjectType, string $subjectId): ?string
    {
        return match ($subjectType) {
            WorkWeekAssignment::SUBJECT_ORGANIZATION => DB::table('organizations')->where('id', $subjectId)->whereNull('deleted_at')->exists() ? $subjectId : null,
            WorkWeekAssignment::SUBJECT_UNIT => ($id = OrganizationUnit::query()->whereKey($subjectId)->value('organization_id')) !== null ? (string) $id : null,
            WorkWeekAssignment::SUBJECT_EMPLOYEE => $this->resolver->employeePlace($subjectId)['organization_id'],
            default => null,
        };
    }

    /**
     * @param  array{subject_type: string, subject_id: string, work_week_schedule_id: int|string, effective_from: string, note?: ?string}  $data
     */
    public function assign(array $data, User $actor): WorkWeekAssignment
    {
        $schedule = WorkWeekSchedule::query()->active()->find($data['work_week_schedule_id']);
        if ($schedule === null) {
            throw ValidationException::withMessages(['work_week_schedule_id' => __('validation.exists', ['attribute' => 'work_week_schedule_id'])]);
        }
        $organizationId = $this->organizationOf($data['subject_type'], $data['subject_id']);
        if ($organizationId === null) {
            throw ValidationException::withMessages(['subject_id' => __('work-weeks.subject_missing')]);
        }
        $from = Carbon::parse($data['effective_from'])->toDateString();

        $assignment = DB::transaction(function () use ($data, $schedule, $organizationId, $from, $actor): WorkWeekAssignment {
            $existing = WorkWeekAssignment::query()
                ->where('subject_type', $data['subject_type'])->where('subject_id', $data['subject_id'])
                ->lockForUpdate()->get();

            if ($existing->contains(fn (WorkWeekAssignment $a): bool => $a->effective_from->toDateString() >= $from)) {
                throw ValidationException::withMessages(['effective_from' => __('work-weeks.later_assignment_exists')]);
            }

            $dayBefore = Carbon::parse($from)->subDay()->toDateString();
            foreach ($existing as $open) {
                if ($open->effective_to === null || $open->effective_to->toDateString() >= $from) {
                    $open->forceFill(['effective_to' => $dayBefore, 'ended_by' => $actor->id])->save();
                }
            }

            return WorkWeekAssignment::query()->create([
                'work_week_schedule_id' => $schedule->id,
                'subject_type' => $data['subject_type'],
                'subject_id' => $data['subject_id'],
                'organization_id' => $organizationId,
                'effective_from' => $from,
                'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
                'created_by' => $actor->id,
            ]);
        });

        $this->audit->execute(AuditEventType::WorkWeekAssigned, $actor, $assignment, $organizationId, newValues: [
            'subject_type' => $assignment->subject_type, 'subject_id' => $assignment->subject_id,
            'schedule' => $schedule->code, 'effective_from' => $from,
        ]);
        $this->resolver->forget();

        return $assignment;
    }

    /** End the assignment after $lastDay; from the next day the level above applies. */
    public function end(WorkWeekAssignment $assignment, string $lastDay, User $actor): WorkWeekAssignment
    {
        $lastDay = Carbon::parse($lastDay)->toDateString();
        if ($lastDay < $assignment->effective_from->toDateString()
            || ($assignment->effective_to !== null && $lastDay > $assignment->effective_to->toDateString())) {
            throw ValidationException::withMessages(['effective_to' => __('work-weeks.end_out_of_range')]);
        }
        $old = $assignment->effective_to?->toDateString();
        $assignment->forceFill(['effective_to' => $lastDay, 'ended_by' => $actor->id])->save();

        $this->audit->execute(AuditEventType::WorkWeekAssignmentEnded, $actor, $assignment, $assignment->organization_id,
            oldValues: ['effective_to' => $old], newValues: ['effective_to' => $lastDay]);
        $this->resolver->forget();

        return $assignment;
    }
}
