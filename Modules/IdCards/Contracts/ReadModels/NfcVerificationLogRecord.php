<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\ReadModels;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Support\Database\ReadOnlyModel;

/**
 * An NFC verification log entry, published for other modules' relations, counts and reads.
 * Writes are refused; the ID card module's own models and commands change it.
 */
final class NfcVerificationLogRecord extends ReadOnlyModel
{
    use HasUuidPrimaryKey;

    protected $table = 'nfc_verification_logs';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /** The name stored in polymorphic columns, as for the ID card module's model. */
    public function getMorphClass(): string
    {
        return 'App\Models\NfcVerificationLog';
    }
}
