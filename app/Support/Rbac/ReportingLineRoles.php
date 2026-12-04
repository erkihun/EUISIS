<?php

declare(strict_types=1);

namespace App\Support\Rbac;

use Modules\DailyWork\Contracts\Data\DailyActivityRoles;
use Modules\FieldWork\Contracts\Data\FieldWorkRoles;
use Modules\Leave\Contracts\Data\LeaveRoles;
use Modules\Performance\Contracts\Data\PerformanceRoles;

/**
 * Reporting-line permission sets (ADR 0025). The Supervisor role is created
 * by the role seeder (never by a migration) and assigned to nobody.
 *
 * Owner's rule (2026-12-04): the employee placed on a position marked as the
 * head of its work unit is the immediate supervisor of everyone on the unit's
 * other positions, everywhere in the system. Holding that position therefore
 * gives UNIT_HEAD_PERMISSIONS by itself (UnitHeadSeats), with no role to hand
 * out. Every one of these permissions is bound to the people the reporting
 * line places under the holder, never to an organization.
 */
final class ReportingLineRoles
{
    public const SUPERVISOR_ROLE = 'Supervisor';

    /**
     * What sitting on a unit-head position gives: see the team, decide its
     * leave and field work, review its daily work, manage its performance
     * agreements, check-ins and reviews.
     *
     * @var list<string>
     */
    public const UNIT_HEAD_PERMISSIONS = [
        'reporting-lines.view_team',
        'reporting-lines.delegate',
        ...LeaveRoles::SUPERVISOR_PERMISSIONS,
        ...FieldWorkRoles::SUPERVISOR_PERMISSIONS,
        ...DailyActivityRoles::REVIEWER_PERMISSIONS,
        'employee_performance_agreements.manage',
        'employee_performance_agreements.approve',
        'performance_checkins.manage',
        'performance_reviews.manage',
        ...PerformanceRoles::ASSESSMENT_EVALUATOR_PERMISSIONS,
    ];

    /** @var list<string> */
    public const SUPERVISOR_PERMISSIONS = [
        'reporting-lines.view_team',
        'reporting-lines.delegate',
    ];

    /** @var list<string> */
    public const HR_PERMISSIONS = [
        'reporting-lines.view_any',
    ];

    /** @var list<string> */
    public const ORGANIZATIONAL_ADMIN_PERMISSIONS = [
        'reporting-lines.view_any',
        'reporting-lines.manage',
    ];
}
