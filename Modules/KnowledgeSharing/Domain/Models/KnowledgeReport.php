<?php

declare(strict_types=1);

namespace Modules\KnowledgeSharing\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A reader's report that a published item is wrong, out of date or should not be there. */
class KnowledgeReport extends Model
{
    use HasUuidPrimaryKey;

    public const OPEN = 'open';

    public const RESOLVED = 'resolved';

    public const KEPT = 'kept';

    public const REMOVED = 'removed';

    protected $table = 'shared_knowledge_reports';

    protected $fillable = ['item_id', 'reporter_user_id', 'reason', 'status', 'resolution', 'resolution_note', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(KnowledgeItem::class, 'item_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }
}
