<?php

declare(strict_types=1);

namespace Modules\HrAudit\Domain\Models;

use App\Models\Concerns\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

/** One standing question of the audit checklist, in one area of human resource work (ADR 0070). */
class HrAuditChecklistItem extends Model
{
    use HasUuidPrimaryKey;

    protected $table = 'hr_audit_checklist_items';

    protected $fillable = ['area', 'code', 'text_en', 'text_am', 'legal_reference', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }
}
