<?php

declare(strict_types=1);

namespace Modules\Training\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Training\Application\Services\TrainingAccess;
use Modules\Training\Application\Services\TrainingCalendar;
use Modules\Training\Application\Services\TrainingPlan;
use Modules\Training\Application\Services\TrainingPresenter;
use Modules\Training\Domain\Models\TrainingNeed;
use Modules\Training\Domain\Models\TrainingParticipant;
use Modules\Training\Domain\Models\TrainingProgram;
use Modules\Training\Domain\Models\TrainingSession;

/** Training > Yearly plan: the programs the training unit means to give in a budget year (ADR 0069 §5). */
class ProgramController extends Controller
{
    public function __construct(
        private readonly TrainingAccess $access,
        private readonly TrainingPlan $plan,
        private readonly TrainingPresenter $presenter,
        private readonly TrainingCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $current = $this->calendar->currentBudgetYear();
        $year = filter_var($request->query('year'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2200]]) ?: $current;
        $category = in_array($request->query('category'), TrainingNeed::CATEGORIES, true) ? (string) $request->query('category') : '';

        $programs = TrainingProgram::query()->where('budget_year', $year)
            ->when($category !== '', fn (Builder $q) => $q->where('category', $category))
            ->withCount(['needs', 'sessions' => fn (Builder $q) => $q->where('status', '!=', TrainingSession::STATUS_CANCELLED)])
            ->orderByRaw("case status when 'planned' then 0 else 1 end")->orderByRaw('planned_quarter is null')->orderBy('planned_quarter')->orderBy('title')->orderBy('id')
            ->paginate(50)->withQueryString();

        return Inertia::render('modules/training/Programs', [
            'trainingPrograms' => $programs->through(fn (TrainingProgram $program): array => $this->presenter->program($program)),
            'trainingFilters' => ['year' => $year, 'category' => $category],
            'trainingYears' => $this->years($current),
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $current = $this->calendar->currentBudgetYear();

        return Inertia::render('modules/training/ProgramForm', [
            'trainingProgram' => null,
            'trainingBudgetYear' => $current,
            'trainingYears' => $this->years($current),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $program = $this->plan->saveProgram(null, $this->validated($request), $request->user(), $request);

        return redirect()->route('training.programs.show', $program)->with('success', __('training::messages.flash.program_saved'));
    }

    public function show(Request $request, TrainingProgram $program): Response
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $program->loadCount(['needs', 'sessions' => fn (Builder $q) => $q->where('status', '!=', TrainingSession::STATUS_CANCELLED)]);

        $sessions = $program->sessions()->withCount([
            'participants as nominated_count' => fn (Builder $q) => $q->where('status', TrainingParticipant::STATUS_NOMINATED),
            'participants as confirmed_count' => fn (Builder $q) => $q->where('status', TrainingParticipant::STATUS_CONFIRMED),
            'participants as completed_count' => fn (Builder $q) => $q->where('status', TrainingParticipant::STATUS_COMPLETED),
        ])->orderBy('starts_on')->orderBy('id')->get();

        return Inertia::render('modules/training/ProgramShow', [
            'trainingProgram' => $this->presenter->program($program),
            'trainingNeeds' => $program->needs()->with('organization:id,name_en,name_am')->orderBy('title')->orderBy('id')->get()
                ->map(fn (TrainingNeed $need): array => $this->presenter->need($need))->all(),
            'trainingSessions' => $sessions->map(fn (TrainingSession $session): array => $this->presenter->session($session))->all(),
        ]);
    }

    public function edit(Request $request, TrainingProgram $program): Response
    {
        abort_unless($this->access->canManage($request->user()) && $program->isPlanned(), 403);
        $current = $this->calendar->currentBudgetYear();

        return Inertia::render('modules/training/ProgramForm', [
            'trainingProgram' => $this->presenter->program($program),
            'trainingBudgetYear' => $current,
            'trainingYears' => $this->years($current),
        ]);
    }

    public function update(Request $request, TrainingProgram $program): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $this->plan->saveProgram($program, $this->validated($request), $request->user(), $request);

        return redirect()->route('training.programs.show', $program)->with('success', __('training::messages.flash.program_saved'));
    }

    public function cancel(Request $request, TrainingProgram $program): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $this->plan->cancelProgram($program, $request->user(), $request);

        return redirect()->route('training.programs.index', ['year' => $program->budget_year])->with('success', __('training::messages.flash.program_cancelled'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $current = $this->calendar->currentBudgetYear();

        $data = $request->validate([
            'budget_year' => ['required', 'integer', 'between:'.($current - 1).','.($current + 2)],
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(TrainingNeed::CATEGORIES)],
            'objective' => ['nullable', 'string', 'max:2000'],
            'planned_participants' => ['required', 'integer', 'min:0', 'max:100000'],
            'planned_quarter' => ['nullable', 'integer', 'between:1,4'],
            'duration_days' => ['nullable', 'integer', 'between:1,365'],
            'budget_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ], [], [
            'budget_year' => __('training::messages.fields.budget_year'),
            'title' => __('training::messages.fields.program_title'),
            'category' => __('training::messages.fields.category'),
            'objective' => __('training::messages.fields.objective'),
            'planned_participants' => __('training::messages.fields.planned_participants'),
            'planned_quarter' => __('training::messages.fields.planned_quarter'),
            'duration_days' => __('training::messages.fields.duration_days'),
            'budget_amount' => __('training::messages.fields.budget_amount'),
        ]);

        return [
            ...$data,
            'budget_year' => (int) $data['budget_year'],
            'objective' => $data['objective'] ?? null,
            'planned_quarter' => $data['planned_quarter'] ?? null,
            'duration_days' => $data['duration_days'] ?? null,
            'budget_amount' => $data['budget_amount'] ?? null,
        ];
    }

    /** @return list<int> */
    private function years(int $current): array
    {
        $known = TrainingProgram::query()->distinct()->pluck('budget_year')->map(fn ($year): int => (int) $year)->all();
        $years = array_unique([...$known, $current - 1, $current, $current + 1]);
        rsort($years);

        return array_values($years);
    }
}
