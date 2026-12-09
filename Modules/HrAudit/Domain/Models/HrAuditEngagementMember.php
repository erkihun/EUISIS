<?php

declare(strict_types=1);

namespace Modules\HrAudit\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One auditor on the team of one audit; one of them leads (ADR 0070). */
class HrAuditEngagementMember extends Model
{
    protected $table = 'hr_audit_engagement_members';

    protected $fillable = ['engagement_id', 'user_id', 'is_lead', 'added_by'];

    protected function casts(): array
    {
        return ['is_lead' => 'boolean'];
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(HrAuditEngagement::class, 'engagement_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
