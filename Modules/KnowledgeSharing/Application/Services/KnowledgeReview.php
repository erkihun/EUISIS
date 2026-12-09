<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\KnowledgeSharing\Contracts\Data\KnowledgeStatus;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeItem;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeReport;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeRevision;

/**
 * What the central institution decides (ADR 0068):
 *
 *   approve    the version becomes what readers see; the one before it is kept as history
 *   send back  the author corrects it; the reason is required
 *   refuse     it is not published; the reason is required
 *   take down  a published item is hidden from readers; the reason is required
 *   put back   a taken-down item is shown again
 *
 * Nobody decides their own knowledge. The reviewer never changes the text:
 * what is published is exactly what the author sent.
 */
class KnowledgeReview
{
    public function __construct(
        private readonly KnowledgeNotifier $notifier,
        private readonly WriteAuditLogAction $audit,
    ) {}

    public function approve(User $reviewer, KnowledgeRevision $revision): KnowledgeItem
    {
        $item = DB::transaction(function () use ($reviewer, $revision): KnowledgeItem {
            [$item, $locked] = $this->lockWaiting($reviewer, $revision);

            KnowledgeRevision::query()->where('item_id', $item->id)->where('status', KnowledgeStatus::Published->value)
                ->update(['status' => KnowledgeStatus::Superseded->value]);
            $locked->forceFill(['status' => KnowledgeStatus::Published, 'reviewed_by' => $reviewer->getKey(), 'reviewed_at' => now(), 'review_comment' => null])->save();

            $wasRemoved = $item->removed_at !== null;
            $item->forceFill([
                'published_revision_id' => $locked->id,
                'title' => $locked->title,
                'summary' => $locked->summary,
                'category_id' => $locked->category_id,
                'language' => $locked->language,
                'published_at' => now(),
                'first_published_at' => $item->first_published_at ?? now(),
                // An approved new version is a new decision of the central institution: it is shown.
                'removed_at' => null, 'removed_by' => null, 'removal_reason' => null,
            ])->save();
            $this->audit->execute(AuditEventType::KnowledgeApproved, $reviewer, $item, $item->organization_id, ['status' => KnowledgeStatus::Submitted->value], [
                'status' => KnowledgeStatus::Published->value, 'reference_number' => $item->reference_number,
                'revision' => $locked->number, 'title' => $locked->title, 'was_removed' => $wasRemoved,
            ]);

            return $item;
        });

        $this->notifier->toAuthor($item, 'published');

        return $item;
    }

    public function sendBack(User $reviewer, KnowledgeRevision $revision, string $comment): KnowledgeItem
    {
        return $this->decline($reviewer, $revision, KnowledgeStatus::Returned, AuditEventType::KnowledgeReturned, $comment);
    }

    public function reject(User $reviewer, KnowledgeRevision $revision, string $comment): KnowledgeItem
    {
        return $this->decline($reviewer, $revision, KnowledgeStatus::Rejected, AuditEventType::KnowledgeRejected, $comment);
    }

    /** Hide a published item from readers. Open reports about it are closed with it. */
    public function remove(User $manager, KnowledgeItem $item, string $reason): KnowledgeItem
    {
        $removed = DB::transaction(function () use ($manager, $item, $reason): KnowledgeItem {
            $locked = KnowledgeItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->isVisible()) {
                throw $this->invalid('reason', 'not_published');
            }
            $locked->forceFill(['removed_at' => now(), 'removed_by' => $manager->getKey(), 'removal_reason' => trim($reason)])->save();
            KnowledgeReport::query()->where('item_id', $locked->id)->where('status', KnowledgeReport::OPEN)->update([
                'status' => KnowledgeReport::RESOLVED, 'resolution' => KnowledgeReport::REMOVED, 'resolution_note' => trim($reason),
                'resolved_by' => $manager->getKey(), 'resolved_at' => now(),
            ]);
            $this->audit->execute(AuditEventType::KnowledgeRemoved, $manager, $locked, $locked->organization_id, ['visible' => true],
                ['visible' => false, 'reference_number' => $locked->reference_number, 'title' => $locked->title], trim($reason));

            return $locked;
        });

