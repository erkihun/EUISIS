<?php

declare(strict_types=1);

namespace App\Support\Rbac;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The one list of default permissions (docs/rbac-architecture.md).
 *
 * Entries live in database/seeders/data/permissions.php (which pulls in the
 * daily-activity, performance and transport files). Every seeder, the role
 * matrix, the discovery test and the migration read them from here, so a
 * permission name exists in exactly one place.
 *
 * A permission says WHAT a user may do. WHERE (organization scope), WHOSE
 * (ownership) and FOR WHOM (team coverage) are enforced by policies,
 * OrganizationScopeService and the module services, never by the name.
 */
final class PermissionCatalog
{
    public const GUARD = 'web';

    /** Module group (the `permissions.group` column) → UI category. */
    public const CATEGORIES = [
        'Dashboard & Reports' => ['dashboard', 'functional-reporting', 'situation_room', 'intelligence', 'support', 'core'],
        'Organization & Structure' => [
            'organizations', 'organization-types', 'organization-units', 'organization-unit-types', 'organization-unit-requests', 'work-weeks',
            'organization-edges', 'hierarchy-versions', 'relationships', 'institution-offices', 'structural-offices',
            'organizational-change-requests', 'positions', 'position-requests', 'position-establishments',
            'grade-levels', 'occupations', 'isic-activities', 'code-rules',
        ],
        'Employee Management' => ['employees', 'transfers', 'vacancy-announcements', 'vacancy-applications', 'reporting-lines'],
        'Grievance Management' => [
            'grievances', 'grievance_committees', 'grievance_committee_members', 'grievance_routes', 'grievance_sla',
            'grievance_decisions', 'grievance_hearings', 'grievance_correspondence', 'grievance_reports', 'grievance_settings',
        ],
        // Regulation 201/2018 discipline: a separate domain from grievances and public complaints.
        'Employee Discipline' => ['discipline'],
        // A separate domain from grievances (docs/court-cases.md).
        'Court Cases' => ['court_cases'],
        // Legal mandate → functions → services → … → job descriptions (docs/organization-design-workforce-planning-plan.md).
        'Organization Design & Workforce Planning' => ['institution-mandates', 'organization-functions', 'service-catalog', 'classifications', 'processes', 'professions', 'competency-catalog', 'organization-design', 'responsibility-types', 'workforce-planning', 'methodologies', 'position-profiles', 'job-descriptions', 'organization-design-reports', 'data-mapping', 'legal-sources', 'legacy-baselines', 'design-imports', 'design-suggestions'],
        'ID & Verification' => ['id-cards', 'id_card_templates', 'nfc_credentials', 'nfc_terminals', 'nfc_logs'],
        'Daily Activity' => ['daily_activities', 'daily_activity_settings', 'work_standards'],
        'Field Work Management' => ['field_work'],
        // The quarterly service-delivery report and its support (docs/service-monitoring.md).
        'Service Delivery Monitoring' => ['service_monitoring'],
        // Official correspondence: registry, templates, numbering (ADR 0037, docs/letters.md).
        'Letters & Correspondence' => ['letters'],
        // Narrative reports institutions owe on a schedule, their review and compliance (Modules/Reporting/README.md).
        'Institutional Reporting' => ['reporting'],
        // Employee leave: requests, balances and the legal figures (ADR 0039).
        'Employee Leave' => ['leave'],
        'Work Experience' => ['work_experience'],
        // Knowledge employees and institutions share, approved by the central institution (ADR 0068).
        'Knowledge Sharing' => ['knowledge_sharing'],
        // Personnel files and the central archive (ADR 0059).
        'Personnel Files' => ['personnel_files'],
        // Human resource audit: the audit unit's work and the institutions' answers (ADR 0070).
        'Human Resource Audit' => ['hr_audit'],
        // Attendance: devices, check-ins, corrections and the settings per institution (ADR 0062).
        'Attendance' => ['attendance'],
        // Face verification: consent, enrolment, the check log and the city-wide settings (ADR 0063).
        'Face Verification' => ['face_verification'],
        // Salary scales, pay lines, allowances and the monthly estimate (ADR 0054).
        'Pay & Benefits' => ['pay'],
        // Training: needs rounds, the yearly plan, sessions and the figures (ADR 0069).
        'Training' => ['training'],
        'Performance Management' => [
            'performance_cycles', 'strategic_goals', 'performance_plans', 'kpis', 'performance_agreements', 'performance_reviews',
            'performance_calibration', 'performance_appeals', 'performance_reports', 'performance_settings', 'institution_performance',
            'assessment_forms', 'assessment_oversight', 'assessment_exclusions', 'assessment_submissions', 'assessment_reports',
            'assessments', 'assessment_assignments', 'assessment_results',
        ],
        'Service Management' => [
            'service-types', 'entitlements', 'entitlement-rules', 'service-transactions', 'service_feedback', 'public-holidays', 'reception',
            'cafeteria-providers', 'cafeteria-settings', 'cafeteria-transactions', 'cafeteria-reports', 'cafeteria-ledger', 'cafeteria-exclusions',
            'cafeteria-networks', 'cafeteria-access', 'cafeteria-assignments', 'cafeteria-policies', 'cafeteria-settlements',
            'transport-providers', 'transport-routes', 'transport-vehicles', 'transport-drivers', 'transport-passes',
            'transport-transactions', 'transport-scan', 'transport-reports', 'transport-settings',
            'transport-contracts', 'transport-schedules', 'transport-trips', 'transport-eligibility', 'transport-devices',
            'transport-manifests', 'transport-exceptions', 'transport-invoices', 'transport-settlements',
        ],
        'Providers & External Applications' => ['service-providers', 'cafeteria-provider-users', 'cafeteria-portal', 'api_management', 'integrations'],
        'Security & Access Control' => ['users', 'user-organization-scopes', 'roles', 'permissions'],
        'Public Site' => [
            'public_site', 'public_home', 'public_announcements', 'public_services', 'public_support', 'public_navigation',
            'public_footer', 'public_branding', 'public_seo', 'public_site_settings',
        ],
        // Chat, channels and official announcements (docs/communication-module.md).
        'Communication & Collaboration' => ['communication', 'communication_groups', 'communication_channels', 'communication_announcements', 'communication_moderation'],
        'System Settings' => ['system-settings', 'backups'],
        'Audit & Monitoring' => ['audit', 'audit-logs', 'recycle-bin'],
    ];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $entries = null;

