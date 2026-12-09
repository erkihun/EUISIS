<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Application\Services;

use App\Models\User;
use App\Services\OrganizationScope\OrganizationScopeService;
use Modules\KnowledgeSharing\Contracts\Data\KnowledgeStatus;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeAttachment;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeItem;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeRevision;

/**
 * Who may see and do what with shared knowledge (ADR 0068).
 *
 * Published knowledge is city-wide: every holder of the read permission sees
 * it, whatever their institution. Everything before publication is seen only
 * by its author and by the central institution. Nobody reviews their own.
 */
class KnowledgeAccess
{
    public function __construct(private readonly OrganizationScopeService $scope) {}

    /** The institution a user writes from: their current assignment's, or the one set on the account. */
    public function organizationOf(User $user): ?string
    {
        $organizationId = $user->employee?->currentAssignment?->organization_id ?? $user->default_organization_id;

        return $organizationId === null ? null : (string) $organizationId;
    }

    public function isAuthor(User $user, KnowledgeItem $item): bool
    {
        return $item->author_user_id !== null && (int) $item->author_user_id === (int) $user->getKey();
    }

    public function isCentral(User $user): bool
    {
        return $user->can('knowledge_sharing.review') || $user->can('knowledge_sharing.manage');
    }

    /** In one's own name, or in the name of one's institution (which takes its own permission and scope). */
    public function canShareAs(User $user, string $sharedAs): bool
    {
        if ($sharedAs === KnowledgeItem::AS_INSTITUTION) {
            $organizationId = $this->organizationOf($user);

            return $user->can('knowledge_sharing.share_for_institution')
                && $organizationId !== null
                && $this->scope->canAccessOrganization($user, $organizationId);
        }

        return $sharedAs === KnowledgeItem::AS_INDIVIDUAL && $user->can('knowledge_sharing.share');
    }

    /** Open the page of an item: readers when it is published, its author and the central institution always. */
    public function canOpen(User $user, KnowledgeItem $item): bool
    {
        if ($this->isAuthor($user, $item) || $this->isCentral($user)) {
            return true;
        }

        return $item->isVisible() && $user->can('knowledge_sharing.view');
    }

    /** Only the author changes an item, and only while they still hold the permission it was shared with. */
    public function canEdit(User $user, KnowledgeItem $item): bool
    {
        return $this->isAuthor($user, $item) && $this->canShareAs($user, (string) $item->shared_as);
    }

    /** Decide a version that waits for review. Never one's own. */
    public function canReview(User $user, KnowledgeRevision $revision): bool
    {
        $item = $revision->item;

        return $item !== null
            && $revision->status === KnowledgeStatus::Submitted
            && $user->can('knowledge_sharing.review')
            && ! $this->isAuthor($user, $item);
    }

    public function canManage(User $user): bool
    {
        return $user->can('knowledge_sharing.manage');
    }

    /** A file is read by whoever may read the version it belongs to. */
    public function canDownload(User $user, KnowledgeAttachment $attachment): bool
    {
        $revision = $attachment->revision;
        $item = $revision?->item;
        if ($revision === null || $item === null) {
            return false;
        }
        if ($this->isAuthor($user, $item) || $this->isCentral($user)) {
            return true;
        }

        return $item->isVisible() && $item->published_revision_id === $revision->id && $user->can('knowledge_sharing.view');
    }
}
