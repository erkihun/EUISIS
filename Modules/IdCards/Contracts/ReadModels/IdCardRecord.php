<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\ReadModels;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Support\Database\ReadOnlyModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\IdCards\Contracts\Data\CardStatus;

/**
 * An ID card, published for other modules' relations, counts and reads.
 * Writes are refused; the ID card module's own models and commands change it.
 */
final class IdCardRecord extends ReadOnlyModel
{
    use HasUuidPrimaryKey;

    protected $table = 'id_cards';

    protected $hidden = ['token_hash', 'qr_payload'];

    protected function casts(): array
    {
        return [
            'status' => CardStatus::class,
            'reprint_required' => 'boolean',
            'reprint_reasons' => 'array',
            'reprint_required_at' => 'datetime',
            'printed_at' => 'datetime',
            'issued_at' => 'datetime',
            'activated_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'is_current' => 'bool',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** The name stored in polymorphic columns, as for the ID card module's model. */
    public function getMorphClass(): string
    {
        return 'App\Models\IdCard';
    }
}