    /** @return array<string, array<string, mixed>> name => entry */
    public static function all(): array
    {
        if (self::$entries === null) {
            $entries = [];
            foreach (require database_path('seeders/data/permissions.php') as $entry) {
                if (isset($entries[$entry['name']])) {
                    throw new InvalidArgumentException("Duplicate permission in catalog: {$entry['name']}");
                }
                $entries[$entry['name']] = $entry;
            }
            self::$entries = $entries;
        }

        return self::$entries;
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::all());
    }

    public static function has(string $name): bool
    {
        return isset(self::all()[$name]);
    }

    /**
     * Names under the given module prefixes (e.g. 'transport-routes', 'public_').
     * A prefix ending in "." or "_" matches as written; otherwise it matches the module before the dot.
     *
     * @return list<string>
     */
    public static function matching(string ...$prefixes): array
    {
        return array_values(array_filter(self::names(), static function (string $name) use ($prefixes): bool {
            foreach ($prefixes as $prefix) {
                $needle = str_ends_with($prefix, '.') || str_ends_with($prefix, '_') ? $prefix : $prefix.'.';
                if (str_starts_with($name, $needle)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * The categories keyed by slug, for the permissions and role screens.
     *
     * @return array<string, array{name: string, groups: list<string>}>
     */
    public static function modules(): array
    {
        $modules = [];
        foreach (self::CATEGORIES as $name => $groups) {
            $modules[Str::slug($name)] = ['name' => $name, 'groups' => $groups];
        }

        return $modules;
    }

    public static function category(string $group): string
    {
        foreach (self::CATEGORIES as $category => $groups) {
            if (in_array($group, $groups, true)) {
                return $category;
            }
        }

        return 'Other';
    }

    /**
     * Structural problems (empty list = valid): unique dot-notation names,
     * a group that belongs to a category, bilingual labels and descriptions.
     * Defaults to the catalog file; tests pass their own entries.
     *
     * @param  list<array<string, mixed>>|null  $entries
     * @return list<string>
     */
    public static function problems(?array $entries = null): array
    {
        $entries ??= array_values(self::all());
        $problems = [];
        foreach (array_count_values(array_column($entries, 'name')) as $name => $count) {
            if ($count > 1) {
                $problems[] = "{$name}: duplicate name";
            }
        }
        foreach ($entries as $entry) {
            $name = (string) ($entry['name'] ?? '');
            if (! preg_match('/^[a-z][a-z0-9_-]*(\.[a-zA-Z0-9_-]+)+$/', $name)) {
                $problems[] = "{$name}: not dot notation";
            }
            foreach (['group', 'label_en', 'label_am', 'description_en', 'description_am'] as $key) {
                if (trim((string) ($entry[$key] ?? '')) === '') {
                    $problems[] = "{$name}: missing {$key}";
                }
            }
            if (isset($entry['group']) && self::category($entry['group']) === 'Other') {
                $problems[] = "{$name}: group '{$entry['group']}' has no category";
            }
            if (str_starts_with((string) ($entry['description_en'] ?? ''), 'Allows performing the ')) {
                $problems[] = "{$name}: placeholder description";
            }
        }

        return $problems;
    }

    /** For tests that change the data file. */
    public static function flush(): void
    {
        self::$entries = null;
    }
}
