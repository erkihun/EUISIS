<?php

declare(strict_types=1);

namespace Modules\Training\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Training\Application\Services\TrainingAccess;
use Modules\Training\Application\Services\TrainingCalendar;
use Modules\Training\Application\Services\TrainingPresenter;
use Modules\Training\Domain\Models\TrainingParticipant;
use Modules\Training\Domain\Models\TrainingProgram;
use Modules\Training\Domain\Models\TrainingSession;

/**
 * Training > Report: who was trained in a budget year, by institution and by
 * field of training (ADR 0069 §8). The training unit sees every institution;
 * anyone else the institutions in their scope.
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly TrainingAccess $access,
        private readonly TrainingCalendar $calendar,
        private readonly TrainingPresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('training.reports.view'), 403);
        $allowed = $this->access->reportOrganizations($user);
        $current = $this->calendar->currentBudgetYear();
        $year = filter_var($request->query('year'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2200]]) ?: $current;

        $programs = TrainingProgram::query()->where('budget_year', $year)->where('status', TrainingProgram::STATUS_PLANNED);
        $sessions = TrainingSession::query()->whereIn('program_id', (clone $programs)->select('id'));
        $participants = fn (): Builder => TrainingParticipant::query()
            ->whereIn('session_id', (clone $sessions)->where('status', TrainingSession::STATUS_COMPLETED)->select('id'))
            ->when($allowed !== null, fn (Builder $q) => $q->whereIn('organization_id', $allowed));

        $rows = $participants()->selectRaw('organization_id, status, gender, count(*) as people')->groupBy('organization_id', 'status', 'gender')->get();
        $blank = ['completed' => 0, 'incomplete' => 0, 'absent' => 0, 'female' => 0, 'male' => 0];
        $byInstitution = [];
        $totals = $blank;
        foreach ($rows as $row) {
            $key = (string) ($row->organization_id ?? '');
            $byInstitution[$key] ??= $blank;
            $status = (string) $row->status;
            if (! array_key_exists($status, $blank)) {
                continue;
            }
            $byInstitution[$key][$status] += (int) $row->people;
            $totals[$status] += (int) $row->people;
            // The gender figures count those who finished the training.
            if ($status === TrainingParticipant::STATUS_COMPLETED && in_array($row->gender, ['female', 'male'], true)) {
                $byInstitution[$key][$row->gender] += (int) $row->people;
                $totals[$row->gender] += (int) $row->people;
            }
        }
        $organizations = Organization::query()->whereIn('id', array_filter(array_keys($byInstitution)))->get(['id', 'name_en', 'name_am'])->keyBy('id');
        $institutions = collect($byInstitution)->map(fn (array $figures, string $id): array => [
            'organization' => $this->presenter->organization($organizations->get($id)),
            ...$figures,
        ])->sortByDesc('completed')->values()->all();

        $byCategory = $participants()->where('training_participants.status', TrainingParticipant::STATUS_COMPLETED)
            ->join('training_sessions', 'training_sessions.id', '=', 'training_participants.session_id')
            ->join('training_programs', 'training_programs.id', '=', 'training_sessions.program_id')
            ->selectRaw('training_programs.category as category, count(*) as people, count(distinct training_sessions.id) as sessions')
            ->groupBy('training_programs.category')->orderByDesc('people')->get()
            ->map(fn ($row): array => ['category' => (string) $row->category, 'completed' => (int) $row->people, 'sessions' => (int) $row->sessions])->all();

        return Inertia::render('modules/training/Report', [
            'trainingFilters' => ['year' => $year],
            'trainingYears' => array_values(array_unique([$current + 1, $current, $current - 1, $current - 2])),
            'trainingTotals' => [
                ...$totals,
                // The plan and the sessions are the city's; they are shown to the training unit only.
                'programs' => $allowed === null ? (clone $programs)->count() : null,
                'sessions_held' => $allowed === null ? (clone $sessions)->where('status', TrainingSession::STATUS_COMPLETED)->count() : null,
            ],
            'trainingByInstitution' => $institutions,
            'trainingByCategory' => $byCategory,
        ]);
    }
}
