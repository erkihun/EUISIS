<?php

declare(strict_types=1);

namespace Modules\Training\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Training\Application\Services\TrainingAccess;
use Modules\Training\Application\Services\TrainingNeeds;
use Modules\Training\Application\Services\TrainingPresenter;
use Modules\Training\Domain\Models\TrainingNeed;
use Modules\Training\Domain\Models\TrainingRound;
use Modules\Training\Domain\Models\TrainingTopic;

/**
 * Training > Our training needs: an institution's HR officer enters what the
 * institution needs in an open round and sends the list (ADR 0069 §3).
 * Every action re-checks the permission and the organization scope.
 */
class NeedController extends Controller
{
    public function __construct(
        private readonly TrainingAccess $access,
        private readonly TrainingNeeds $needs,
        private readonly TrainingPresenter $presenter,
    ) {}

    /** The rounds, with what the chosen institution has in each. */
    public function index(Request $request): Response
    {
        [$organizations, $organization] = $this->institution($request);

        $rounds = TrainingRound::query()->where('status', '!=', TrainingRound::STATUS_DRAFT)
            ->orderByRaw("case status when 'open' then 0 else 1 end")->orderByDesc('closes_on')->orderBy('id')
            ->paginate(25)->withQueryString();
        $counts = $organization === null ? collect() : TrainingNeed::query()
            ->where('organization_id', $organization['id'])->whereIn('round_id', $rounds->pluck('id'))
            ->selectRaw('round_id, status, count(*) as needs')->groupBy('round_id', 'status')->get()->groupBy('round_id');

        return Inertia::render('modules/training/Needs', [
            'trainingRounds' => $rounds->through(fn (TrainingRound $round): array => [
                ...$this->presenter->round($round),
                'counts' => ($counts->get($round->id) ?? collect())->mapWithKeys(fn ($row): array => [(string) $row->status => (int) $row->needs])->all(),
            ]),
            'trainingOrganizations' => $organizations,
            'trainingOrganization' => $organization,
        ]);
    }

    /** The institution's list of needs in one round. */
    public function round(Request $request, TrainingRound $round): Response
    {
        abort_if($round->status === TrainingRound::STATUS_DRAFT, 404);
        [$organizations, $organization] = $this->institution($request);

        $needs = $organization === null ? [] : TrainingNeed::query()->with('program:id,title')
            ->where('round_id', $round->id)->where('organization_id', $organization['id'])
            ->orderByRaw("case priority when 'high' then 0 when 'medium' then 1 else 2 end")->orderBy('title')->orderBy('id')
            ->get()->map(fn (TrainingNeed $need): array => $this->presenter->need($need))->all();

        return Inertia::render('modules/training/NeedsRound', [
            'trainingRound' => $this->presenter->round($round),
            'trainingNeeds' => $needs,
            'trainingOrganizations' => $organizations,
            'trainingOrganization' => $organization,
        ]);
    }

    public function create(Request $request, TrainingRound $round): Response
    {
        abort_if($round->status === TrainingRound::STATUS_DRAFT, 404);
        [, $organization] = $this->institution($request);
        abort_if($organization === null, 403);

        return Inertia::render('modules/training/NeedForm', [
            'trainingRound' => $this->presenter->round($round),
            'trainingNeed' => null,
            'trainingOrganization' => $organization,
            'trainingTopics' => $this->topics($round, null),
        ]);
    }

    public function store(Request $request, TrainingRound $round): RedirectResponse
    {
        $organizationId = (string) $request->input('organization_id');
        abort_unless(Str::isUuid($organizationId), 404);
        abort_unless($this->access->canManageNeedsOf($request->user(), $organizationId), 403);
        $this->needs->saveNeed(null, $round, $organizationId, $this->validated($request, $round), $request->user());

        return redirect()->route('training.needs.round', [$round, 'organization' => $organizationId])->with('success', __('training::messages.flash.need_saved'));
    }

    public function edit(Request $request, TrainingNeed $need): Response
    {
        abort_unless($this->access->canManageNeedsOf($request->user(), $need->organization_id), 403);
        $need->loadMissing(['round', 'organization:id,name_en,name_am', 'program:id,title']);

        return Inertia::render('modules/training/NeedForm', [
            'trainingRound' => $this->presenter->round($need->round),
            'trainingNeed' => $this->presenter->need($need),
            'trainingOrganization' => $this->presenter->organization($need->organization),
            'trainingTopics' => $this->topics($need->round, $need->topic_id),
        ]);
    }

    public function update(Request $request, TrainingNeed $need): RedirectResponse
    {
        abort_unless($this->access->canManageNeedsOf($request->user(), $need->organization_id), 403);
        $this->needs->saveNeed($need, $need->round, $need->organization_id, $this->validated($request, $need->round, $need), $request->user());

        return redirect()->route('training.needs.round', [$need->round_id, 'organization' => $need->organization_id])->with('success', __('training::messages.flash.need_saved'));
    }

