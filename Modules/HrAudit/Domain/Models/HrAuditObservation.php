<?php

declare(strict_types=1);

namespace Modules\HrAudit\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;

/**
 * Something an automatic check noticed in the records (ADR 0070). It is not a
 * finding: an auditor reads it and either turns it into one inside an audit
 * or dismisses it with a reason. When the records no longer show it, the
 * check marks it resolved by itself.
 */
class HrAuditObservation extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'hr_audit_observations';

    protected $fillable = [
        'rule_code', 'area', 'severity', 'organization_id', 'employee_id', 'subject_key', 'detail', 'status',
        'first_seen_at', 'last_seen_at', 'seen_run', 'resolved_at', 'decided_by', 'decided_at', 'dismiss_reason', 'finding_id',
    ];

    protected function casts(): array
    {
        return [
            'detail' => 'array',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === HrAuditStatus::OBSERVATION_OPEN;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(HrAuditFinding::class, 'finding_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
