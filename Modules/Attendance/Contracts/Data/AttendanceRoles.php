<?php

declare(strict_types=1);

namespace Modules\Attendance\Contracts\Data;

/**
 * Permission sets for the default roles that carry attendance duties
 * (ADR 0062). Shared by DefaultRoleMatrix so the two cannot drift apart. A
 * permission is never enough on its own: an employee reads their own days, a
 * supervisor the people they supervise, an officer inside their organization
 * scope.
 */
final class AttendanceRoles
{
    /** @var array<int, string> */
    public const EMPLOYEE_PERMISSIONS = [
        'attendance.view_own',
        'attendance.request_correction',
    ];

    /** Line managers: the Daily Activity Reviewer and EPMS Manager roles. */
    public const SUPERVISOR_PERMISSIONS = [
        'attendance.view_team',
        'attendance.approve_correction',
    ];

    /** HR officers of an institution. */
    public const HR_PERMISSIONS = [
        'attendance.view_org',
        'attendance.manage',
        'attendance.reports.view',
    ];

    /** Organizational administrators: the devices and the settings of their institutions. */
    public const ORGANIZATIONAL_ADMIN_PERMISSIONS = [
        'attendance.view_org',
        'attendance.reports.view',
        'attendance.devices.manage',
    ];
}
