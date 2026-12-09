<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Modules\KnowledgeSharing\Application\Services\KnowledgeAccess;
use Modules\KnowledgeSharing\Application\Services\KnowledgePresenter;
use Modules\KnowledgeSharing\Application\Services\KnowledgeReaders;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeAttachment;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeCategory;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeItem;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Knowledge sharing > Shared knowledge. What employees and institutions
 * shared and the central institution approved, for every employee of the
 * city to read. Nothing that is not approved is ever listed here.
 */
class LibraryController extends Controller
{
    public function __construct(
        private readonly KnowledgeAccess $access,
        private readonly KnowledgePresenter $presenter,
        private readonly KnowledgeReaders $readers,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('knowledge_sharing.view'), 403);

        $search = is_string($request->query('search')) ? trim((string) $request->query('search')) : '';
        $category = is_string($request->query('category')) ? (string) $request->query('category') : '';
        $sharedAs = in_array($request->query('shared_as'), [KnowledgeItem::AS_INDIVIDUAL, KnowledgeItem::AS_INSTITUTION], true) ? (string) $request->query('shared_as') : '';
        $sort = $request->query('sort') === 'helpful' ? 'helpful' : 'newest';

        $query = KnowledgeItem::query()->visible()->with(['author:id,name', 'organization:id,name_en,name_am', 'category'])
            ->when($category !== '', fn (Builder $q) => $q->where('category_id', $category))
            ->when($sharedAs !== '', fn (Builder $q) => $q->where('shared_as', $sharedAs))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('title', ci_like_operator(), $like)
                    ->orWhere('summary', ci_like_operator(), $like)
                    ->orWhere('reference_number', ci_like_operator(), $like)
                    ->orWhereHas('author', fn (Builder $a) => $a->where('name', ci_like_operator(), $like))
                    ->orWhereHas('organization', fn (Builder $o) => $o->where('name_en', ci_like_operator(), $like)->orWhere('name_am', ci_like_operator(), $like))
                    ->orWhereHas('publishedRevision', fn (Builder $r) => $r->where('body', ci_like_operator(), $like)));
            });
        $query = $sort === 'helpful'
            ? $query->orderByDesc('helpful_count')->orderByDesc('published_at')
            : $query->orderByDesc('published_at');

        return Inertia::render('modules/knowledge-sharing/Library', [
            'knowledgeItems' => $query->paginate(20)->withQueryString()->through(fn (KnowledgeItem $item): array => $this->presenter->card($item)),
            'knowledgeFilters' => ['search' => $search, 'category' => $category, 'shared_as' => $sharedAs, 'sort' => $sort === 'helpful' ? 'helpful' : ''],
            'knowledgeCategories' => $this->categoriesInUse(),
            'knowledgeCan' => [
                'share' => $user->can('knowledge_sharing.share') || $this->access->canShareAs($user, KnowledgeItem::AS_INSTITUTION),
                'review' => $this->access->isCentral($user),
            ],
        ]);
    }

    public function show(Request $request, KnowledgeItem $item): Response
    {
        $user = $request->user();
        abort_unless($this->access->canOpen($user, $item), $item->isVisible() ? 403 : 404);

        $isAuthor = $this->access->isAuthor($user, $item);
        if ($item->isVisible() && ! $isAuthor) {
            // One reading per sign-in, never the author's own.
            $seen = (array) $request->session()->get('knowledge_sharing.seen', []);
            if (! in_array($item->id, $seen, true)) {
                $this->readers->countView($item);
                $request->session()->put('knowledge_sharing.seen', array_slice([...$seen, $item->id], -200));
                $item->refresh();
            }
        }

        // Readers get the approved version. Before any approval, the author and the central institution see the newest one.
        $revision = $item->publishedRevision()->first() ?? $item->latestRevision()->first();
        abort_if($revision === null, 404);

        return Inertia::render('modules/knowledge-sharing/Show', [
            'knowledgeItem' => $this->presenter->card($item),
            'knowledgeRevision' => $this->presenter->revision($revision),
            'knowledgeState' => [
                'visible' => $item->isVisible(),
                'is_author' => $isAuthor,
                'marked' => $this->readers->hasMarked($user, $item),
                'reported' => $this->readers->hasOpenReport($user, $item),
            ],
            'knowledgeCan' => [
                'mark' => $item->isVisible() && ! $isAuthor && $user->can('knowledge_sharing.view'),
                'report' => $item->isVisible() && ! $isAuthor && $user->can('knowledge_sharing.view'),
                'edit' => $this->access->canEdit($user, $item),
                'remove' => $item->isVisible() && $this->access->canManage($user),
                'restore' => $item->removed_at !== null && $item->published_revision_id !== null && $this->access->canManage($user),
            ],
        ]);
    }

    public function helpful(Request $request, KnowledgeItem $item): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('knowledge_sharing.view') && $item->isVisible(), 404);

        $this->readers->toggleHelpful($user, $item);

        return back();
    }

    public function report(Request $request, KnowledgeItem $item): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('knowledge_sharing.view') && $item->isVisible(), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']], [], ['reason' => __('knowledge_sharing::messages.fields.report_reason')]);

        $this->readers->report($user, $item, $data['reason']);

        return back()->with('success', __('knowledge_sharing::messages.flash.reported'));
    }

    public function attachment(Request $request, KnowledgeAttachment $attachment): StreamedResponse
    {
        abort_unless($this->access->canDownload($request->user(), $attachment), 404);
        $disk = $attachment->disk ?: 'local';
        abort_unless(Storage::disk($disk)->exists($attachment->path), 404);

        return Storage::disk($disk)->download($attachment->path, $attachment->original_name ?: 'file');
    }

    /** Active categories, and any switched-off one that published knowledge still carries. */
    private function categoriesInUse(): array
    {
        $used = KnowledgeItem::query()->visible()->whereNotNull('category_id')->distinct()->pluck('category_id')->all();

        return KnowledgeCategory::query()
            ->where(fn (Builder $q) => $q->where('is_active', true)->orWhereIn('id', $used))
            ->orderBy('sort_order')->orderBy('name_en')->get()
            ->map(fn (KnowledgeCategory $category): array => (array) $this->presenter->category($category))->all();
    }
}
