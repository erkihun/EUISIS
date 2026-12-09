<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\KnowledgeSharing\Application\Services\KnowledgeAccess;
use Modules\KnowledgeSharing\Application\Services\KnowledgePresenter;
use Modules\KnowledgeSharing\Application\Services\KnowledgeReview;
use Modules\KnowledgeSharing\Contracts\Data\KnowledgeStatus;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeItem;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeReport;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeRevision;

/**
 * Knowledge sharing > Review. The central institution reads what was sent,
 * approves it, sends it back or refuses it; answers readers' reports; and
 * takes published knowledge down or puts it back.
 */
class ReviewController extends Controller
{
    private const TABS = ['waiting', 'decided', 'reports', 'removed'];

    public function __construct(
        private readonly KnowledgeAccess $access,
        private readonly KnowledgePresenter $presenter,
        private readonly KnowledgeReview $review,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->access->isCentral($user), 403);
        $canReview = $user->can('knowledge_sharing.review');
        $canManage = $this->access->canManage($user);

        $allowed = array_values(array_filter(self::TABS, static fn (string $tab): bool => in_array($tab, ['waiting', 'decided'], true) ? $canReview : $canManage));
        $tab = in_array($request->query('tab'), $allowed, true) ? (string) $request->query('tab') : $allowed[0];

        $rows = match ($tab) {
            'waiting' => KnowledgeRevision::query()->where('status', KnowledgeStatus::Submitted->value)
                ->with(['item.author:id,name', 'item.organization:id,name_en,name_am', 'category'])
                ->orderBy('submitted_at')->paginate(25)->withQueryString()
                ->through(fn (KnowledgeRevision $revision): array => $this->presenter->queued($revision)),
            'decided' => KnowledgeRevision::query()->whereNotNull('reviewed_at')
                ->with(['item.author:id,name', 'item.organization:id,name_en,name_am', 'category', 'reviewer:id,name'])
                ->orderByDesc('reviewed_at')->paginate(25)->withQueryString()
                ->through(fn (KnowledgeRevision $revision): array => $this->presenter->queued($revision)),
            'reports' => KnowledgeReport::query()->where('status', KnowledgeReport::OPEN)
                ->with(['item.author:id,name', 'item.organization:id,name_en,name_am', 'reporter:id,name'])
                ->orderBy('created_at')->paginate(25)->withQueryString()
                ->through(fn (KnowledgeReport $report): array => $this->presenter->report($report)),
            default => KnowledgeItem::query()->whereNotNull('removed_at')
                ->with(['author:id,name', 'organization:id,name_en,name_am', 'category'])
                ->orderByDesc('removed_at')->paginate(25)->withQueryString()
                ->through(fn (KnowledgeItem $item): array => $this->presenter->card($item)),
        };

        return Inertia::render('modules/knowledge-sharing/Review', [
            'knowledgeTab' => $tab,
            'knowledgeTabs' => $allowed,
            'knowledgeRows' => $rows,
            'knowledgeCounts' => [
                'waiting' => $canReview ? KnowledgeRevision::query()->where('status', KnowledgeStatus::Submitted->value)->count() : 0,
                'overdue' => $canReview ? KnowledgeRevision::query()->where('status', KnowledgeStatus::Submitted->value)->where('due_at', '<', now())->count() : 0,
                'reports' => $canManage ? KnowledgeReport::query()->where('status', KnowledgeReport::OPEN)->count() : 0,
                'removed' => $canManage ? KnowledgeItem::query()->whereNotNull('removed_at')->count() : 0,
            ],
            'knowledgeCan' => ['review' => $canReview, 'manage' => $canManage],
        ]);
    }

    public function show(Request $request, KnowledgeRevision $revision): Response
    {
        $user = $request->user();
        abort_unless($user->can('knowledge_sharing.review'), 403);
        // Drafts belong to their author alone: the central institution sees a version once it was sent.
        abort_if($revision->status === KnowledgeStatus::Draft, 404);
        $revision->load(['item.author:id,name', 'item.organization:id,name_en,name_am']);
        abort_if($revision->item === null, 404);

        return Inertia::render('modules/knowledge-sharing/ReviewShow', [
            'knowledgeItem' => $this->presenter->card($revision->item),
            'knowledgeRevision' => $this->presenter->revision($revision),
            'knowledgeReviewState' => [
                'is_update' => $revision->item->first_published_at !== null,
                'has_published' => $revision->item->published_revision_id !== null && $revision->item->published_revision_id !== $revision->id,
                'is_own' => $this->access->isAuthor($user, $revision->item),
                'author' => $revision->item->author?->name,
            ],
            'knowledgeCan' => ['decide' => $this->access->canReview($user, $revision)],
        ]);
    }

    public function approve(Request $request, KnowledgeRevision $revision): RedirectResponse
    {
        abort_unless($this->mayDecide($request->user(), $revision), 403);

        $this->review->approve($request->user(), $revision);

        return redirect()->route('knowledge-sharing.review.index')->with('success', __('knowledge_sharing::messages.flash.approved'));
    }

    public function sendBack(Request $request, KnowledgeRevision $revision): RedirectResponse
    {
        abort_unless($this->mayDecide($request->user(), $revision), 403);
        // Sending knowledge back always says why.
        $data = $request->validate(['comment' => ['required', 'string', 'min:5', 'max:1000']], [], ['comment' => __('knowledge_sharing::messages.fields.reason')]);

        $this->review->sendBack($request->user(), $revision, $data['comment']);

        return redirect()->route('knowledge-sharing.review.index')->with('success', __('knowledge_sharing::messages.flash.returned'));
    }

    public function reject(Request $request, KnowledgeRevision $revision): RedirectResponse
    {
        abort_unless($this->mayDecide($request->user(), $revision), 403);
        $data = $request->validate(['comment' => ['required', 'string', 'min:5', 'max:1000']], [], ['comment' => __('knowledge_sharing::messages.fields.reason')]);

        $this->review->reject($request->user(), $revision, $data['comment']);

        return redirect()->route('knowledge-sharing.review.index')->with('success', __('knowledge_sharing::messages.flash.rejected'));
    }

    public function remove(Request $request, KnowledgeItem $item): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']], [], ['reason' => __('knowledge_sharing::messages.fields.reason')]);

        $this->review->remove($request->user(), $item, $data['reason']);

        return redirect()->route('knowledge-sharing.review.index', ['tab' => 'removed'])->with('success', __('knowledge_sharing::messages.flash.removed'));
    }

    public function restore(Request $request, KnowledgeItem $item): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);

        $this->review->restore($request->user(), $item);

        return back()->with('success', __('knowledge_sharing::messages.flash.restored'));
    }

    public function resolveReport(Request $request, KnowledgeReport $report): RedirectResponse
    {
        abort_unless($this->access->canManage($request->user()), 403);
        $data = $request->validate([
            'resolution' => ['required', Rule::in([KnowledgeReport::KEPT, KnowledgeReport::REMOVED])],
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ], [], ['resolution' => __('knowledge_sharing::messages.fields.resolution'), 'note' => __('knowledge_sharing::messages.fields.reason')]);

        $this->review->resolveReport($request->user(), $report, $data['resolution'], $data['note']);

        return back()->with('success', __('knowledge_sharing::messages.flash.report_resolved'));
    }

    /** The permission and "not one's own"; the service checks that the version still waits. */
    private function mayDecide(User $user, KnowledgeRevision $revision): bool
    {
        $item = $revision->item;

        return $item !== null && $user->can('knowledge_sharing.review') && ! $this->access->isAuthor($user, $item);
    }
}
