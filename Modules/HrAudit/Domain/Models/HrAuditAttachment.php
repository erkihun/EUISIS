<?php

declare(strict_types=1);

namespace Modules\HrAudit\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evidence attached to a finding, by the auditors or by the institution
 * (ADR 0070). Kept on the private disk; never changed or removed.
 */
class HrAuditAttachment extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'hr_audit_attachments';

    protected $fillable = ['finding_id', 'side', 'disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'sha256', 'uploaded_by'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    public function finding(): BelongsTo
    {
        return $this->belongsTo(HrAuditFinding::class, 'finding_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
