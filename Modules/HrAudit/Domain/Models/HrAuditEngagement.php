<?php

declare(strict_types=1);

namespace Modules\HrAudit\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;

/**
 * One audit of one institution (ADR 0070): planned, then fieldwork, then
 * reported to the institution, then closed. A cancelled audit keeps its row.
 */
class HrAuditEngagement extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'hr_audit_engagements';

    protected $fillable = [
        'number', 'plan_id', 'organization_id', 'type', 'title', 'areas', 'period_from', 'period_to', 'planned_start', 'planned_end',
        'status', 'special_reason', 'notice_reference', 'notified_on', 'started_at', 'started_by', 'reported_at', 'reported_by',
        'response_due_on', 'summary', 'closed_at', 'closed_by', 'closure_note', 'cancelled_at', 'cancelled_by', 'cancel_reason',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'areas' => 'array',
            'period_from' => 'date:Y-m-d',
            'period_to' => 'date:Y-m-d',
            'planned_start' => 'date:Y-m-d',
            'planned_end' => 'date:Y-m-d',
            'notified_on' => 'date:Y-m-d',
            'response_due_on' => 'date:Y-m-d',
            'started_at' => 'datetime',
            'reported_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function isPlanned(): bool
    {
        return $this->status === HrAuditStatus::ENGAGEMENT_PLANNED;
    }

    public function inFieldwork(): bool
    {
        return $this->status === HrAuditStatus::ENGAGEMENT_FIELDWORK;
    }

    public function isReported(): bool
    {
        return $this->status === HrAuditStatus::ENGAGEMENT_REPORTED;
    }

    /** Fieldwork or reported: the audit is being worked on. */
    public function isRunning(): bool
    {
        return $this->inFieldwork() || $this->isReported();
    }

    /** @return array<int, string> the areas in the module's own order */
    public function areaList(): array
    {
        return array_values(array_intersect(HrAuditStatus::AREAS, (array) ($this->areas ?? [])));
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(HrAuditPlan::class, 'plan_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(HrAuditEngagementMember::class, 'engagement_id');
    }

    public function checks(): HasMany
    {
        return $this->hasMany(HrAuditEngagementCheck::class, 'engagement_id');
    }

    public function samples(): HasMany
    {
        return $this->hasMany(HrAuditSample::class, 'engagement_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(HrAuditFinding::class, 'engagement_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
