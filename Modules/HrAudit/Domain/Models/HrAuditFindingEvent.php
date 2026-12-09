<?php

declare(strict_types=1);

namespace Modules\HrAudit\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in the life of a finding, written once and never changed (ADR 0070). */
class HrAuditFindingEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'hr_audit_finding_events';

    protected $fillable = ['finding_id', 'event', 'from_status', 'to_status', 'note', 'side', 'actor_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(HrAuditFinding::class, 'finding_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
