<?php

declare(strict_types=1);

namespace Modules\PersonnelFiles\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileStatus;

/**
 * The paper of a file going from one institution to another (ADR 0059):
 * in transit until the receiver records it, or the sender cancels.
 */
class PersonnelFileMovement extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'personnel_file_movements';

    protected $fillable = [
        'personnel_file_id', 'kind', 'from_organization_id', 'to_organization_id', 'status', 'dispatch_reference',
        'note', 'sent_at', 'sent_by', 'received_at', 'received_by', 'receive_note', 'cancelled_at', 'cancelled_by',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** Still on its way after the days the settings allow (ADR 0059, transit_overdue_days). */
    public function isOverdue(int $days): bool
    {
        return $this->status === PersonnelFileStatus::IN_TRANSIT && $this->sent_at !== null && $this->sent_at->lt(now()->subDays($days));
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(PersonnelFile::class, 'personnel_file_id');
    }

    public function fromOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'from_organization_id');
    }

    public function toOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'to_organization_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
