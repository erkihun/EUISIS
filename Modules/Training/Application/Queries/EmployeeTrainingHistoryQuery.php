<?php

declare(strict_types=1);

namespace Modules\Training\Application\Queries;

use Modules\Training\Contracts\EmployeeTrainingHistory;
use Modules\Training\Domain\Models\TrainingParticipant;

/** Reads the finished trainings of one employee (ADR 0069). */
final class EmployeeTrainingHistoryQuery implements EmployeeTrainingHistory
{
    public function completedFor(string $employeeId): array
    {
        return TrainingParticipant::query()
            ->where('employee_id', $employeeId)->where('status', TrainingParticipant::STATUS_COMPLETED)
            ->with('session.program')->get()
            ->filter(fn (TrainingParticipant $participant): bool => $participant->session?->program !== null)
            ->sortByDesc(fn (TrainingParticipant $participant): string => $participant->session->starts_on->toDateString())
            ->map(fn (TrainingParticipant $participant): array => [
                'title' => $participant->session->program->title,
                'category' => $participant->session->program->category,
                'starts_on' => $participant->session->starts_on->toDateString(),
                'ends_on' => $participant->session->ends_on->toDateString(),
                'days_attended' => $participant->days_attended,
                'certificate_number' => $participant->certificate_number,
            ])->values()->all();
    }
}
