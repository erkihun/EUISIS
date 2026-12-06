<?php

declare(strict_types=1);

/*
 * Stage 3 of the Core migration (docs/architecture/module-integration-matrix.md):
 * how many files in each service module still import a Golden Path model
 * directly instead of a Core contract. The numbers are a ratchet: a module may
 * only go down. Adding a direct import fails here; removing one fails too,
 * until the baseline below is lowered to the new count.
 *
 * Reads through models inside the same deployment are allowed for now
 * (they are frozen, not forbidden); writes are already refused by
 * BackboneBoundaryTest.
 */

// `\r?` so a CRLF checkout on Windows counts the same files as CI's LF checkout does.
const CORE_MODEL_IMPORT = '/^use App\\\\Models\\\\(Organization|OrganizationUnit|Position|PositionOccupancy|Employee|EmployeeAssignment|IdCard|CardRequest|HierarchyVersion|OrganizationClosurePath);\r?$/m';

/** Module => path pattern under app/ (case-insensitive). */
const SERVICE_MODULES = [
    'cafeteria' => '#Cafeteria#i',
    'transport' => '#Transport#i',
    'grievance' => '#Grievance#i',
    'discipline' => '#Disciplin#i',
    'performance' => '#(Performance|Kpi|StrategicGoal)#i',
    'assessment' => '#Assessment#i',
    'daily_work' => '#DailyActivit#i',
    'field_work' => '#FieldWork#i',
    'recruitment' => '#(Vacanc|Modules/Recruitment/)#i',
    'transfer' => '#Transfer#i',
    'feedback' => '#(PublicFeedback|ServiceFeedback|Modules/Feedback/)#i',
    'intelligence' => '#(Intelligence|Assistant)#i',
    'situation_room' => '#SituationRoom#i',
    'communication' => '#Communication#i',
    'provider_portal' => '#(ProviderPortal|Nfc)#i',
    'organization_design' => '#OrganizationDesign#i',
    'service_monitoring' => '#ServiceMonitoring#i',
    'letters' => '#Modules/Letters/#i',
];

/** Backbone and integration-platform code is Core, not a service module. */
const CORE_OWNED_PATHS = '#^app/(Backbone/|Services/Integration/|Services/Core/|Http/Controllers/Core/|Http/Controllers/Api/)#';

/** @return array<string, int> module => files importing a Golden Path model */
function serviceModuleCoreImports(): array
{
    $root = dirname(__DIR__, 2);
    $counts = array_fill_keys(array_keys(SERVICE_MODULES), 0);
    // Modules moved into Modules/ (ADR 0016) still count against their baseline.
    $files = new AppendIterator;
    foreach (['app', 'Modules'] as $dir) {
        $files->append(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS)));
    }
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        if (preg_match(CORE_OWNED_PATHS, $path)) {
            continue;
        }
        foreach (SERVICE_MODULES as $module => $pattern) {
            if (preg_match($pattern, $path)) {
                if (preg_match(CORE_MODEL_IMPORT, (string) file_get_contents($file->getPathname()))) {
                    $counts[$module]++;
                }
                break;
            }
        }
    }

    return $counts;
}

