<?php

declare(strict_types=1);

namespace Modules\Training\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Training\Domain\Models\TrainingEvaluation;
use Modules\Training\Domain\Models\TrainingParticipant;
use Modules\Training\Domain\Models\TrainingSession;

/**
 * Who takes part in a session and how it ended for them (ADR 0069 §6–§7).
 * The institution's HR officer nominates; the training unit confirms, which
 * invites the employee; after the session the unit records each result, and
 * a finished training gets its certificate number.
 */
class TrainingParticipation
{
    public function __construct(
        private readonly WriteAuditLogAction $audit,
        private readonly TrainingCalendar $calendar,
        private readonly TrainingNotifier $notifier,
    ) {}

    /** Put an employee forward. The training unit's own choice is confirmed at once. */
    public function nominate(TrainingSession $session, Employee $employee, User $actor, bool $confirm, ?Request $request = null): TrainingParticipant
    {
        $this->assertOpen($session);
        $assignment = $employee->currentAssignment;
        if ($employee->status !== EmployeeStatus::Active || $assignment === null) {
            throw ValidationException::withMessages(['employee_id' => __('training::messages.participant.not_active')]);
        }
        if (TrainingParticipant::query()->where('session_id', $session->id)->where('employee_id', $employee->id)->exists()) {
            throw ValidationException::withMessages(['employee_id' => __('training::messages.participant.already_listed')]);
        }

        $participant = new TrainingParticipant(['session_id' => $session->id, 'employee_id' => $employee->id, 'organization_id' => $assignment->organization_id, 'gender' => $employee->gender]);
        $participant->forceFill(['status' => TrainingParticipant::STATUS_NOMINATED, 'nominated_by' => $actor->getKey()])->save();
        $this->audit->execute(AuditEventType::TrainingParticipantNominated, $actor, $participant, $participant->organization_id,
            newValues: ['employee_number' => $employee->employee_number, 'program' => $session->program?->title], request: $request);

        return $confirm ? $this->confirm($participant, $actor, $request) : $participant;
    }

