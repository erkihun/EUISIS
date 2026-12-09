<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\KnowledgeSharing\Application\Services\KnowledgeAccess;
use Modules\KnowledgeSharing\Application\Services\KnowledgeItems;
use Modules\KnowledgeSharing\Application\Services\KnowledgePresenter;
use Modules\KnowledgeSharing\Contracts\Data\KnowledgeStatus;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeCategory;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeItem;

/**
 * Knowledge sharing > My shared knowledge. The author writes, sends for
 * review, corrects what was sent back, and offers a new version of what is
 * already published. No route here shows or changes another person's item.
 */
class MyKnowledgeController extends Controller
{
    public function __construct(
        private readonly KnowledgeAccess $access,
        private readonly KnowledgeItems $items,
        private readonly KnowledgePresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->maySharing($user), 403);

        return Inertia::render('modules/knowledge-sharing/Mine', [
            'knowledgeMine' => KnowledgeItem::query()->where('author_user_id', $user->getKey())
                ->with(['latestRevision.category', 'organization:id,name_en,name_am'])
                ->orderByDesc('updated_at')->paginate(25)->withQueryString()
                ->through(fn (KnowledgeItem $item): array => $this->presenter->mine($item)),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->maySharing($user), 403);

        return $this->form($user, null);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->maySharing($user), 403);
        $data = $this->validated($request, null);
        if (! $this->access->canShareAs($user, $data['shared_as'])) {
            throw ValidationException::withMessages(['shared_as' => __('knowledge_sharing::messages.errors.cannot_share_as')]);
        }

        $submit = $data['intent'] === 'submit';
        $this->items->save($user, null, $data, $request->file('files', []) ?? [], [], $submit);

        return redirect()->route('knowledge-sharing.mine.index')
            ->with('success', __('knowledge_sharing::messages.flash.'.($submit ? 'submitted' : 'saved')));
    }

    public function edit(Request $request, KnowledgeItem $item): Response
    {
        $user = $request->user();
        abort_unless($this->access->isAuthor($user, $item), 404);
        abort_unless($this->access->canEdit($user, $item), 403);

        return $this->form($user, $item);
    }

    /** POST, not PUT: the form may carry files. */
    public function update(Request $request, KnowledgeItem $item): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->isAuthor($user, $item), 404);
        abort_unless($this->access->canEdit($user, $item), 403);
        $data = $this->validated($request, $item);

        $submit = $data['intent'] === 'submit';
        $this->items->save($user, $item, $data, $request->file('files', []) ?? [], array_values($data['keep'] ?? []), $submit);

        return redirect()->route('knowledge-sharing.mine.index')
            ->with('success', __('knowledge_sharing::messages.flash.'.($submit ? 'submitted' : 'saved')));
    }

    public function withdraw(Request $request, KnowledgeItem $item): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->isAuthor($user, $item), 404);

        $this->items->withdraw($user, $item);

        return back()->with('success', __('knowledge_sharing::messages.flash.withdrawn'));
    }

    public function destroy(Request $request, KnowledgeItem $item): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->isAuthor($user, $item), 404);

        $this->items->discard($user, $item);

        return redirect()->route('knowledge-sharing.mine.index')->with('success', __('knowledge_sharing::messages.flash.discarded'));
    }

    private function maySharing(User $user): bool
    {
        return $user->can('knowledge_sharing.share') || $user->can('knowledge_sharing.share_for_institution');
    }

    private function form(User $user, ?KnowledgeItem $item): Response
    {
        $latest = $item?->latestRevision()->with(['attachments', 'category'])->first();
        abort_if($latest?->status === KnowledgeStatus::Submitted, 409, __('knowledge_sharing::messages.errors.waiting_for_review'));
        $organizationId = $item?->organization_id ?? $this->access->organizationOf($user);
        $organization = $organizationId === null ? null : Organization::query()->select(['id', 'name_en', 'name_am'])->find($organizationId);

        return Inertia::render('modules/knowledge-sharing/Form', [
            'knowledgeItem' => $item === null ? null : [
                'id' => $item->id,
                'reference_number' => $item->reference_number,
                'shared_as' => $item->shared_as,
                'is_visible' => $item->isVisible(),
                'was_published' => $item->first_published_at !== null,
                'revision' => $latest === null ? null : $this->presenter->revision($latest),
            ],
            'knowledgeCategories' => KnowledgeCategory::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($latest?->category_id !== null, fn ($w) => $w->orWhere('id', $latest->category_id)))
                ->orderBy('sort_order')->orderBy('name_en')->get()
                ->map(fn (KnowledgeCategory $category): array => (array) $this->presenter->category($category))->all(),
            'knowledgeInstitution' => $this->presenter->organization($organization),
            'knowledgeCan' => [
                'individual' => $this->access->canShareAs($user, KnowledgeItem::AS_INDIVIDUAL),
                'institution' => $this->access->canShareAs($user, KnowledgeItem::AS_INSTITUTION),
            ],
            'knowledgeLimits' => [
                'max_files' => KnowledgeItems::MAX_ATTACHMENTS,
                'max_kb' => KnowledgeItems::MAX_ATTACHMENT_KB,
                'formats' => KnowledgeItems::ATTACHMENT_FORMATS,
                'accept' => implode(',', array_map(static fn (string $format): string => ".{$format}", KnowledgeItems::ATTACHMENT_FORMATS)),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?KnowledgeItem $item): array
    {
        $current = $item?->latestRevision()->value('category_id');
        $field = static fn (string $key): string => (string) __("knowledge_sharing::messages.fields.{$key}");

        return $request->validate([
            'shared_as' => [$item === null ? 'required' : 'nullable', Rule::in([KnowledgeItem::AS_INDIVIDUAL, KnowledgeItem::AS_INSTITUTION])],
            'title' => ['required', 'string', 'min:5', 'max:200'],
            'summary' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'min:20', 'max:50000'],
            // A switched-off category stays valid only on the item that already carries it.
            'category_id' => ['required', 'uuid', Rule::exists('shared_knowledge_categories', 'id')->where(
                fn ($query) => $query->where(fn ($w) => $w->where('is_active', true)->when($current !== null, fn ($x) => $x->orWhere('id', $current)))
            )],
            'language' => ['required', Rule::in(['am', 'en'])],
            'files' => ['nullable', 'array', 'max:'.KnowledgeItems::MAX_ATTACHMENTS],
            'files.*' => ['file', 'max:'.KnowledgeItems::MAX_ATTACHMENT_KB, 'mimes:'.implode(',', KnowledgeItems::ATTACHMENT_FORMATS)],
            'keep' => ['nullable', 'array'],
            'keep.*' => ['uuid'],
            'intent' => ['required', Rule::in(['draft', 'submit'])],
        ], [], [
            'shared_as' => $field('shared_as'), 'title' => $field('title'), 'summary' => $field('summary'), 'body' => $field('body'),
            'category_id' => $field('category'), 'language' => $field('language'), 'files' => $field('files'), 'files.*' => $field('files'),
        ]);
    }
}
