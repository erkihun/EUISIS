<?php

declare(strict_types=1);

namespace Modules\Training\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Training\Application\Services\TrainingAccess;
use Modules\Training\Application\Services\TrainingParticipation;
use Modules\Training\Application\Services\TrainingPresenter;
use Modules\Training\Domain\Models\TrainingParticipant;
use Modules\Training\Domain\Models\TrainingSession;

/**
 * My Portal > My trainings (ADR 0069 §7): the trainings the signed-in
 * employee is invited to and has taken, and their opinion of a finished one.
 * No route here accepts an employee id.
 */
class MyTrainingController extends Controller
{
    public function __construct(
        private readonly TrainingAccess $access,
        private readonly TrainingParticipation $participation,
        private readonly TrainingPresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('training.view_own'), 403);
        $employee = $this->access->employeeOf($user);
        abort_if($employee === null, 403, __('training::messages.no_employee'));

        // A nomination is not an invitation yet: the employee sees a training once the training unit confirmed it.
        $rows = TrainingParticipant::query()->where('employee_id', $employee->id)->where('status', '!=', TrainingParticipant::STATUS_NOMINATED)
            ->with(['session.program', 'evaluation'])->get()
            ->filter(fn (TrainingParticipant $participant): bool => $participant->session?->program !== null)
            ->sortByDesc(fn (TrainingParticipant $participant): string => $participant->session->starts_on->toDateString())
            ->map(fn (TrainingParticipant $participant): array => [
                ...$this->presenter->participant($participant),
                'session' => $this->presenter->session($participant->session),
                'evaluation' => $this->presenter->evaluation($participant->evaluation),
            ])->values();

        $upcoming = fn (array $row): bool => $row['status'] === TrainingParticipant::STATUS_CONFIRMED && $row['session']['status'] === TrainingSession::STATUS_SCHEDULED;

        return Inertia::render('modules/training/MyTraining', [
            'trainingUpcoming' => $rows->filter($upcoming)->sortBy(fn (array $row): string => $row['session']['starts_on'])->values()->all(),
            'trainingHistory' => $rows->reject($upcoming)->reject(fn (array $row): bool => $row['session']['status'] === TrainingSession::STATUS_CANCELLED)->values()->all(),
        ]);
    }

    public function evaluate(Request $request, TrainingParticipant $participant): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('training.view_own'), 403);
        // Only one's own training: another employee's id answers as if it did not exist.
        abort_unless($this->access->employeeOf($user)?->id === $participant->employee_id, 404);

        $rating = ['required', 'integer', 'between:1,5'];
        $data = $request->validate([
            'content_rating' => $rating,
            'trainer_rating' => $rating,
            'organization_rating' => $rating,
            'usefulness_rating' => $rating,
            'comment' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'content_rating' => __('training::messages.fields.content_rating'),
            'trainer_rating' => __('training::messages.fields.trainer_rating'),
            'organization_rating' => __('training::messages.fields.organization_rating'),
            'usefulness_rating' => __('training::messages.fields.usefulness_rating'),
            'comment' => __('training::messages.fields.comment'),
        ]);

        $this->participation->evaluate($participant, array_map(fn ($value) => is_numeric($value) ? (int) $value : $value, $data));

        return back()->with('success', __('training::messages.flash.evaluation_saved'));
    }
}
