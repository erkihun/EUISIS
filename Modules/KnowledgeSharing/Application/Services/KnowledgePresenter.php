<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Application\Services;

use App\Models\Organization;
use Modules\KnowledgeSharing\Contracts\Data\KnowledgeStatus;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeAttachment;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeCategory;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeItem;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeReport;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeRevision;

/** Shapes knowledge for the pages. Nothing here decides access; the controllers do. */
class KnowledgePresenter
{
    /** @return array<string, mixed>|null */
    public function category(?KnowledgeCategory $category): ?array
    {
        return $category === null ? null : [
            'id' => $category->id, 'name_am' => $category->name_am, 'name_en' => $category->name_en,
            'sort_order' => $category->sort_order, 'is_active' => $category->is_active,
        ];
    }

    /** @return array<string, mixed>|null */
    public function organization(?Organization $organization): ?array
    {
        return $organization === null ? null : ['id' => $organization->id, 'name_en' => $organization->name_en, 'name_am' => $organization->name_am];
    }

    /**
     * A published item as a line of the library.
     *
     * @return array<string, mixed>
     */
    public function card(KnowledgeItem $item): array
    {
        $item->loadMissing(['author:id,name', 'organization:id,name_en,name_am', 'category']);

        return [
            'id' => $item->id,
            'reference_number' => $item->reference_number,
            'title' => $item->title,
            'summary' => $item->summary,
            'language' => $item->language,
            'shared_as' => $item->shared_as,
            'author' => $item->author?->name,
            'organization' => $this->organization($item->organization),
            'category' => $this->category($item->category),
            'published_at' => $item->published_at?->toIso8601String(),
            'first_published_at' => $item->first_published_at?->toIso8601String(),
            'view_count' => $item->view_count,
            'helpful_count' => $item->helpful_count,
            'removed_at' => $item->removed_at?->toIso8601String(),
            'removal_reason' => $item->removal_reason,
        ];
    }

    /**
     * One version, with or without its text.
     *
     * @return array<string, mixed>
     */
    public function revision(KnowledgeRevision $revision, bool $withBody = true): array
    {
        $revision->loadMissing(['category', 'attachments', 'reviewer:id,name']);

        return [
            'id' => $revision->id,
            'number' => $revision->number,
            'title' => $revision->title,
            'summary' => $revision->summary,
            'body' => $withBody ? $revision->body : null,
            'language' => $revision->language,
            'category' => $this->category($revision->category),
            'category_id' => $revision->category_id,
            'status' => $revision->status->value,
            'submitted_at' => $revision->submitted_at?->toIso8601String(),
            'due_at' => $revision->due_at?->toIso8601String(),
            'overdue' => $revision->status === KnowledgeStatus::Submitted && $revision->due_at !== null && $revision->due_at->isPast(),
            'reviewed_at' => $revision->reviewed_at?->toIso8601String(),
            'reviewer' => $revision->reviewer?->name,
            'review_comment' => $revision->review_comment,
            'attachments' => $revision->attachments->map(fn (KnowledgeAttachment $attachment): array => $this->attachment($attachment))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function attachment(KnowledgeAttachment $attachment): array
    {
        return [
            'id' => $attachment->id, 'name' => $attachment->original_name,
            'mime_type' => $attachment->mime_type, 'size_bytes' => $attachment->size_bytes,
        ];
    }

    /**
     * An item as its author sees it in "My shared knowledge": the newest version and what became of it.
     *
     * @return array<string, mixed>
     */
    public function mine(KnowledgeItem $item): array
    {
        $item->loadMissing(['latestRevision.category', 'organization:id,name_en,name_am']);
        $latest = $item->latestRevision;
        $status = $latest?->status ?? KnowledgeStatus::Draft;

        return [
            'id' => $item->id,
            'reference_number' => $item->reference_number,
            'shared_as' => $item->shared_as,
            'organization' => $this->organization($item->organization),
            'title' => $latest?->title ?? $item->title,
            'category' => $this->category($latest?->category),
            'status' => $status->value,
            'revision_number' => $latest?->number,
            'submitted_at' => $latest?->submitted_at?->toIso8601String(),
            'reviewed_at' => $latest?->reviewed_at?->toIso8601String(),
            'review_comment' => $latest?->review_comment,
            'is_visible' => $item->isVisible(),
            'was_published' => $item->first_published_at !== null,
            'removed_at' => $item->removed_at?->toIso8601String(),
            'removal_reason' => $item->removal_reason,
            'helpful_count' => $item->helpful_count,
            'view_count' => $item->view_count,
            'updated_at' => $latest?->updated_at?->toIso8601String(),
            // The author changes anything that is not waiting; withdraws what waits; throws away what is not published.
            'can_edit' => $status !== KnowledgeStatus::Submitted,
            'can_withdraw' => $status === KnowledgeStatus::Submitted,
            'can_discard' => $status !== KnowledgeStatus::Submitted
                && ($item->first_published_at === null || $status->editable() || $status === KnowledgeStatus::Rejected),
        ];
    }

    /**
     * A version in the central review list.
     *
     * @return array<string, mixed>
     */
    public function queued(KnowledgeRevision $revision): array
    {
        $revision->loadMissing(['item.author:id,name', 'item.organization:id,name_en,name_am', 'category', 'reviewer:id,name']);
        $item = $revision->item;

        return [
            ...$this->revision($revision, false),
            'item_id' => $item?->id,
            'reference_number' => $item?->reference_number,
            'shared_as' => $item?->shared_as,
            'author' => $item?->author?->name,
            'organization' => $this->organization($item?->organization),
            'is_update' => $item?->first_published_at !== null,
        ];
    }

    /** @return array<string, mixed> */
    public function report(KnowledgeReport $report): array
    {
        $report->loadMissing(['item.author:id,name', 'item.organization:id,name_en,name_am', 'reporter:id,name']);

        return [
            'id' => $report->id,
            'reason' => $report->reason,
            'status' => $report->status,
            'resolution' => $report->resolution,
            'resolution_note' => $report->resolution_note,
            'reporter' => $report->reporter?->name,
            'created_at' => $report->created_at?->toIso8601String(),
            'resolved_at' => $report->resolved_at?->toIso8601String(),
            'item' => $report->item === null ? null : [
                'id' => $report->item->id, 'reference_number' => $report->item->reference_number, 'title' => $report->item->title,
                'author' => $report->item->author?->name, 'organization' => $this->organization($report->item->organization),
                'is_visible' => $report->item->isVisible(),
            ],
        ];
    }
}
