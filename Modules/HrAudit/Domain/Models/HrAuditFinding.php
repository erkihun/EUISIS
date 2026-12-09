<?php

declare(strict_types=1);

namespace Modules\HrAudit\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;

/**
 * One audit finding (ADR 0070): what was found, the rule it breaks, the
 * recommendation, the institution's answer, the correction and its
 * confirmation. A draft belongs to the auditors alone.
 */
class HrAuditFinding extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'hr_audit_findings';

    protected $fillable = [
        'number', 'engagement_id', 'organization_id', 'area', 'severity', 'title', 'condition', 'criteria', 'cause', 'effect',
        'recommendation', 'employee_id', 'employee_number', 'employee_name', 'check_id', 'source_code', 'repeat_of_id', 'status',
        'issued_at', 'response_due_on', 'response_decision', 'response_text', 'action_plan', 'action_owner', 'action_due_on',
        'responded_by', 'responded_at', 'review_note', 'implementation_note', 'implemented_by', 'implemented_at', 'closed_by',
        'closed_at', 'closure_note', 'escalated_at', 'last_reminded_at', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'response_due_on' => 'date:Y-m-d',
            'action_due_on' => 'date:Y-m-d',
            'responded_at' => 'datetime',
            'implemented_at' => 'datetime',
            'closed_at' => 'datetime',
            'escalated_at' => 'datetime',
            'last_reminded_at' => 'datetime',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === HrAuditStatus::FINDING_DRAFT;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, HrAuditStatus::FINDING_OPEN, true);
    }

    /**
     * The date the next step was due and has passed: the answer of an issued
     * finding, or the correction of one in action. Null when nothing is late.
     */
    public function overdueSince(string $today): ?string
    {
        $due = match ($this->status) {
            HrAuditStatus::FINDING_ISSUED => $this->response_due_on?->toDateString(),
            HrAuditStatus::FINDING_ACTION => $this->action_due_on?->toDateString(),
            default => null,
        };

        return $due !== null && $due < $today ? $due : null;
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(HrAuditEngagement::class, 'engagement_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(HrAuditEngagementCheck::class, 'check_id');
    }

    public function repeatOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'repeat_of_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(HrAuditFindingEvent::class, 'finding_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(HrAuditAttachment::class, 'finding_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
