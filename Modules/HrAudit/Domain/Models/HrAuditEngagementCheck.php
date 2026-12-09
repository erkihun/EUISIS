<?php

declare(strict_types=1);

namespace Modules\HrAudit\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;

/**
 * One checklist question inside one audit, as it read when fieldwork began,
 * with what the auditor found (ADR 0070). A working paper: the institution
 * never sees it.
 */
class HrAuditEngagementCheck extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'hr_audit_engagement_checks';

    protected $fillable = [
        'engagement_id', 'checklist_item_id', 'area', 'code', 'text_en', 'text_am', 'legal_reference', 'sort_order',
        'result', 'sample_size', 'exceptions_count', 'note', 'checked_by', 'checked_at',
    ];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'sample_size' => 'integer', 'exceptions_count' => 'integer', 'checked_at' => 'datetime'];
    }

    public function isPending(): bool
    {
        return $this->result === HrAuditStatus::CHECK_PENDING;
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(HrAuditEngagement::class, 'engagement_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(HrAuditFinding::class, 'check_id');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
