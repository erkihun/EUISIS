<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts\ReadModels;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Support\Database\ReadOnlyModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\IdCards\Contracts\Data\CardRequestStatus;
use Modules\IdCards\Contracts\Data\CardRequestType;

/**
 * A card request, published for other modules' relations, counts and reads.
 * Writes are refused; the ID card module's own models and commands change it.
 */
final class CardRequestRecord extends ReadOnlyModel
{
    use HasUuidPrimaryKey;

    protected $table = 'card_requests';

    protected function casts(): array
    {
        return [
            'status' => CardRequestStatus::class,
            'request_type' => CardRequestType::class,
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** The cards made for this request. */
    public function cards(): HasMany
    {
        return $this->hasMany(IdCardRecord::class, 'card_request_id');
    }

    /** The name stored in polymorphic columns, as for the ID card module's model. */
    public function getMorphClass(): string
    {
        return 'App\Models\CardRequest';
    }
}
