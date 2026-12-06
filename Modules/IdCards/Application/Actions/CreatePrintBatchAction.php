<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Actions;

use App\Actions\Audit\WriteAuditLogAction;
use App\Actions\CodeRules\GenerateCodeAction;
use App\Enums\AuditEventType;
use App\Enums\CodeRuleEntityType;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\IdCards\Contracts\Data\CardRequestStatus;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\CardPrintBatch;
use Modules\IdCards\Domain\Models\CardPrintBatchItem;
use Modules\IdCards\Domain\Models\CardRequest;
use Modules\IdCards\Domain\Models\IdCard;

readonly class CreatePrintBatchAction
{
    /** Card statuses a batch may print or reprint. */
    public const PRINTABLE = [CardStatus::PendingPrint, CardStatus::Printed, CardStatus::Issued, CardStatus::Active];

    /** The most cards one batch holds; a card printer's hopper is far smaller. */
    public const MAX_CARDS = 500;

    public function __construct(private WriteAuditLogAction $writeAuditLogAction) {}

    /**
     * @param  Collection<int, IdCard>|array<string>  $cardIds  IDs of printable cards
     */
    public function execute(array|Collection|CardRequest $cardIds, User $actor): CardPrintBatch|IdCard
    {
        if ($cardIds instanceof CardRequest) {
            if ($cardIds->status !== CardRequestStatus::Approved) {
                throw new DomainException('Card request must be approved before printing.');
            }

            return IdCard::query()
                ->where('card_request_id', $cardIds->id)
                ->where('status', CardStatus::PendingPrint)
                ->latest('created_at')
                ->firstOrFail();
        }

        $cardIds = collect($cardIds)->values()->all();

        if (empty($cardIds)) {
            throw new DomainException('At least one card must be selected for a print batch.');
        }
        if (count($cardIds) > self::MAX_CARDS) {
            throw new DomainException(__('id-cards.print_batch_too_large', ['max' => self::MAX_CARDS]));
        }

        $cards = IdCard::query()
            ->with('employee.currentAssignment')
            ->whereIn('id', $cardIds)
            ->get();

        if ($cards->count() !== count($cardIds)) {
            throw new DomainException('One or more selected cards were not found.');
        }

        // A batch prints first issues and reprints alike, so it takes every
        // card the single-card print flow takes (IdCardPrintSnapshotService::
        // assertPrintable). Building a batch is not printing it: the print or
        // reprint permission is checked per card when the batch is prepared.
        $notPrintable = $cards->filter(fn (IdCard $c): bool => $c->is_current === false
            || ! in_array($c->status, self::PRINTABLE, true));
        if ($notPrintable->isNotEmpty()) {
            throw new DomainException(__('id-cards.print_batch_not_printable', ['cards' => $notPrintable->pluck('card_number')->implode(', ')]));
        }

        // One card, one open batch: two batches printing the same card would
        // produce two plastics and a confused audit trail.
        $alreadyQueued = CardPrintBatchItem::query()
            ->whereIn('id_card_id', $cards->pluck('id'))
            ->where('status', 'pending')
            ->whereHas('batch', fn ($batch) => $batch->whereIn('status', ['draft', 'printing']))
            ->with('card:id,card_number')
            ->get();
        if ($alreadyQueued->isNotEmpty()) {
            throw new DomainException(__('id-cards.print_batch_already_queued', ['cards' => $alreadyQueued->pluck('card.card_number')->implode(', ')]));
        }

        return DB::transaction(function () use ($cards, $actor): CardPrintBatch {
            $batchNumber = app(GenerateCodeAction::class)->execute(CodeRuleEntityType::CardPrintBatch, [], null, null, 'batch_number');

            $batch = CardPrintBatch::query()->create([
                'batch_number' => $batchNumber,
                'status' => 'draft',
                'created_by' => $actor->getKey(),
                'total_cards' => $cards->count(),
                'printed_count' => 0,
                'spoiled_count' => 0,
            ]);

            foreach ($cards as $card) {
                $batch->items()->create([
                    'id_card_id' => $card->id,
                    'card_request_id' => $card->card_request_id,
                    'status' => 'pending',
                    'spoiled' => false,
                ]);
            }

            $this->writeAuditLogAction->execute(
                AuditEventType::PrintBatchCreated,
                $actor,
                $batch,
                null,
                newValues: ['batch_number' => $batchNumber, 'total_cards' => $cards->count()],
            );

            return $batch->load('items.card');
        });
    }
}
