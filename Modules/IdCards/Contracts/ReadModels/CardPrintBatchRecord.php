<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\ReadModels;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Support\Database\ReadOnlyModel;

/**
 * A card print batch, published for other modules' relations, counts and reads.
 * Writes are refused; the ID card module's own models and commands change it.
 */
final class CardPrintBatchRecord extends ReadOnlyModel
{
    use HasUuidPrimaryKey;

    protected $table = 'card_print_batches';

    protected function casts(): array
    {
        return [
            'printed_at' => 'datetime',
            'total_cards' => 'integer',
            'printed_count' => 'integer',
            'spoiled_count' => 'integer',
        ];
    }

    /** The name stored in polymorphic columns, as for the ID card module's model. */
    public function getMorphClass(): string
    {
        return 'App\Models\CardPrintBatch';
    }
}
