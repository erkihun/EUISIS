<?php

declare(strict_types=1);

namespace Modules\Training\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Training\Application\Services\TrainingAccess;
use Modules\Training\Application\Services\TrainingCalendar;
use Modules\Training\Application\Services\TrainingNeeds;
use Modules\Training\Application\Services\TrainingPresenter;
use Modules\Training\Domain\Models\TrainingNeed;
use Modules\Training\Domain\Models\TrainingProgram;
use Modules\Training\Domain\Models\TrainingRound;
use Modules\Training\Domain\Models\TrainingTopic;

/**
 * Training > Needs rounds: the training unit opens a round, follows what the
 * institutions send and decides on every need (ADR 0069 §2, §4).
 */
class RoundController extends Controller
{
    public function __construct(
        private readonly TrainingAccess $access,
        private readonly TrainingNeeds $needs,
        private readonly TrainingPresenter $presenter,
        private readonly TrainingCalendar $calendar,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($this->access->canManage($request->user()), 403);

        $rounds = TrainingRound::query()
            ->withCount([
                'needs as waiting_count' => fn (Builder $q) => $q->where('status', TrainingNeed::STATUS_SUBMITTED),
                'needs as accepted_count' => fn (Builder $q) => $q->where('status', TrainingNeed::STATUS_ACCEPTED),
                'needs as sent_count' => fn (Builder $q) => $q->whereNotIn('status', [TrainingNeed::STATUS_DRAFT]),
            ])
            ->orderByDesc('budget_year')->orderByDesc('opens_on')->orderBy('id')
            ->paginate(25)->withQueryString();

        return Inertia::render('modules/training/Rounds', [
            'trainingRounds' => $rounds->through(fn (TrainingRound $round): array => [
                ...$this->presenter->round($round),
                'waiting_count' => (int) $round->waiting_count,
                'accepted_count' => (int) $round->accepted_count,
                'sent_count' => (int) $round->sent_count,
            ]),
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless($this->access->canManage($request->user()), 403);

        return Inertia::render('modules/training/RoundForm', [
            'trainingRound' => null,
            'trainingBudgetYear' => $this->calendar->currentBudgetYear(),
            'trainingToday' => $this->calendar->today(),
            'trainingTopics' => $this->topics([]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $round = $this->needs->saveRound(null, $this->validated($request), $request->user(), $request);

        return redirect()->route('training.rounds.show', $round)->with('success', __('training::messages.flash.round_saved'));
    }

    public function edit(Request $request, TrainingRound $round): Response
    {
        abort_unless($this->access->canManage($request->user()), 403);

        return Inertia::render('modules/training/RoundForm', [
            'trainingRound' => [...$this->presenter->round($round), 'has_needs' => $round->needs()->exists(), 'topic_ids' => $chosen = $round->topics()->pluck('training_topics.id')->all()],
            'trainingBudgetYear' => $this->calendar->currentBudgetYear(),
            'trainingToday' => $this->calendar->today(),
            'trainingTopics' => $this->topics($chosen),
        ]);
    }

    public function update(Request $request, TrainingRound $round): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $this->needs->saveRound($round, $this->validated($request), $request->user(), $request);

        return redirect()->route('training.rounds.show', $round)->with('success', __('training::messages.flash.round_saved'));
    }

    public function open(Request $request, TrainingRound $round): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $this->needs->openRound($round, $request->user(), $request);

        return back()->with('success', __('training::messages.flash.round_opened'));
    }

    public function close(Request $request, TrainingRound $round): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $this->needs->closeRound($round, $request->user(), $request);

        return back()->with('success', __('training::messages.flash.round_closed'));
    }

    /** The needs every institution sent in this round, to decide on. Drafts stay with the institution and are not shown. */
    public function show(Request $request, TrainingRound $round): Response
    {
        abort_unless($this->access->canManage($request->user()), 403);

        $statuses = [TrainingNeed::STATUS_SUBMITTED, TrainingNeed::STATUS_ACCEPTED, TrainingNeed::STATUS_RETURNED, TrainingNeed::STATUS_DECLINED];
        $status = in_array($request->query('status'), $statuses, true) ? (string) $request->query('status') : '';
        $category = in_array($request->query('category'), TrainingNeed::CATEGORIES, true) ? (string) $request->query('category') : '';
        $priority = in_array($request->query('priority'), TrainingNeed::PRIORITIES, true) ? (string) $request->query('priority') : '';
        $organization = is_string($request->query('organization')) ? trim((string) $request->query('organization')) : '';
        $search = is_string($request->query('search')) ? trim((string) $request->query('search')) : '';

        // What was sent at least once: a returned need was sent before it came back.
        $sent = fn (): Builder => TrainingNeed::query()->where('round_id', $round->id)->whereNotNull('submitted_at');

        $needs = $sent()->with(['organization:id,name_en,name_am', 'program:id,title'])
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status))
            ->when($category !== '', fn (Builder $q) => $q->where('category', $category))
            ->when($priority !== '', fn (Builder $q) => $q->where('priority', $priority))
            ->when($organization !== '', fn (Builder $q) => $q->where('organization_id', $organization))
            ->when($search !== '', fn (Builder $q) => $q->whereLike('title', '%'.addcslashes($search, '%_\\').'%', caseSensitive: false))
            ->orderByRaw("case status when 'submitted' then 0 when 'returned' then 1 when 'accepted' then 2 else 3 end")
            ->orderByRaw("case priority when 'high' then 0 when 'medium' then 1 else 2 end")
            ->orderBy('title')->orderBy('id')
            ->paginate(50)->withQueryString();

        $totals = $sent()->selectRaw('status, count(*) as needs, sum(male_count) as male, sum(female_count) as female')->groupBy('status')->get()
            ->mapWithKeys(fn ($row): array => [(string) $row->status => ['needs' => (int) $row->needs, 'male' => (int) $row->male, 'female' => (int) $row->female]])->all();

        $institutions = Organization::query()->whereIn('id', $sent()->select('organization_id'))->orderBy('name_am')->orderBy('id')
            ->get(['id', 'name_en', 'name_am'])->map(fn (Organization $org): array => $this->presenter->organization($org))->values()->all();

        return Inertia::render('modules/training/RoundShow', [
            'trainingRound' => $this->presenter->round($round),
            'trainingNeeds' => $needs->through(fn (TrainingNeed $need): array => $this->presenter->need($need)),
            'trainingTotals' => $totals,
            'trainingInstitutions' => $institutions,
            'trainingPrograms' => TrainingProgram::query()->where('budget_year', $round->budget_year)->where('status', TrainingProgram::STATUS_PLANNED)
                ->orderBy('title')->get(['id', 'title', 'category'])->map(fn (TrainingProgram $program): array => $program->only(['id', 'title', 'category']))->values()->all(),
            'trainingFilters' => ['status' => $status, 'category' => $category, 'priority' => $priority, 'organization' => $organization, 'search' => $search],
        ]);
    }

