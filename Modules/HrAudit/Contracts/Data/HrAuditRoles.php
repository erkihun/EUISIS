<?php

declare(strict_types=1);

namespace Modules\HrAudit\Contracts\Data;

/**
 * Permission sets for the default roles of the human resource audit
 * (ADR 0070). Shared by DefaultRoleMatrix so the two cannot drift apart.
 *
 * A permission is never enough on its own. The auditor's powers belong only
 * to the staff of the bureau's audit work unit (their employee is placed in
 * that unit now); the institution's powers stop at its organization scope.
 */
final class HrAuditRoles
{
    /** An auditor of the bureau's audit work unit. */
    public const AUDITOR_ROLE = 'HR Auditor';

    /** The head of the bureau's audit work unit. */
    public const HEAD_ROLE = 'HR Audit Head';

    /** @var array<int, string> */
    public const AUDITOR_PERMISSIONS = [
        'hr_audit.view',
        'hr_audit.conduct',
    ];

    /** @var array<int, string> */
    public const HEAD_PERMISSIONS = [
        'hr_audit.view',
        'hr_audit.conduct',
        'hr_audit.manage',
        'hr_audit.settings.manage',
    ];

    /** HR officers answer the findings of their institution. */
    public const HR_PERMISSIONS = [
        'hr_audit.findings.view',
        'hr_audit.findings.respond',
    ];

    /** Organizational administrators and heads of institutions read and answer the findings of their institution. */
    public const ORGANIZATIONAL_ADMIN_PERMISSIONS = [
        'hr_audit.findings.view',
        'hr_audit.findings.respond',
    ];
}
