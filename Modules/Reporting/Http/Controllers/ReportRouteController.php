<?php

declare(strict_types=1);

namespace Modules\Reporting\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Reporting\Application\Support\ReportingGuard;
use Modules\Reporting\Application\UseCases\ManageReportRoutes;
use Modules\Reporting\Contracts\Data\ReportingRoles;

/**
 * Report routes, one plain table per kind: between institutions (the
 * reporting lines of the organization structure, shown read only), and
 * between work units inside an institution (set here).
 */
final class ReportRouteController extends ReportingController
{
    public function index(Request $request, ManageReportRoutes $routes): Response
    {
        $actor = $this->actor($request);
        if (! $actor->can(ReportingRoles::MANAGE_SETTINGS)) {
            ReportingGuard::require($actor, ReportingRoles::INSPECT_AUDIT);
        }
        $kind = $request->query('kind') === 'unit' ? 'unit' : 'organization';
        $search = trim((string) $request->query('search', ''));
        $rows = $kind === 'unit'
            ? $routes->unitPage($actor, $search)
            : $routes->institutionPage($actor, $search, max(1, (int) $request->query('page', 1)));

        return Inertia::render('modules/reporting/ReportRoutes', [
            'routes' => $rows->withQueryString(),
            'summary' => $routes->summary($actor),
            'filters' => ['kind' => $kind, 'search' => $search],
            'can' => ['manage' => $actor->can(ReportingRoles::MANAGE_SETTINGS)],
        ]);
    }

    /** Sets the unit the reports of one or many work units pass through; setting another replaces it. */
    public function store(Request $request, ManageReportRoutes $routes): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'uuid'],
            'from_unit_ids' => ['required', 'array', 'min:1', 'max:500'],
            'from_unit_ids.*' => ['uuid'],
            'to_unit_id' => ['required', 'uuid'],
        ]);
        $result = $routes->setUnitRoutes($this->actor($request), $data['organization_id'], array_values($data['from_unit_ids']), $data['to_unit_id']);

        return back()->with('success', $result['skipped'] === 0
            ? __('reporting::messages.flash.routes_saved', ['count' => $result['saved']])
            : __('reporting::messages.flash.routes_saved_skipped', ['count' => $result['saved'], 'skipped' => $result['skipped']]));
    }

    public function destroy(Request $request, string $route, ManageReportRoutes $routes): RedirectResponse
    {
        $routes->remove($this->actor($request), $route);

        return back()->with('success', __('reporting::messages.flash.saved'));
    }
}
