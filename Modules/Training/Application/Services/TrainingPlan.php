<?php

declare(strict_types=1);

namespace Modules\Training\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Training\Domain\Models\TrainingParticipant;
use Modules\Training\Domain\Models\TrainingProgram;
use Modules\Training\Domain\Models\TrainingSession;

/**
 * The yearly training plan and its sessions (ADR 0069 §5–§6). Only the
 * training unit plans and schedules: it is the one body that gives training.
 */
class TrainingPlan
{
    public function __construct(
        private readonly WriteAuditLogAction $audit,
        private readonly TrainingNotifier $notifier,
    ) {}

    /** @param array<string, mixed> $data */
    public function saveProgram(?TrainingProgram $program, array $data, User $actor, ?Request $request = null): TrainingProgram
    {
        if ($program !== null && ! $program->isPlanned()) {
            throw ValidationException::withMessages(['program' => __('training::messages.program.cancelled')]);
        }
        $old = $program?->only(['title', 'category', 'planned_participants', 'planned_quarter', 'duration_days', 'budget_amount']);
        $program ??= (new TrainingProgram)->forceFill(['status' => TrainingProgram::STATUS_PLANNED, 'created_by' => $actor->getKey()]);
        // The year is fixed once needs or sessions hang on the program.
        if ($program->exists) {
            unset($data['budget_year']);
        }
        $program->fill($data)->save();

        $this->audit->execute(AuditEventType::TrainingProgramSaved, $actor, $program,
            oldValues: $old, newValues: $program->only(['title', 'category', 'planned_participants', 'planned_quarter', 'duration_days', 'budget_amount']), request: $request);

        return $program;
    }

    /** A program is dropped from the plan only while none of its sessions is scheduled or was held. */
    public function cancelProgram(TrainingProgram $program, User $actor, ?Request $request = null): TrainingProgram
    {
        if ($program->sessions()->whereIn('status', [TrainingSession::STATUS_SCHEDULED, TrainingSession::STATUS_COMPLETED])->exists()) {
            throw ValidationException::withMessages(['program' => __('training::messages.program.has_sessions')]);
        }
        $program->forceFill(['status' => TrainingProgram::STATUS_CANCELLED])->save();
        $this->audit->execute(AuditEventType::TrainingProgramCancelled, $actor, $program, newValues: ['title' => $program->title], request: $request);

        return $program;
    }

    /** @param array{starts_on: string, ends_on: string, venue: string, trainer?: string|null, capacity: int, notes?: string|null} $data */
    public function saveSession(?TrainingSession $session, TrainingProgram $program, array $data, User $actor, ?Request $request = null): TrainingSession
    {
        if (! $program->isPlanned()) {
            throw ValidationException::withMessages(['program' => __('training::messages.program.cancelled')]);
        }
        if ($session !== null && ! $session->isScheduled()) {
            throw ValidationException::withMessages(['session' => __('training::messages.session.not_scheduled')]);
        }
        if ($session !== null) {
            $confirmed = $session->participants()->where('status', TrainingParticipant::STATUS_CONFIRMED)->count();
            if ((int) $data['capacity'] < $confirmed) {
                throw ValidationException::withMessages(['capacity' => __('training::messages.session.capacity_below_confirmed', ['count' => $confirmed])]);
            }
        }
        $old = $session?->only(['starts_on', 'ends_on', 'venue', 'trainer', 'capacity']);
        $session ??= (new TrainingSession)->forceFill(['program_id' => $program->id, 'status' => TrainingSession::STATUS_SCHEDULED, 'created_by' => $actor->getKey()]);
        $session->fill([...$data, 'trainer' => $data['trainer'] ?? null, 'notes' => $data['notes'] ?? null])->save();

        $this->audit->execute(AuditEventType::TrainingSessionSaved, $actor, $session,
            oldValues: $old, newValues: [...$session->only(['starts_on', 'ends_on', 'venue', 'trainer', 'capacity']), 'program' => $program->title], request: $request);

        return $session;
    }

    public function cancelSession(TrainingSession $session, string $reason, User $actor, ?Request $request = null): TrainingSession
    {
        if (! $session->isScheduled()) {
            throw ValidationException::withMessages(['session' => __('training::messages.session.not_scheduled')]);
        }
        $session->forceFill(['status' => TrainingSession::STATUS_CANCELLED, 'cancellation_reason' => $reason])->save();
        $this->audit->execute(AuditEventType::TrainingSessionCancelled, $actor, $session, newValues: ['program' => $session->program?->title], reason: $reason, request: $request);

        // Those who were invited are told; a nomination that was never confirmed invited nobody.
        foreach ($session->participants()->where('status', TrainingParticipant::STATUS_CONFIRMED)->with('employee')->get() as $participant) {
            $this->notifier->sessionCancelled($participant->setRelation('session', $session));
        }

        return $session;
    }
}
