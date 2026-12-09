<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeItem;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeMark;
use Modules\KnowledgeSharing\Domain\Models\KnowledgeReport;

/** What a reader does with published knowledge: say it helped, or report that something is wrong with it. */
class KnowledgeReaders
{
    public function __construct(
        private readonly KnowledgeNotifier $notifier,
        private readonly WriteAuditLogAction $audit,
    ) {}

    public function hasMarked(User $user, KnowledgeItem $item): bool
    {
        return KnowledgeMark::query()->where('item_id', $item->id)->where('user_id', $user->getKey())->exists();
    }

    public function hasOpenReport(User $user, KnowledgeItem $item): bool
    {
        return KnowledgeReport::query()->where('item_id', $item->id)->where('reporter_user_id', $user->getKey())->where('status', KnowledgeReport::OPEN)->exists();
    }

    /** Count one reading. The caller decides when a reading is new (once per sign-in, never the author's own). */
    public function countView(KnowledgeItem $item): void
    {
        KnowledgeItem::query()->whereKey($item->getKey())->toBase()->increment('view_count');
    }

    /** Put the mark on, or take it off. Returns whether it is on now. */
    public function toggleHelpful(User $user, KnowledgeItem $item): bool
    {
        return DB::transaction(function () use ($user, $item): bool {
            $locked = KnowledgeItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->isVisible()) {
                throw $this->invalid('helpful', 'not_published');
            }
            if ((int) $locked->author_user_id === (int) $user->getKey()) {
                throw $this->invalid('helpful', 'own_knowledge_mark');
            }
            $mark = KnowledgeMark::query()->where('item_id', $locked->id)->where('user_id', $user->getKey())->first();
            if ($mark !== null) {
                $mark->delete();
            } else {
                KnowledgeMark::query()->create(['item_id' => $locked->id, 'user_id' => $user->getKey()]);
            }
            KnowledgeItem::query()->whereKey($locked->id)->toBase()->update(['helpful_count' => KnowledgeMark::query()->where('item_id', $locked->id)->count()]);

            return $mark === null;
        });
    }

    public function report(User $user, KnowledgeItem $item, string $reason): KnowledgeReport
    {
        $report = DB::transaction(function () use ($user, $item, $reason): KnowledgeReport {
            $locked = KnowledgeItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->isVisible()) {
                throw $this->invalid('reason', 'not_published');
            }
            if ($this->hasOpenReport($user, $locked)) {
                throw $this->invalid('reason', 'already_reported');
            }
            $report = KnowledgeReport::query()->create([
                'item_id' => $locked->id, 'reporter_user_id' => $user->getKey(), 'reason' => trim($reason), 'status' => KnowledgeReport::OPEN,
            ]);
            $this->audit->execute(AuditEventType::KnowledgeReported, $user, $locked, $locked->organization_id, null,
                ['reference_number' => $locked->reference_number, 'title' => $locked->title], trim($reason));

            return $report;
        });

        $this->notifier->toManagers($item);

        return $report;
    }

    private function invalid(string $field, string $key): ValidationException
    {
        return ValidationException::withMessages([$field => __("knowledge_sharing::messages.errors.{$key}")]);
    }
}
