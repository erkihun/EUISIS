<?php

declare(strict_types=1);

namespace Modules\Pay\Contracts\Data;

/**
 * Permission sets for the default roles that carry pay duties (ADR 0054).
 *
 * Shared by DefaultRoleMatrix and the permission catalog so the two cannot
 * drift apart. A permission alone is never enough: an employee reads their
 * own pay only, and an HR officer works inside their organization scope.
 */
final class PayRoles
{
    /** @var array<int, string> */
    public const EMPLOYEE_PERMISSIONS = [
        'pay.view_own',
    ];

    /** HR officers of an institution: read and record the pay of its employees. */
    public const HR_PERMISSIONS = [
        'pay.view_org',
        'pay.manage',
        'pay.reports.view',
    ];

    /** Organizational administrators and the head of the institution, who signs the payroll. */
    public const ORGANIZATIONAL_ADMIN_PERMISSIONS = [
        'pay.view_org',
        'pay.reports.view',
    ];

    /** The salary scale, the allowance types and the rates: city-wide policy data. */
    public const SETTINGS_PERMISSIONS = [
        'pay.settings.manage',
    ];

    /**
     * Withheld from City Admin: an individual's pay is read and written by
     * their own institution (ADR 0054, decision 8).
     *
     * @var array<int, string>
     */
    public const CITY_ADMIN_WITHHELD = [
        'pay.view_org',
        'pay.manage',
    ];
}