    public function confirm(TrainingParticipant $participant, User $actor, ?Request $request = null): TrainingParticipant
    {
        return DB::transaction(function () use ($participant, $actor, $request): TrainingParticipant {
            $session = TrainingSession::query()->whereKey($participant->session_id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($session);
            if ($participant->status !== TrainingParticipant::STATUS_NOMINATED) {
                return $participant;
            }
            $confirmed = $session->participants()->where('status', TrainingParticipant::STATUS_CONFIRMED)->count();
            if ($confirmed >= $session->capacity) {
                throw ValidationException::withMessages(['participant' => __('training::messages.participant.session_full', ['count' => $session->capacity])]);
            }
            $participant->forceFill(['status' => TrainingParticipant::STATUS_CONFIRMED, 'confirmed_by' => $actor->getKey(), 'confirmed_at' => now()])->save();
            $this->audit->execute(AuditEventType::TrainingParticipantConfirmed, $actor, $participant, $participant->organization_id,
                newValues: ['program' => $session->program?->title], request: $request);
            $this->notifier->invited($participant);

            return $participant;
        });
    }

    /** Take a nominee or a confirmed participant off a session that has not been held yet. */
    public function remove(TrainingParticipant $participant, User $actor, ?Request $request = null): void
    {
        $session = $participant->session;
        if (! $session instanceof TrainingSession || ! $session->isScheduled()) {
            throw ValidationException::withMessages(['session' => __('training::messages.session.not_scheduled')]);
        }
        $this->audit->execute(AuditEventType::TrainingParticipantRemoved, $actor, $participant, $participant->organization_id,
            oldValues: ['status' => $participant->status, 'employee_id' => $participant->employee_id, 'program' => $session->program?->title], request: $request);
        $participant->delete();
    }

    /**
     * Close a session that was held: a result for every confirmed participant.
     * A nomination that was never confirmed took no part and is dropped.
     *
     * @param  array<string, array{outcome: string, days_attended?: int|null}>  $results  keyed by participant id
     */
    public function complete(TrainingSession $session, array $results, User $actor, ?Request $request = null): TrainingSession
    {
        $finished = DB::transaction(function () use ($session, $results, $actor, $request): array {
            $session = TrainingSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if (! $session->isScheduled()) {
                throw ValidationException::withMessages(['session' => __('training::messages.session.not_scheduled')]);
            }
            if ($session->starts_on->toDateString() > $this->calendar->today()) {
                throw ValidationException::withMessages(['session' => __('training::messages.session.not_started')]);
            }
            $confirmed = $session->participants()->where('status', TrainingParticipant::STATUS_CONFIRMED)->get();
            if ($confirmed->isEmpty()) {
                throw ValidationException::withMessages(['session' => __('training::messages.session.no_participants')]);
            }

            $year = $session->program?->budget_year ?? $this->calendar->currentBudgetYear();
            $counts = [];
            $finished = [];
            foreach ($confirmed as $participant) {
                $result = $results[$participant->id] ?? null;
                $outcome = is_array($result) ? ($result['outcome'] ?? null) : null;
                if (! in_array($outcome, TrainingParticipant::OUTCOMES, true)) {
                    throw ValidationException::withMessages(['results' => __('training::messages.session.result_missing')]);
                }
                $days = $outcome === TrainingParticipant::STATUS_ABSENT ? 0 : min($session->days(), max(0, (int) ($result['days_attended'] ?? $session->days())));
                $participant->forceFill([
                    'status' => $outcome,
                    'days_attended' => $days,
                    'certificate_number' => $outcome === TrainingParticipant::STATUS_COMPLETED ? $this->nextCertificateNumber($year) : null,
                ])->save();
                $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;
                if ($outcome === TrainingParticipant::STATUS_COMPLETED) {
                    $finished[] = $participant;
                }
            }
            $session->participants()->where('status', TrainingParticipant::STATUS_NOMINATED)->delete();
            $session->forceFill(['status' => TrainingSession::STATUS_COMPLETED, 'completed_at' => now(), 'completed_by' => $actor->getKey()])->save();

            $this->audit->execute(AuditEventType::TrainingSessionCompleted, $actor, $session,
                newValues: ['program' => $session->program?->title, ...$counts], request: $request);

            return [$session, $finished];
        });

        foreach ($finished[1] as $participant) {
            $this->notifier->completed($participant);
        }

        return $finished[0];
    }

    /** @param array{content_rating: int, trainer_rating: int, organization_rating: int, usefulness_rating: int, comment?: string|null} $data */
    public function evaluate(TrainingParticipant $participant, array $data): TrainingEvaluation
    {
        if ($participant->status !== TrainingParticipant::STATUS_COMPLETED) {
            throw ValidationException::withMessages(['participant' => __('training::messages.evaluation.not_completed')]);
        }
        if ($participant->evaluation()->exists()) {
            throw ValidationException::withMessages(['participant' => __('training::messages.evaluation.already_given')]);
        }

        return TrainingEvaluation::query()->create([...$data, 'participant_id' => $participant->id, 'comment' => $data['comment'] ?? null]);
    }

    private function assertOpen(TrainingSession $session): void
    {
        if (! $session->isScheduled() || $session->ends_on->toDateString() < $this->calendar->today()) {
            throw ValidationException::withMessages(['session' => __('training::messages.session.not_scheduled')]);
        }
    }

    /** TRN-<budget year>-<running number>. Called inside the completing transaction. */
    private function nextCertificateNumber(int $year): string
    {
        $prefix = "TRN-{$year}-";
        $next = TrainingParticipant::query()->where('certificate_number', 'like', $prefix.'%')->count() + 1;
        do {
            $number = $prefix.str_pad((string) $next++, 5, '0', STR_PAD_LEFT);
        } while (TrainingParticipant::query()->where('certificate_number', $number)->exists());

        return $number;
    }
}
