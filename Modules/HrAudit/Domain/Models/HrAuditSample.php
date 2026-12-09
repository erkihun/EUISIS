<?php

declare(strict_types=1);

namespace Modules\HrAudit\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One employee drawn for review in one audit (ADR 0070). The number and name
 * are kept as written when drawn. A working paper: the institution never sees it.
 */
class HrAuditSample extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'hr_audit_samples';

    protected $fillable = [
        'engagement_id', 'employee_id', 'employee_number', 'employee_name', 'outcome', 'note', 'drawn_by', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(HrAuditEngagement::class, 'engagement_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
