<?php

declare(strict_types=1);

namespace Modules\Training\Application\Services;

use App\Models\Employee;
use App\Models\Organization;
use Modules\Training\Domain\Models\TrainingEvaluation;
use Modules\Training\Domain\Models\TrainingNeed;
use Modules\Training\Domain\Models\TrainingParticipant;
use Modules\Training\Domain\Models\TrainingProgram;
use Modules\Training\Domain\Models\TrainingRound;
use Modules\Training\Domain\Models\TrainingSession;

/** The arrays the training pages receive (ADR 0069). Dates are civil dates "Y-m-d"; instants are ISO 8601. */
class TrainingPresenter
{
    public function __construct(private readonly TrainingCalendar $calendar) {}

    /** @return array<string, mixed> */
    public function round(TrainingRound $round): array
    {
        return [
            'id' => $round->id,
            'title' => $round->title,
            'budget_year' => $round->budget_year,
            'opens_on' => $round->opens_on->toDateString(),
            'closes_on' => $round->closes_on->toDateString(),
            'status' => $round->status,
            'instructions' => $round->instructions,
            'accepting' => $round->acceptsNeedsOn($this->calendar->today()),
        ];
    }

    /** @return array<string, mixed> */
    public function need(TrainingNeed $need): array
    {
        return [
            'id' => $need->id,
            'round_id' => $need->round_id,
            'organization' => $this->organization($need->relationLoaded('organization') ? $need->organization : null),
            'topic_id' => $need->topic_id,
            'title' => $need->title,
            'category' => $need->category,
            'source' => $need->source,
            'gap' => $need->gap,
            'target_group' => $need->target_group,
            'male_count' => $need->male_count,
            'female_count' => $need->female_count,
            'priority' => $need->priority,
            'preferred_quarter' => $need->preferred_quarter,
            'expected_result' => $need->expected_result,
            'status' => $need->status,
            'program' => $need->relationLoaded('program') && $need->program !== null ? ['id' => $need->program->id, 'title' => $need->program->title] : null,
            'decision_note' => $need->decision_note,
            'submitted_at' => $need->submitted_at?->toIso8601String(),
            'editable' => $need->isEditable(),
        ];
    }

    /** @return array<string, mixed> */
    public function program(TrainingProgram $program): array
    {
        return [
            'id' => $program->id,
            'budget_year' => $program->budget_year,
            'title' => $program->title,
            'category' => $program->category,
            'objective' => $program->objective,
            'planned_participants' => $program->planned_participants,
            'planned_quarter' => $program->planned_quarter,
            'duration_days' => $program->duration_days,
            'budget_amount' => $program->budget_amount,
            'status' => $program->status,
            'needs_count' => $program->needs_count ?? null,
            'sessions_count' => $program->sessions_count ?? null,
        ];
    }

    /** @return array<string, mixed> */
    public function session(TrainingSession $session): array
    {
        return [
            'id' => $session->id,
            'program' => $session->relationLoaded('program') && $session->program !== null
                ? ['id' => $session->program->id, 'title' => $session->program->title, 'category' => $session->program->category, 'budget_year' => $session->program->budget_year]
                : null,
            'starts_on' => $session->starts_on->toDateString(),
            'ends_on' => $session->ends_on->toDateString(),
            'days' => $session->days(),
            'venue' => $session->venue,
            'trainer' => $session->trainer,
            'capacity' => $session->capacity,
            'status' => $session->status,
            'notes' => $session->notes,
            'cancellation_reason' => $session->cancellation_reason,
            'nominated_count' => $session->nominated_count ?? null,
            'confirmed_count' => $session->confirmed_count ?? null,
            'completed_count' => $session->completed_count ?? null,
            // Nominations are taken until the last day of a scheduled session.
            'open' => $session->isScheduled() && $session->ends_on->toDateString() >= $this->calendar->today(),
            'started' => $session->starts_on->toDateString() <= $this->calendar->today(),
        ];
    }

    /** @return array<string, mixed> */
    public function participant(TrainingParticipant $participant): array
    {
        return [
            'id' => $participant->id,
            'employee' => $this->employee($participant->relationLoaded('employee') ? $participant->employee : null),
            'organization' => $this->organization($participant->relationLoaded('organization') ? $participant->organization : null),
            'status' => $participant->status,
            'days_attended' => $participant->days_attended,
            'certificate_number' => $participant->certificate_number,
        ];
    }

    /** @return array<string, mixed>|null */
    public function evaluation(?TrainingEvaluation $evaluation): ?array
    {
        return $evaluation === null ? null : $evaluation->only([...TrainingEvaluation::RATINGS, 'comment']);
    }

    /** @return array{id: string, employee_number: string|null, name_am: string|null, name_en: string|null, gender: string|null}|null */
    public function employee(?Employee $employee): ?array
    {
        return $employee === null ? null : [
            'id' => (string) $employee->id,
            'employee_number' => $employee->employee_number,
            'name_am' => $employee->full_name,
            'name_en' => $employee->name_en,
            'gender' => $employee->gender,
        ];
    }

    /** @return array{id: string, name_en: string|null, name_am: string|null}|null */
    public function organization(?Organization $organization): ?array
    {
        return $organization === null ? null : ['id' => (string) $organization->id, 'name_en' => $organization->name_en, 'name_am' => $organization->name_am];
    }
}