        $this->notifier->toAuthor($removed, 'removed');

        return $removed;
    }

    public function restore(User $manager, KnowledgeItem $item): KnowledgeItem
    {
        $restored = DB::transaction(function () use ($manager, $item): KnowledgeItem {
            $locked = KnowledgeItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->removed_at === null || $locked->published_revision_id === null) {
                throw $this->invalid('status', 'not_removed');
            }
            $locked->forceFill(['removed_at' => null, 'removed_by' => null, 'removal_reason' => null])->save();
            $this->audit->execute(AuditEventType::KnowledgeRestored, $manager, $locked, $locked->organization_id, ['visible' => false],
                ['visible' => true, 'reference_number' => $locked->reference_number, 'title' => $locked->title]);

            return $locked;
        });

        $this->notifier->toAuthor($restored, 'restored');

        return $restored;
    }

    /** Answer a reader's report: the item stays, or it is taken down. */
    public function resolveReport(User $manager, KnowledgeReport $report, string $resolution, string $note): KnowledgeReport
    {
        if ($report->status !== KnowledgeReport::OPEN) {
            throw $this->invalid('note', 'report_closed');
        }
        if ($resolution === KnowledgeReport::REMOVED) {
            // Taking the item down closes every open report about it, this one included.
            $this->remove($manager, $report->item()->firstOrFail(), $note);

            return $report->fresh();
        }

        return DB::transaction(function () use ($manager, $report, $note): KnowledgeReport {
            $locked = KnowledgeReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== KnowledgeReport::OPEN) {
                throw $this->invalid('note', 'report_closed');
            }
            $locked->forceFill([
                'status' => KnowledgeReport::RESOLVED, 'resolution' => KnowledgeReport::KEPT, 'resolution_note' => trim($note),
                'resolved_by' => $manager->getKey(), 'resolved_at' => now(),
            ])->save();
            $item = $locked->item()->first();
            $this->audit->execute(AuditEventType::KnowledgeReportResolved, $manager, $item, $item?->organization_id, ['status' => KnowledgeReport::OPEN],
                ['status' => KnowledgeReport::RESOLVED, 'resolution' => KnowledgeReport::KEPT, 'reference_number' => $item?->reference_number], trim($note));

            return $locked;
        });
    }

    private function decline(User $reviewer, KnowledgeRevision $revision, KnowledgeStatus $to, AuditEventType $event, string $comment): KnowledgeItem
    {
        $item = DB::transaction(function () use ($reviewer, $revision, $to, $event, $comment): KnowledgeItem {
            [$item, $locked] = $this->lockWaiting($reviewer, $revision);
            $locked->forceFill(['status' => $to, 'reviewed_by' => $reviewer->getKey(), 'reviewed_at' => now(), 'review_comment' => trim($comment)])->save();
            $this->audit->execute($event, $reviewer, $item, $item->organization_id, ['status' => KnowledgeStatus::Submitted->value],
                ['status' => $to->value, 'reference_number' => $item->reference_number, 'revision' => $locked->number, 'title' => $locked->title], trim($comment));

            return $item;
        });

        $this->notifier->toAuthor($item, $to->value);

        return $item;
    }

    /** @return array{0: KnowledgeItem, 1: KnowledgeRevision} */
    private function lockWaiting(User $reviewer, KnowledgeRevision $revision): array
    {
        $item = KnowledgeItem::query()->whereKey($revision->item_id)->lockForUpdate()->firstOrFail();
        $locked = KnowledgeRevision::query()->whereKey($revision->getKey())->lockForUpdate()->firstOrFail();
        if ($locked->status !== KnowledgeStatus::Submitted) {
            throw $this->invalid('status', 'not_waiting');
        }
        if ($item->author_user_id !== null && (int) $item->author_user_id === (int) $reviewer->getKey()) {
            throw $this->invalid('status', 'own_knowledge');
        }

        return [$item, $locked];
    }

    private function invalid(string $field, string $key): ValidationException
    {
        return ValidationException::withMessages([$field => __("knowledge_sharing::messages.errors.{$key}")]);
    }
}
