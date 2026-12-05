<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\ReadModels;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Support\Database\ReadOnlyModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An NFC credential, published for other modules' relations, counts and reads.
 * Writes are refused; the ID card module's own models and commands change it.
 */
final class NfcCredentialRecord extends ReadOnlyModel
{
    use HasUuidPrimaryKey;
    use SoftDeletes;

    protected $table = 'nfc_credentials';

    protected $hidden = ['chip_uid_hash', 'key_reference'];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'activated_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    /** The name stored in polymorphic columns, as for the ID card module's model. */
    public function getMorphClass(): string
    {
        return 'App\Models\NfcCredential';
    }
}