    public function destroy(Request $request, TrainingNeed $need): RedirectResponse
    {
        abort_unless($this->access->canManageNeedsOf($request->user(), $need->organization_id), 403);
        $this->needs->deleteNeed($need);

        return redirect()->route('training.needs.round', [$need->round_id, 'organization' => $need->organization_id])->with('success', __('training::messages.flash.need_removed'));
    }

    public function submit(Request $request, TrainingRound $round): RedirectResponse
    {
        $data = $request->validate(['organization_id' => ['required', 'uuid']]);
        abort_unless($this->access->canManageNeedsOf($request->user(), $data['organization_id']), 403);
        $organization = Organization::query()->findOrFail($data['organization_id']);

        $count = $this->needs->submit($round, $organization, $request->user(), $request);

        return back()->with('success', trans_choice('training::messages.flash.needs_sent', $count, ['count' => $count]));
    }

    /** The needs collection form (ADR 0069 §3). @return array<string, mixed> */
    private function validated(Request $request, TrainingRound $round, ?TrainingNeed $current = null): array
    {
        // A subject picked from the list brings its own name and field of training.
        $topicId = $request->input('topic_id');
        $topic = is_string($topicId) && Str::isUuid($topicId) ? TrainingTopic::query()->find($topicId) : null;
        if ($topic !== null) {
            $request->merge(['title' => $topic->title, 'category' => $topic->category]);
        }
        $keepsTopic = $current !== null && $topic !== null && $current->topic_id === $topic->id;
        $offered = $topic !== null && $topic->is_active && $round->topics()->whereKey($topic->id)->exists();

        return $request->validate([
            'topic_id' => ['nullable', 'uuid', function (string $attribute, mixed $value, \Closure $fail) use ($topic, $keepsTopic, $offered): void {
                if ($topic === null || (! $offered && ! $keepsTopic)) {
                    $fail(__('training::messages.need.topic_unavailable'));
                }
            }],
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(TrainingNeed::CATEGORIES)],
            'source' => ['required', Rule::in(TrainingNeed::SOURCES)],
            'gap' => ['required', 'string', 'min:10', 'max:2000'],
            'target_group' => ['required', 'string', 'max:255'],
            'male_count' => ['required', 'integer', 'min:0', 'max:5000'],
            'female_count' => ['required', 'integer', 'min:0', 'max:5000', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                if ((int) $value + (int) $request->input('male_count') < 1) {
                    $fail(__('training::messages.need.no_participants'));
                }
            }],
            'priority' => ['required', Rule::in(TrainingNeed::PRIORITIES)],
            'preferred_quarter' => ['nullable', 'integer', 'between:1,4'],
            'expected_result' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'topic_id' => __('training::messages.fields.need_title'),
            'title' => __('training::messages.fields.need_title'),
            'category' => __('training::messages.fields.category'),
            'source' => __('training::messages.fields.source'),
            'gap' => __('training::messages.fields.gap'),
            'target_group' => __('training::messages.fields.target_group'),
            'male_count' => __('training::messages.fields.male_count'),
            'female_count' => __('training::messages.fields.female_count'),
            'priority' => __('training::messages.fields.priority'),
            'preferred_quarter' => __('training::messages.fields.preferred_quarter'),
            'expected_result' => __('training::messages.fields.expected_result'),
        ]);
    }

    /**
     * The subjects offered on the form: those the training unit chose for the
     * round and still offers, and the one the need already has.
     *
     * @return list<array{id: string, title: string, category: string, description: string|null}>
     */
    private function topics(TrainingRound $round, ?string $currentId): array
    {
        $chosen = $round->topics()->pluck('training_topics.id')->all();

        return TrainingTopic::query()
            ->where(fn ($query) => $query->where(fn ($inner) => $inner->where('is_active', true)->whereIn('id', $chosen))->when($currentId !== null, fn ($inner) => $inner->orWhere('id', $currentId)))
            ->orderBy('title')->orderBy('id')->get(['id', 'title', 'category', 'description'])
            ->map(fn (TrainingTopic $topic): array => ['id' => $topic->id, 'title' => $topic->title, 'category' => $topic->category, 'description' => $topic->description])
            ->all();
    }

    /**
     * The institutions the officer enters needs for, and the one chosen with
     * ?organization= (the only one when there is one). 403 without the
     * permission or outside the scope.
     *
     * @return array{0: list<array{id: string, name_en: string|null, name_am: string|null}>, 1: array{id: string, name_en: string|null, name_am: string|null}|null}
     */
    private function institution(Request $request): array
    {
        $user = $request->user();
        abort_unless($user->can('training.needs.manage'), 403);
        $organizations = $this->access->needOrganizations($user);
        $requested = is_string($request->query('organization')) ? (string) $request->query('organization') : '';

        if ($requested !== '') {
            abort_unless(Str::isUuid($requested), 404);
            abort_unless($this->access->canManageNeedsOf($user, $requested), 403);
            $chosen = collect($organizations)->firstWhere('id', $requested);
            abort_if($chosen === null, 404);

            return [$organizations, $chosen];
        }

        return [$organizations, count($organizations) === 1 ? $organizations[0] : null];
    }
}
