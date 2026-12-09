<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Rules;

use Modules\HrAudit\Domain\Models\HrAuditSetting;

/**
 * One automatic check of the human resource audit (ADR 0070). A check only
 * reads the records and says what it noticed; an auditor decides what it means.
 */
interface AuditRule
{
    /** The stable code of the check ("placement.no_position"); also its translation key. */
    public function code(): string;

    /** The area of human resource work it belongs to (HrAuditStatus::AREAS). */
    public function area(): string;

    /** How grave a hit usually is (HrAuditStatus::SEVERITIES). */
    public function severity(): string;

    /** False when what the check reads is switched off in this installation. */
    public function available(): bool;

    /**
     * Everything the check notices today, one row at a time.
     *
     * @return iterable<int, Detection>
     */
    public function detect(HrAuditSetting $settings, string $today): iterable;
}
