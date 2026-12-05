<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\ReadModels;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Support\Database\ReadOnlyModel;

/**
 * A card verification, published for other modules' relations, counts and reads.
 * Writes are refused; the ID card module's own models and commands change it.
 */
final class CardVerificationRecord extends ReadOnlyModel
{
    use HasUuidPrimaryKey;

    protected $table = 'card_verifications';

    protected function casts(): array
    {
        return [
            'allowed' => 'bool',
            'response_payload' => 'array',
        ];
    }

    /** The name stored in polymorphic columns, as for the ID card module's model. */
    public function getMorphClass(): string
    {
        return 'App\Models\CardVerification';
    }
}
