<?php

declare(strict_types=1);

namespace Modules\Training\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Training\Domain\Models\TrainingNeed;
use Modules\Training\Domain\Models\TrainingTopic;

/**
 * Training > Training topics: the list of subjects the training unit offers
 * on the needs collection form (ADR 0069 §3a). A topic is never deleted: it
 * is switched off, and the needs that picked it keep it.
 */
class TopicController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeUnit($request);
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'category' => in_array($request->query('category'), TrainingNeed::CATEGORIES, true) ? (string) $request->query('category') : '',
        ];

        $topics = TrainingTopic::query()->withCount('needs')
            ->when($filters['search'] !== '', fn ($query) => $query->where('title', 'like', '%'.addcslashes($filters['search'], '%_\\').'%'))
            ->when($filters['category'] !== '', fn ($query) => $query->where('category', $filters['category']))
            ->orderByDesc('is_active')->orderBy('category')->orderBy('title')->orderBy('id')
            ->paginate(50)->withQueryString();

        return Inertia::render('modules/training/Topics', [
            'trainingTopics' => $topics->through(fn (TrainingTopic $topic): array => [...$this->present($topic), 'needs_count' => (int) $topic->needs_count]),
            'trainingFilters' => $filters,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeUnit($request);

        return Inertia::render('modules/training/TopicForm', ['trainingTopic' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeUnit($request);
        $topic = (new TrainingTopic)->forceFill(['created_by' => $request->user()->getKey(), 'is_active' => true]);
        $topic->fill($this->validated($request, null))->save();

        return redirect()->route('training.topics.index')->with('success', __('training::messages.flash.topic_saved'));
    }

    public function edit(Request $request, TrainingTopic $topic): Response
    {
        $this->authorizeUnit($request);

        return Inertia::render('modules/training/TopicForm', ['trainingTopic' => $this->present($topic)]);
    }

    public function update(Request $request, TrainingTopic $topic): RedirectResponse
    {
        $this->authorizeUnit($request);
        $topic->fill($this->validated($request, $topic))->save();

        return redirect()->route('training.topics.index')->with('success', __('training::messages.flash.topic_saved'));
    }

    /** Offers the topic on the form again, or stops offering it. */
    public function toggle(Request $request, TrainingTopic $topic): RedirectResponse
    {
        $this->authorizeUnit($request);
        $topic->forceFill(['is_active' => ! $topic->is_active])->save();

        return back()->with('success', __($topic->is_active ? 'training::messages.flash.topic_on' : 'training::messages.flash.topic_off'));
    }

    private function authorizeUnit(Request $request): void
    {
        abort_unless($request->user()->can('training.manage'), 403);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?TrainingTopic $topic): array
    {
        $request->merge(['title' => trim((string) $request->input('title'))]);

        return $request->validate([
            'title' => ['required', 'string', 'max:200', Rule::unique('training_topics', 'title')->ignore($topic?->id)],
            'category' => ['required', Rule::in(TrainingNeed::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'title' => __('training::messages.fields.topic_title'),
            'category' => __('training::messages.fields.category'),
            'description' => __('training::messages.fields.topic_description'),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(TrainingTopic $topic): array
    {
        return [
            'id' => $topic->id,
            'title' => $topic->title,
            'category' => $topic->category,
            'description' => $topic->description,
            'is_active' => $topic->is_active,
        ];
    }
}
