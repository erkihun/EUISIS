<?php

declare(strict_types=1);

namespace Modules\HrAudit\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;

/** The audit plan of one fiscal year: the audits the unit means to do (ADR 0070). */
class HrAuditPlan extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'hr_audit_plans';

    protected $fillable = ['fiscal_year', 'title', 'note', 'status', 'approved_by', 'approved_at', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['fiscal_year' => 'integer', 'approved_at' => 'datetime'];
    }

    public function isApproved(): bool
    {
        return $this->status === HrAuditStatus::PLAN_APPROVED;
    }

    public function engagements(): HasMany
    {
        return $this->hasMany(HrAuditEngagement::class, 'plan_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