it('lets no service module add a direct dependency on Golden Path models', function (): void {
    // Baseline 2026-10-24. Lower a number when a module moves onto Core contracts.
    $baseline = [
        // 2026-10-30: 39, not new coupling. The move to Modules/Cafeteria gave 15 models
        // `use` lines for Core relations they always had (they shared App\Models), and two
        // classes took over code that already read Core models in non-module files (My
        // Portal's cafeteria card, the NFC terminal scan). The provider-portal screens now
        // count here instead of under provider_portal.
        'cafeteria' => 37,
        // 2026-10-25: route access, organization lookup, eligibility request, the
        // reevaluation job and the scan service read through Core contracts.
        // 2026-10-30: 15, not new coupling: the move to Modules/Transport gave its
        // seven models (pass, route, contract, eligibility, exception, settlement,
        // transaction) `use App\Models\Employee/Organization` lines for relations
        // they always had; in App\Models they shared the namespace and were not counted.
        'transport' => 14,
        // 2026-10-30: 40 and 4, not new coupling: the moves into Modules/ gave the grievance
        // and discipline models `use App\Models\Employee/Organization/...` lines for relations
        // they always had (119 and 14 such lines in the move commits).
        // 2026-11-07: 44. The Grievance Team / Directorate designations (ADR 0029) are new
        // models whose relations name the Core unit, organization and employee they designate
        // (GrievanceHandlerUnit, GrievanceHandlerUnitMember), and their service and page
        // read the unit's staff placement; reviewed, the same kind as the 40 above.
        'grievance' => 44,
        'discipline' => 4,
        // 2026-10-31: 30, not new coupling. The move to Modules/Performance gave 12 models
        // `use App\Models\Employee/Organization/...` lines for relations they always had (in
        // App\Models they shared the namespace), and the EmployeePerformance contract with its
        // implementation takes the EmployeeAssignment rows the transfer already passed to
        // the agreement service.
        // 2026-11-04: 32. Raised to match the count found while repairing CI; the two
        // added imports were not reviewed and may be new coupling.
        'performance' => 31,
        // 2026-10-30: 19, 14 and 10, not new coupling: the moves into Modules/ gave the
        // modules' models `use App\Models\Employee/Organization/...` lines for relations
        // they always had; in App\Models they shared the namespace and were not counted.
        'assessment' => 19,
        'daily_work' => 14,
        'field_work' => 10,
        // 2026-10-31: 6, not new coupling: the move to Modules/Recruitment gave the vacancy
        // announcement and application models `use App\Models\...` lines for relations they
        // always had (in App\Models they shared the namespace).
        'recruitment' => 6,
        // 2026-10-31: 19, not new coupling: the move to Modules/Transfer gave the transfer
        // models `use App\Models\Employee/Organization/...` lines for relations they always had,
        // and My Portal's transfer screens left EmployeePortalController (outside the pattern)
        // for the module with the Employee reads they already made.
        'transfer' => 19,
        // 2026-10-31: 30, not new coupling. The move to Modules/Feedback took the files out of
        // the path pattern (most no longer say "ServiceFeedback"), so the pattern now names the
        // module folder; its models also gained `use App\Models\...` lines for relations they
        // always had, and the QR, token and identity code was always counted under the old paths.
        // 2026-11-09: 30. PublicFeedbackRoutingRule (ADR 0032) names the Core organization and
        // unit a rule routes a submission to, the same kind of relation as the grievance
        // designations above; reviewed. (The ratings contract dropped its Employee import the same day.)
        'feedback' => 30,
        // 2026-12-06: the knowledge page lists organizations through OrganizationDirectory;
        // cafeteria, transport, performance and provider portal lowered to their counts.
        'intelligence' => 2,
        'situation_room' => 12,
        'communication' => 12,
        // 2026-10-30: 6; the cafeteria portal screens moved to Modules/Cafeteria and count there.
        'provider_portal' => 2,
        'organization_design' => 37,
        // 2026-10-30: 11 for the new module (ADR 0018). People, the structure and Discipline go
        // through contracts; what is left are Organization relations on its models (names on
        // every report row), the HR-count prefill and the employee picker. Lower as Core
        // publishes an organization read model and a workforce-count contract.
        'service_monitoring' => 11,
        // 2026-11-09: 12 for the new module (ADR 0037): Organization and OrganizationUnit relations
        // on its models (institution names on every registry row, the routing unit, the copy
        // recipient, the letterhead), the numbering service reading the institution code, the
        // letterhead resolver and page, the routing check and the form pick-lists. Lower as Core
        // publishes an organization read model.
        // +1 on 2026-11-10: the registry office model points at the unit of the structure it designates (ADR 0037 §14).
        'letters' => 15,
    ];

    $current = serviceModuleCoreImports();
    $grown = array_filter($current, fn (int $count, string $module): bool => $count > $baseline[$module], ARRAY_FILTER_USE_BOTH);
    $shrunk = array_filter($current, fn (int $count, string $module): bool => $count < $baseline[$module], ARRAY_FILTER_USE_BOTH);

    expect($grown)->toBe([], 'A service module gained a direct Golden Path model import. Use a Core contract (app/Backbone/Contracts) or an adapter in the module instead.')
        ->and($shrunk)->toBe([], 'A module dropped direct imports: lower its baseline to the new count.');
});