    public function decide(Request $request, TrainingRound $round): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        abort_if($round->status === TrainingRound::STATUS_DRAFT, 404);

        $accepting = $request->input('action') === 'accept';
        $newProgram = $accepting && ! $request->filled('program_id');
        $data = $request->validate([
            'action' => ['required', Rule::in(['accept', 'return', 'decline'])],
            'needs' => ['required', 'array', 'min:1', 'max:200'],
            'needs.*' => ['required', 'uuid', 'distinct'],
            'program_id' => ['nullable', 'uuid'],
            'program_title' => [Rule::requiredIf($newProgram), 'nullable', 'string', 'max:200'],
            'program_category' => [Rule::requiredIf($newProgram), 'nullable', Rule::in(TrainingNeed::CATEGORIES)],
            'note' => [Rule::requiredIf(! $accepting), 'nullable', 'string', 'min:3', 'max:500'],
        ], [], [
            'needs' => __('training::messages.fields.needs'),
            'program_title' => __('training::messages.fields.program_title'),
            'program_category' => __('training::messages.fields.category'),
            'note' => __('training::messages.fields.decision_note'),
        ]);

        $count = $this->needs->decide($round, array_values($data['needs']), $data['action'], $data, $request->user(), $request);

        return back()->with('success', trans_choice('training::messages.flash.needs_'.$data['action'], $count, ['count' => $count]));
    }

    /** @return array{title: string, budget_year: int, opens_on: string, closes_on: string, instructions?: string|null} */
    private function validated(Request $request): array
    {
        $year = $this->calendar->currentBudgetYear();

        // The same subject typed twice, or in other letter case, is one subject.
        $request->merge(['new_topics' => collect($request->input('new_topics', []))->filter(fn ($row): bool => is_array($row))
            ->map(fn (array $row): array => ['title' => trim((string) ($row['title'] ?? '')), 'category' => (string) ($row['category'] ?? '')])
            ->unique(fn (array $row): string => mb_strtolower($row['title']))->values()->all()]);

        /** @var array{title: string, budget_year: int, opens_on: string, closes_on: string, instructions?: string|null, topic_ids?: list<string>, new_topics?: list<array{title: string, category: string}>} $data */
        $data = $request->validate([
            'topic_ids' => ['array', 'max:500'],
            'topic_ids.*' => ['uuid', 'distinct', Rule::exists('training_topics', 'id')],
            'new_topics' => ['array', 'max:50'],
            'new_topics.*.title' => ['required', 'string', 'max:200'],
            'new_topics.*.category' => ['required', Rule::in(TrainingNeed::CATEGORIES)],
            'title' => ['required', 'string', 'max:200'],
            'budget_year' => ['required', 'integer', 'between:'.($year - 1).','.($year + 2)],
            'opens_on' => ['required', 'date_format:Y-m-d'],
            'closes_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:opens_on'],
            'instructions' => ['nullable', 'string', 'max:5000'],
        ], [], [
            'title' => __('training::messages.fields.round_title'),
            'budget_year' => __('training::messages.fields.budget_year'),
            'opens_on' => __('training::messages.fields.opens_on'),
            'closes_on' => __('training::messages.fields.closes_on'),
            'instructions' => __('training::messages.fields.instructions'),
            'topic_ids' => __('training::messages.fields.round_topics'),
            'new_topics.*.title' => __('training::messages.fields.topic_title'),
            'new_topics.*.category' => __('training::messages.fields.category'),
        ]);

        return [...$data, 'budget_year' => (int) $data['budget_year']];
    }

    /**
     * The unit's list to choose from on the round's form: the subjects it
     * offers, and those the round already has even when switched off since.
     *
     * @param  list<string>  $chosen
     * @return list<array{id: string, title: string, category: string, is_active: bool}>
     */
    private function topics(array $chosen): array
    {
        return TrainingTopic::query()->where('is_active', true)->when($chosen !== [], fn (Builder $query) => $query->orWhereIn('id', $chosen))
            ->orderBy('category')->orderBy('title')->orderBy('id')->get(['id', 'title', 'category', 'is_active'])
            ->map(fn (TrainingTopic $topic): array => ['id' => $topic->id, 'title' => $topic->title, 'category' => $topic->category, 'is_active' => $topic->is_active])
            ->all();
    }
}
