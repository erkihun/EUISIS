<?php

declare(strict_types=1);

namespace Modules\HrAudit\Domain\Models;

use App\Models\Organization;
use App\Models\OrganizationUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The one settings row (ADR 0070): which work unit of the structure is the
 * audit unit, the time limits the follow-up works by and which automatic
 * checks run.
 */
class HrAuditSetting extends Model
{
    public const RESPONSE_DAYS_CEILING = 90;

    public const REMINDER_DAYS_CEILING = 60;

    public const ESCALATION_DAYS_CEILING = 180;

    public const MAX_UPLOAD_MB_CEILING = 25;

    /** @var array<string, mixed> */
    protected $attributes = [
        'response_days' => 15,
        'reminder_days' => 7,
        'escalation_days' => 30,
        'retirement_age' => 60,
        'minimum_age' => 18,
        'max_upload_mb' => 10,
    ];

    protected $table = 'hr_audit_settings';

    protected $fillable = [
        'audit_organization_id', 'audit_unit_id', 'response_days', 'reminder_days', 'escalation_days',
        'retirement_age', 'minimum_age', 'max_upload_mb', 'disabled_rules', 'checks_run_at', 'checks_summary', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'response_days' => 'integer',
            'reminder_days' => 'integer',
            'escalation_days' => 'integer',
            'retirement_age' => 'integer',
            'minimum_age' => 'integer',
            'max_upload_mb' => 'integer',
            'disabled_rules' => 'array',
            'checks_run_at' => 'datetime',
            'checks_summary' => 'array',
        ];
    }

    public static function current(): self
    {
        return self::query()->orderBy('id')->first() ?? self::query()->create([]);
    }

    public function auditOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'audit_organization_id');
    }

    /** The work unit of the structure that is the audit unit. */
    public function auditUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class, 'audit_unit_id');
    }

    /** @return array<int, string> codes of the automatic checks switched off */
    public function disabledRules(): array
    {
        return array_values(array_filter((array) ($this->disabled_rules ?? []), 'is_string'));
    }
}
