<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Actions\CodeRules\GenerateCodeAction;
use App\Actions\Positions\ApprovePositionEstablishmentAction;
use App\Actions\Positions\ArchivePositionAction;
use App\Actions\Positions\CreatePositionAction;
use App\Actions\Positions\MovePositionAction;
use App\Actions\Positions\RestorePositionAction;
use App\Actions\Positions\UpdatePositionAction;
use App\Enums\AssignmentStatus;
use App\Enums\CodeRuleEntityType;
use App\Enums\EstablishmentStatus;
use App\Enums\OccupancyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\MovePositionRequest;
use App\Http\Requests\StorePositionRequest;
use App\Http\Requests\UpdatePositionRequest;
use App\Http\Resources\PositionResource;
use App\Models\EmployeeFloatingPeriod;
use App\Models\GradeLevel;
use App\Models\Occupation;
use App\Models\Organization;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\PositionEstablishment;
use App\Models\PositionService;
use App\Models\User;
use App\Services\CodeGeneration\PositionCodeContextResolver;
use App\Services\Floating\FloatingPeriods;
use App\Services\Hierarchy\StructureTree;
use App\Services\OrganizationScope\OrganizationScopeService;
use App\Services\Positions\PositionCapacityService;
use App\Services\Positions\PositionLockService;
use App\Support\Database\SqlText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Performance\Contracts\PositionPerformance;

class PositionController extends Controller
{
    /** Repeated old codes listed on the registry; the panel says how many more there are. */
    private const REPEATED_OLD_CODE_LIST_LIMIT = 200;

    /**
     * One row per matching position with its status numbers, as a subquery:
     * total = approved establishment slots (1 when none); filled = active
     * establishment occupancies, else current active assignments capped at
     * total. Same rule the page has always shown, computed by the database.
     *
     * @param  Builder<Position>  $positions  filtered, scoped position query
     * @param  list<string>|null  $allowedOrganizationIds  null when unrestricted
     */
    private function positionStatusRows(Builder $positions, ?array $allowedOrganizationIds): QueryBuilder
    {
        $occupied = DB::table('position_occupancies')
            ->where('status', OccupancyStatus::Active->value)
            ->groupBy('position_establishment_id')
            ->select('position_establishment_id', DB::raw('COUNT(*) AS filled'));

        // Both aggregates are limited to the positions being reported: without
        // it PostgreSQL grouped every current assignment in the city before
        // joining (load test 2026-10-11: ~80 ms per query at 220k employees,
        // run four times per page).
        $positionIds = (clone $positions)->reorder()->select('positions.id')->toBase();

        $establishments = DB::table('position_establishments AS pe')
            ->where('pe.status', EstablishmentStatus::Approved->value)
            ->whereNull('pe.deleted_at')
            ->whereIn('pe.position_id', $positionIds)
            ->when($allowedOrganizationIds !== null, fn ($query) => $query->whereIn('pe.organization_id', $allowedOrganizationIds))
            ->leftJoinSub($occupied, 'occ', 'occ.position_establishment_id', '=', 'pe.id')
            ->groupBy('pe.position_id')
            ->select('pe.position_id', DB::raw('SUM(pe.approved_slots) AS slots'), DB::raw('SUM(COALESCE(occ.filled, 0)) AS filled'));

        $assigned = DB::table('employee_assignments')
            ->where('is_current', true)
            ->where('assignment_status', AssignmentStatus::Active->value)
            ->whereIn('position_id', $positionIds)
            ->groupBy('position_id')
            ->select('position_id', DB::raw('COUNT(*) AS cnt'));

        $total = 'CASE WHEN COALESCE(est.slots, 0) > 0 THEN est.slots ELSE 1 END';

        return (clone $positions)->toBase()
            ->leftJoinSub($establishments, 'est', 'est.position_id', '=', 'positions.id')
            ->leftJoinSub($assigned, 'asg', 'asg.position_id', '=', 'positions.id')
            ->select([
                'positions.organization_id',
                'positions.organization_unit_id',
                'positions.grade_level',
                'positions.job_family',
                DB::raw("({$total}) AS total"),
                DB::raw("(CASE WHEN COALESCE(est.filled, 0) > 0 THEN est.filled
                    WHEN COALESCE(asg.cnt, 0) < ({$total}) THEN COALESCE(asg.cnt, 0)
                    ELSE ({$total}) END) AS filled"),
                // First-appearance order of the old in-memory grouping (org, unit, code).
                // Driver-aware text: MySQL has no VARCHAR in CAST and reads || as OR.
                DB::raw(SqlText::concat([
                    'COALESCE('.SqlText::idText('positions.organization_id').", '')",
                    "'|'",
                    'COALESCE('.SqlText::idText('positions.organization_unit_id').", '')",
                    "'|'",
                    "COALESCE(positions.job_position_code, '')",
                ]).' AS sort_key'),
            ]);
    }

    /**
     * Occupancy by work unit, laid out as the structure is: each institution,
     * then its units in tree order, a unit's own units right below it one step
     * in. The institution's row carries the figures of the whole institution.
     * A unit's row counts the positions placed in that unit itself. Positions
     * placed in no unit are counted in the institution's figure only: the list
     * names real work units and nothing else (owner, 2026-12-08).
     *
     * With `$everyUnit` the whole structure is listed, empty units as well.
     * Without it (a filter narrows the positions) only the units that hold a
     * match are listed, with the units above them so the place of each reads.
     *
     * @param  list<string>  $listedOrganizationIds  institutions to list even with no position
     * @return list<array{key: string, kind: string, depth: int, label_en: ?string, label_am: ?string, total: int, filled: int, vacant: int}>
     */
    private function unitStructureBreakdown(QueryBuilder $statusRows, array $listedOrganizationIds, bool $everyUnit): array
    {
        $counts = [];

        $grouped = DB::query()->fromSub($statusRows, 'ps')
            ->selectRaw('ps.organization_id, ps.organization_unit_id, SUM(ps.total) AS total, SUM(ps.filled) AS filled')
            ->groupBy('ps.organization_id', 'ps.organization_unit_id')
            ->get();

        foreach ($grouped as $row) {
            $counts[(string) $row->organization_id][(string) ($row->organization_unit_id ?? '')] = [(int) $row->total, (int) $row->filled];
        }

        $organizationIds = array_values(array_unique([...array_keys($counts), ...($everyUnit ? $listedOrganizationIds : [])]));

        if ($organizationIds === []) {
            return [];
        }

        $organizations = Organization::query()
            ->withTrashed()
            ->whereIn('id', $organizationIds)
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_am']);

        $units = OrganizationUnit::query()
            ->withTrashed()
            ->whereIn('organization_id', $organizationIds)
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->toBase()
            ->get(['id', 'organization_id', 'parent_unit_id', 'name_en', 'name_am', 'status', 'deleted_at']);

        $slice = static fn (string $key, string $kind, int $depth, ?string $en, ?string $am, array $count): array => [
            'key' => $key,
            'kind' => $kind,
            'depth' => $depth,
            'label_en' => $en,
            'label_am' => $am,
            'total' => $count[0],
            'filled' => $count[1],
            'vacant' => max(0, $count[0] - $count[1]),
        ];

        $rows = [];

        foreach ($organizations as $organization) {
            $organizationId = (string) $organization->id;
            $own = $units->where('organization_id', $organizationId);
            $ids = $own->pluck('id')->flip();
            // A unit whose parent is not in this institution's list starts at the top.
            $children = $own->groupBy(fn ($unit) => $unit->parent_unit_id !== null && $ids->has($unit->parent_unit_id) ? (string) $unit->parent_unit_id : '');
            $unitCounts = $counts[$organizationId] ?? [];
            $seen = [];

            $walk = function (string $parentId, int $depth) use (&$walk, &$seen, $children, $unitCounts, $everyUnit, $slice): array {
                $lines = [];

                foreach ($children->get($parentId, []) as $unit) {
                    $id = (string) $unit->id;

                    // A unit that is its own ancestor would never end.
                    if (isset($seen[$id])) {
                        continue;
                    }

                    $seen[$id] = true;
                    $below = $walk($id, $depth + 1);
                    $count = $unitCounts[$id] ?? null;
                    $current = $unit->deleted_at === null && (string) $unit->status === 'active';

                    if ($count !== null || $below !== [] || ($everyUnit && $current)) {
                        $lines[] = $slice($id, 'unit', $depth, $unit->name_en, $unit->name_am, $count ?? [0, 0]);
                        array_push($lines, ...$below);
                    }
                }

                return $lines;
            };

            $whole = [array_sum(array_column($unitCounts, 0)), array_sum(array_column($unitCounts, 1))];
            $rows[] = $slice('organization:'.$organizationId, 'organization', 0, $organization->name_en, $organization->name_am, $whole);
            array_push($rows, ...$walk('', 1));
        }

        return $rows;
    }

    /** A query-string id filter, or null when absent or not a uuid. */
    private function uuidFilter(Request $request, string $key): ?string
    {
        $value = $request->string($key)->toString();

        return Str::isUuid($value) ? $value : null;
    }

    public function status(Request $request, OrganizationScopeService $organizationScopeService, StructureTree $structureTree): Response
    {
        $this->authorize('viewAny', Position::class);

        $user = $request->user();
        $accessibleOrganizationIds = $organizationScopeService->accessibleOrganizationIds($user);
        $isAccessRestricted = ! $organizationScopeService->isUnrestricted($user);
        $isOrganizationScoped = $isAccessRestricted && $accessibleOrganizationIds->count() <= 1;

        // Id filters come straight from the query string. Anything that is not
        // a uuid is ignored rather than sent to the database: PostgreSQL
        // refuses it with an error, which the page showed as a 500.
        $organizationFilter = $this->uuidFilter($request, 'organization_id');
        $organizationUnitFilter = $this->uuidFilter($request, 'organization_unit_id');
        // The first institution of the structure covers every position under it (ADR 0045).
        $organizationFilterIds = $organizationFilter !== null ? $structureTree->listFilterIds($organizationFilter) : null;

        $baseQuery = Position::query()
            ->when($isAccessRestricted, fn ($query) => $query->whereIn('organization_id', $accessibleOrganizationIds))
            ->when($request->string('search')->toString() !== '', function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($nested) use ($search): void {
                    $nested->where('job_position_code', ci_like_operator(), "%{$search}%")
                        ->orWhere('old_code', ci_like_operator(), "%{$search}%")
                        ->orWhere('title_en', ci_like_operator(), "%{$search}%")
                        ->orWhere('title_am', ci_like_operator(), "%{$search}%")
                        ->orWhere('bpr_name', ci_like_operator(), "%{$search}%")
                        ->orWhere('grade_level', ci_like_operator(), "%{$search}%")
                        ->orWhere('job_family', ci_like_operator(), "%{$search}%");
                });
            })
            ->when($organizationFilterIds !== null, fn ($query) => $query->whereIn('organization_id', $organizationFilterIds))
            ->when($organizationUnitFilter !== null, fn ($query) => $query->where('organization_unit_id', $organizationUnitFilter))
            ->when($request->string('job_family')->toString() !== '', fn ($query) => $query->where('job_family', $request->string('job_family')->toString()))
            ->when($request->string('grade_level')->toString() !== '', fn ($query) => $query->where('grade_level', $request->string('grade_level')->toString()))
            ->when($request->filled('is_active'), fn ($query) => $query->where('is_active', $request->boolean('is_active')));

        // Summary tiles and charts are computed in SQL over every matching
        // position (production risk register SCL-1): one row per position with
        // its approved slots and filled count, aggregated by the database —
        // never a scope-wide collection loaded into PHP.
        $statusRows = $this->positionStatusRows($baseQuery, $isAccessRestricted ? $accessibleOrganizationIds->all() : null);

        $paginatedPositions = (clone $baseQuery)
            ->with([
                'organization:id,name_en,name_am',
                'organizationUnit:id,name_en,name_am',
            ])
            ->withCount([
                'assignments as active_assignments_count' => fn ($query) => $query
                    ->where('assignment_status', AssignmentStatus::Active->value)
                    ->where('is_current', true),
            ])
            ->orderBy('organization_id')
            ->orderBy('organization_unit_id')
            ->orderBy('job_position_code')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100))
            ->withQueryString();

        // Establishments only for the positions on this page.
        $establishmentsByPosition = PositionEstablishment::query()
            ->where('status', EstablishmentStatus::Approved->value)
            ->whereIn('position_id', $paginatedPositions->getCollection()->modelKeys())
            ->when($isAccessRestricted, fn ($query) => $query->whereIn('organization_id', $accessibleOrganizationIds))
            ->withCount([
                'occupancies as filled_positions' => fn ($query) => $query->where('status', OccupancyStatus::Active->value),
            ])
            ->get(['id', 'establishment_number', 'position_id', 'approved_slots'])
            ->groupBy('position_id');

        $attachStatus = function (Position $position) use ($establishmentsByPosition): void {
            $establishments = $establishmentsByPosition->get($position->id, collect());
            $approvedSlots = (int) $establishments->sum('approved_slots');
            $establishmentFilled = (int) $establishments->sum('filled_positions');
            $activeAssignments = (int) $position->active_assignments_count;

            $position->status_total_positions = $approvedSlots > 0 ? $approvedSlots : 1;
            $position->status_filled_positions = $establishmentFilled > 0 ? $establishmentFilled : min($activeAssignments, $position->status_total_positions);
            $position->status_establishment_number = $establishments->pluck('establishment_number')->filter()->implode(', ');
        };

        $paginatedPositions->getCollection()->each($attachStatus);

        $organizations = Organization::query()
            ->when($isAccessRestricted, fn ($query) => $query->whereIn('id', $accessibleOrganizationIds))
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_am']);

        $organizationUnits = OrganizationUnit::query()
            ->when($isAccessRestricted, fn ($query) => $query->whereIn('organization_id', $accessibleOrganizationIds))
            ->when($organizationFilter !== null, fn ($query) => $query->where('organization_id', $organizationFilter))
            ->orderBy('name_en')
            ->get(['id', 'organization_id', 'name_en', 'name_am']);

        $mapPosition = function (Position $position) use ($establishmentsByPosition): array {
            $filled = (int) $position->status_filled_positions;
            $total = (int) $position->status_total_positions;

            return [
                'id' => $position->id,
                'position_id' => $position->id,
                'establishment_id' => $establishmentsByPosition->get($position->id, collect())->first()?->id,
                'establishment_number' => $position->status_establishment_number,
                'job_position_code' => $position->job_position_code,
                'title_en' => $position->title_en,
                'title_am' => $position->title_am,
                'grade_level' => $position->grade_level,
                'job_family' => $position->job_family,
                'organization_name_en' => $position->organization?->name_en,
                'organization_name_am' => $position->organization?->name_am,
                'department_name_en' => $position->organizationUnit?->name_en ?? $position->organization?->name_en,
                'department_name_am' => $position->organizationUnit?->name_am ?? $position->organization?->name_am,
                'is_active' => (bool) $position->is_active,
                'total_positions' => $total,
                'filled_positions' => $filled,
                'vacant_positions' => max(0, $total - $filled),
            ];
        };

        $positions = $paginatedPositions->through($mapPosition);

        // Options for the job family filter: every family in the chosen
        // institution, not only the one already picked.
        $jobFamilies = Position::query()
            ->when($isAccessRestricted, fn ($query) => $query->whereIn('organization_id', $accessibleOrganizationIds))
            ->when($organizationFilterIds !== null, fn ($query) => $query->whereIn('organization_id', $organizationFilterIds))
            ->whereNotNull('job_family')
            ->distinct()
            ->orderBy('job_family')
            ->pluck('job_family')
            ->filter()
            ->values()
            ->all();

        $totals = DB::query()->fromSub($statusRows, 'ps')
            ->selectRaw('COALESCE(SUM(ps.total), 0) AS total, COALESCE(SUM(ps.filled), 0) AS filled')
            ->first();
        $summaryTotal = (int) $totals->total;
        $summaryFilled = (int) $totals->filled;
        $summaryVacant = max(0, $summaryTotal - $summaryFilled);

        // Breakdowns power the status charts. They aggregate the same
        // filter-aware rows as the summary tiles, so the charts always agree
        // with the headline numbers.
        $buildBreakdown = function (string $column, callable $labelsFor) use ($statusRows): array {
            $key = 'COALESCE(NULLIF('.SqlText::idText('ps.'.$column).", ''), '__unassigned__')";
            $rows = DB::query()->fromSub($statusRows, 'ps')
                ->selectRaw("{$key} AS group_key, SUM(ps.total) AS total, SUM(ps.filled) AS filled, MIN(ps.sort_key) AS first_seen")
                ->groupByRaw($key)
                ->get();
            $labels = $labelsFor($rows->pluck('group_key')->reject(fn ($k) => $k === '__unassigned__')->values()->all());

            $groups = $rows
                // Same order as before: largest first, ties in first-appearance order.
                ->sortBy([['total', 'desc'], ['first_seen', 'asc']])
                ->map(function ($row) use ($labels): array {
                    $total = (int) $row->total;
                    $filled = (int) $row->filled;
                    [$labelEn, $labelAm] = $row->group_key === '__unassigned__' ? [null, null] : ($labels[$row->group_key] ?? [$row->group_key, $row->group_key]);

                    return [
                        'key' => (string) $row->group_key,
                        'label_en' => $labelEn,
                        'label_am' => $labelAm,
                        'total' => $total,
                        'filled' => $filled,
                        'vacant' => max(0, $total - $filled),
                    ];
                })
                ->values();

            // Every group is listed (owner, 2026-12-02): no "other" bucket.
            return $groups->all();
        };

        $groupingKey = $isOrganizationScoped ? 'unit' : 'organization';

        // Grade levels within each institution, each list ordered as the city-wide one: largest first.
        $gradeLevelsByOrganization = function () use ($statusRows): array {
            $key = "COALESCE(NULLIF(ps.grade_level, ''), '__unassigned__')";

            return DB::query()->fromSub($statusRows, 'ps')
                ->selectRaw("ps.organization_id, {$key} AS group_key, SUM(ps.total) AS total, SUM(ps.filled) AS filled, MIN(ps.sort_key) AS first_seen")
                ->groupBy('ps.organization_id')
                ->groupByRaw($key)
                ->get()
                ->sortBy([['total', 'desc'], ['first_seen', 'asc']])
                ->groupBy(fn ($row): string => (string) $row->organization_id)
                ->map(fn ($rows): array => $rows->map(fn ($row): array => [
                    'key' => (string) $row->group_key,
                    'label_en' => $row->group_key === '__unassigned__' ? null : (string) $row->group_key,
                    'label_am' => $row->group_key === '__unassigned__' ? null : (string) $row->group_key,
                    'total' => (int) $row->total,
                    'filled' => (int) $row->filled,
                    'vacant' => max(0, (int) $row->total - (int) $row->filled),
                ])->values()->all())
                ->all();
        };

        // "All institutions" means the ones with no position yet as well. They
        // are added as empty rows unless a filter narrows the positions, where
        // a wall of zeros would only hide the matches.
        $narrowed = $request->string('search')->toString() !== ''
            || $organizationUnitFilter !== null
            || $request->string('job_family')->toString() !== ''
            || $request->string('grade_level')->toString() !== ''
            || $request->filled('is_active');
        $withEmptyOrganizations = function (array $groups) use ($organizations, $organizationFilterIds, $narrowed): array {
            if ($narrowed) {
                return $groups;
            }

            $listed = array_column($groups, 'key');
            $empty = $organizations
                ->when($organizationFilterIds !== null, fn ($all) => $all->whereIn('id', $organizationFilterIds))
                ->reject(fn (Organization $organization) => in_array((string) $organization->id, $listed, true))
                ->map(fn (Organization $organization): array => [
                    'key' => (string) $organization->id,
                    'label_en' => $organization->name_en,
                    'label_am' => $organization->name_am,
                    'total' => 0,
                    'filled' => 0,
                    'vacant' => 0,
                ])
                ->values()
                ->all();

            return [...$groups, ...$empty];
        };

        $namesFor = fn (string $modelClass) => fn (array $ids): array => $modelClass::query()
            ->withTrashed()
            ->whereIn('id', $ids)
            ->get(['id', 'name_en', 'name_am'])
            ->mapWithKeys(fn ($model) => [(string) $model->id => [$model->name_en, $model->name_am]])
            ->all();

        // By work unit as well: every institution the viewer may see (or the
        // chosen one), each followed by its units. The page shows one
        // institution's units at a time, the one picked in the list beside it.
        $structureOrganizationIds = $organizations
            ->when($organizationFilterIds !== null, fn ($all) => $all->whereIn('id', $organizationFilterIds))
            ->pluck('id')
            ->map(fn ($id): string => (string) $id)
            ->all();
        $unitStructure = $this->unitStructureBreakdown($statusRows, $structureOrganizationIds, ! $narrowed);

        $breakdowns = [
            'grouping' => $groupingKey,
            'by_unit' => $unitStructure,
            // One institution only: the list by institution would be a single row, so the structure stands in its place.
            'by_group' => $groupingKey === 'unit'
                ? []
                : $withEmptyOrganizations($buildBreakdown('organization_id', $namesFor(Organization::class))),
            'by_grade_level' => $buildBreakdown('grade_level', fn (array $keys): array => []),
            // The same list for each institution on its own, for the one picked in the list by institution.
            'by_grade_level_of' => $groupingKey === 'unit' ? [] : $gradeLevelsByOrganization(),
        ];

        return Inertia::render('Positions/Status', [
            'summary' => [
                'total_positions' => $summaryTotal,
                'filled_positions' => $summaryFilled,
                'vacant_positions' => $summaryVacant,
                'occupancy_rate' => $summaryTotal > 0 ? round($summaryFilled / $summaryTotal * 100, 1) : 0.0,
            ],
            'breakdowns' => $breakdowns,
            'positions' => [
                'data' => $positions->items(),
                'meta' => [
                    'current_page' => $positions->currentPage(),
                    'last_page' => $positions->lastPage(),
                    'per_page' => $positions->perPage(),
                    'total' => $positions->total(),
                    'from' => $positions->firstItem(),
                    'to' => $positions->lastItem(),
                ],
            ],
            'organizations' => $organizations,
            'organizationUnits' => $organizationUnits,
            'jobFamilies' => $jobFamilies,
            'isOrganizationScoped' => $isOrganizationScoped,
            'filters' => $request->only(['search', 'organization_id', 'organization_unit_id', 'job_family', 'grade_level', 'is_active', 'per_page']),
        ]);
    }

    /**
     * The position registry, laid out like the employee registry: one filter
     * bar (search, organization, unit, job family, grade, status, occupancy)
     * over a paginated table across every organization the actor may see.
     */
    public function index(Request $request, OrganizationScopeService $organizationScopeService, StructureTree $structureTree): Response
    {
        $this->authorize('viewAny', Position::class);

        $user = $request->user();
        $accessibleOrganizationIds = $organizationScopeService->accessibleOrganizationIds($user);
        $isAccessRestricted = ! $organizationScopeService->isUnrestricted($user);
        $isOrganizationScoped = $isAccessRestricted && $accessibleOrganizationIds->count() <= 1;

        $organizationFilter = $this->uuidFilter($request, 'organization_id');
        $unitFilter = $this->uuidFilter($request, 'organization_unit_id');

        // Fail closed: a scoped actor asking for an organization outside the
        // scope is refused, not quietly shown nothing.
        if ($organizationFilter !== null && ! $organizationScopeService->canAccess($user, $organizationFilter)) {
            abort(403);
        }

        // A scoped actor with a single organization works inside it, as on the employee list.
        if ($organizationFilter === null && $isOrganizationScoped && $accessibleOrganizationIds->count() === 1) {
            $organizationFilter = (string) $accessibleOrganizationIds->first();
        }

        $organizations = Organization::query()
            ->when($isAccessRestricted, fn ($query) => $query->whereIn('id', $accessibleOrganizationIds))
            ->orderBy('name_en')
            ->get(['id', 'code', 'name_en', 'name_am', 'status', 'logo_path']);

        $selectedOrganization = $organizationFilter !== null ? $organizations->firstWhere('id', $organizationFilter) : null;

        // The first institution of the structure lists every position under it (ADR 0045).
        $organizationFilterIds = $organizationFilter !== null ? $structureTree->listFilterIds($organizationFilter) : null;

        $organizationUnits = $organizationFilter !== null
            ? OrganizationUnit::query()
                ->where('organization_id', $organizationFilter)
                ->orderBy('sort_order')
                ->orderBy('name_en')
                ->get(['id', 'code', 'name_en', 'name_am'])
            : collect();

        $selectedUnit = $unitFilter !== null ? $organizationUnits->firstWhere('id', $unitFilter) : null;
        // A unit that does not belong to the chosen organization is ignored, never trusted.
        $unitFilter = $selectedUnit?->id;

        $heldSeat = fn ($assignments) => $assignments
            ->where('is_current', true)
            ->where('assignment_status', AssignmentStatus::Active->value);
        $search = trim($request->string('search')->toString());
        $occupancy = $request->string('occupancy')->toString();
        $repeatedOnly = $request->boolean('repeated_old_code');
        // Matches codes in PHP the way the database grouped them.
        $codeKey = DB::getDriverName() === 'mysql'
            ? fn (?string $code): string => mb_strtolower((string) $code)
            : fn (?string $code): string => (string) $code;

        // Old codes that more than one position carries, anywhere in the
        // system (owner, 2026-12-01: a repeat is global, not per institution),
        // grouped once and joined. A scoped actor's counts include positions in
        // institutions outside the scope; only the visible ones are listed.
        // (A correlated EXISTS per row took over a second on 451 positions.)
        $repeatedGroups = DB::table('positions')
            ->whereNull('deleted_at')
            ->whereNotNull('old_code')
            ->where('old_code', '<>', '')
            ->groupBy('old_code')
            ->havingRaw('COUNT(*) > 1')
            ->select('old_code')
            ->selectRaw('COUNT(*) AS total');
        $joinRepeatedGroups = fn (string $alias) => DB::table("positions as {$alias}")
            ->joinSub($repeatedGroups, 'repeated_groups', fn ($join) => $join
                ->on('repeated_groups.old_code', '=', "{$alias}.old_code"))
            ->whereNull("{$alias}.deleted_at");
        $repeatedPositionIds = fn () => $joinRepeatedGroups('repeated')->select('repeated.id');

        $filtered = Position::query()
            ->when($isAccessRestricted, fn ($query) => $query->whereIn('organization_id', $accessibleOrganizationIds))
            ->when($organizationFilterIds !== null, fn ($query) => $query->whereIn('organization_id', $organizationFilterIds))
            ->when($unitFilter !== null, fn ($query) => $query->where('organization_unit_id', $unitFilter))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($nested) use ($search): void {
                    $nested->where('job_position_code', ci_like_operator(), "%{$search}%")
                        ->orWhere('old_code', ci_like_operator(), "%{$search}%")
                        ->orWhere('title_en', ci_like_operator(), "%{$search}%")
                        ->orWhere('title_am', ci_like_operator(), "%{$search}%")
                        ->orWhere('bpr_name', ci_like_operator(), "%{$search}%");
                });
            })
            ->when($request->string('job_family')->toString() !== '', fn ($q) => $q->where('job_family', $request->string('job_family')->toString()))
            ->when($request->string('grade_level')->toString() !== '', fn ($q) => $q->where('grade_level', $request->string('grade_level')->toString()))
            // Exact old code: the Flags column opens every position sharing one.
            ->when($request->string('old_code')->toString() !== '', fn ($q) => $q->where('old_code', $request->string('old_code')->toString()))
            // Only positions whose old code another position also carries.
            ->when($repeatedOnly, fn ($q) => $q->whereIn('id', $repeatedPositionIds()))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            // Vacant / held, by the one Core rule: an active current assignment holds the seat.
            ->when(in_array($occupancy, ['vacant', 'held'], true), fn ($q) => $occupancy === 'held'
                ? $q->whereHas('assignments', $heldSeat)
                : $q->whereDoesntHave('assignments', $heldSeat));

        // Summary cards: counted in SQL over every position the filters match,
        // never by loading the scope into PHP.
        $summaryTotal = (clone $filtered)->count();
        $summaryHeld = (clone $filtered)->whereHas('assignments', $heldSeat)->count();
        $summaryRepeatedOldCode = (clone $filtered)->whereIn('id', $repeatedPositionIds())->count();

        // Which old codes repeat: one row per code that a filtered position
        // carries, most repeated first, with the system-wide count. Capped;
        // the total says how many there are.
        $repeatedCodesQuery = $joinRepeatedGroups('listed')
            ->whereIn('listed.id', (clone $filtered)->select('positions.id'))
            ->groupBy('repeated_groups.old_code', 'repeated_groups.total')
            ->select('repeated_groups.old_code', 'repeated_groups.total');
        $repeatedOldCodeTotal = $summaryRepeatedOldCode > 0
            ? DB::query()->fromSub(clone $repeatedCodesQuery, 'repeated_codes')->count()
            : 0;
        $repeatedOldCodes = $summaryRepeatedOldCode > 0
            ? (clone $repeatedCodesQuery)
                ->orderByDesc('repeated_groups.total')
                ->orderBy('repeated_groups.old_code')
                ->limit(self::REPEATED_OLD_CODE_LIST_LIMIT)
                ->get()
                ->map(fn ($row): array => ['old_code' => $row->old_code, 'total' => (int) $row->total])
                ->values()
                ->all()
            : [];

        // The positions behind each listed code, so the list says which ones
        // share it without a click: every institution the actor may see, one
        // query for every listed code. `hidden` counts the rest.
        if ($repeatedOldCodes !== []) {
            $sharing = Position::query()
                ->when($isAccessRestricted, fn ($query) => $query->whereIn('organization_id', $accessibleOrganizationIds))
                ->whereIn('old_code', collect($repeatedOldCodes)->pluck('old_code')->all())
                ->with(['organization:id,name_en,name_am', 'organizationUnit:id,name_en,name_am'])
                ->orderBy('organization_id')
                ->orderBy('job_position_code')
                ->get(['id', 'organization_id', 'organization_unit_id', 'old_code', 'job_position_code', 'title_en', 'title_am', 'is_active'])
                // Grouped in PHP the way the database compared the codes:
                // MySQL collations ignore case, PostgreSQL and SQLite do not.
                ->groupBy(fn (Position $position) => $codeKey($position->old_code));

            $repeatedOldCodes = array_map(function (array $item) use ($sharing, $codeKey): array {
                $visible = $sharing->get($codeKey($item['old_code'])) ?? collect();

                return [
                    ...$item,
                    'hidden' => max(0, $item['total'] - $visible->count()),
                    'positions' => $visible->map(fn (Position $position): array => [
                        'id' => $position->id,
                        'job_position_code' => $position->job_position_code,
                        'title_en' => $position->title_en,
                        'title_am' => $position->title_am,
                        'is_active' => (bool) $position->is_active,
                        'organization_id' => $position->organization_id,
                        'organization_name_en' => $position->organization?->name_en,
                        'organization_name_am' => $position->organization?->name_am,
                        'unit_name_en' => $position->organizationUnit?->name_en,
                        'unit_name_am' => $position->organizationUnit?->name_am,
                    ])->values()->all(),
                ];
            }, $repeatedOldCodes);
        }
        $summaryNotApproved = (clone $filtered)
            ->whereNotIn('id', PositionEstablishment::query()
                ->where('status', EstablishmentStatus::Approved->value)
                ->select('position_id'))
            ->count();

        $paginated = (clone $filtered)
            ->with([
                'organization:id,name_en,name_am',
                'organizationUnit:id,code,name_en,name_am',
                'occupation:id,isco_code,name_en,name_am',
                // The current holder of the seat, shown in the row.
                'assignments' => fn ($query) => $heldSeat($query)
                    ->with('employee:id,employee_number,first_name,last_name,full_name'),
            ])
            // Repeated old codes only: the positions sharing a code sit together,
            // whichever institution they belong to.
            ->when($repeatedOnly, fn ($query) => $query->orderBy('old_code'))
            ->orderBy('organization_id')
            ->orderBy('organization_unit_id')
            ->orderBy('job_position_code')
            ->paginate(50)
            ->withQueryString();

        $establishmentsByPosition = PositionEstablishment::query()
            ->whereIn('position_id', $paginated->getCollection()->modelKeys())
            ->whereIn('status', [EstablishmentStatus::Draft->value, EstablishmentStatus::Approved->value])
            ->get(['id', 'position_id', 'status', 'approved_slots', 'establishment_number'])
            ->groupBy('position_id')
            ->map(fn ($group) => $group->sortBy(fn ($e) => $e->status->value === EstablishmentStatus::Approved->value ? 0 : 1)->first());

        // Flags: how many positions in the whole system carry each old code on
        // this page. One grouped query for the page, whatever its size.
        $pageOldCodes = $paginated->getCollection()->pluck('old_code')->filter(fn ($code) => filled($code))->unique()->values();
        $oldCodeCounts = $pageOldCodes->isEmpty() ? collect() : Position::query()
            ->whereIn('old_code', $pageOldCodes)
            ->groupBy('old_code')
            ->selectRaw('old_code, COUNT(*) AS total')
            ->get()
            ->mapWithKeys(fn ($row) => [$codeKey($row->old_code) => (int) $row->total]);

        $positionData = collect(PositionResource::collection($paginated->getCollection())->resolve())
            ->map(function (array $row) use ($establishmentsByPosition, $paginated, $oldCodeCounts, $codeKey): array {
                $row['old_code_count'] = filled($row['old_code'] ?? null)
                    ? (int) $oldCodeCounts->get($codeKey($row['old_code']), 1)
                    : 0;

                $est = $establishmentsByPosition->get($row['id']);
                $row['establishment'] = $est ? [
                    'id' => $est->id,
                    'status' => $est->status->value,
                    'approved_slots' => $est->approved_slots,
                    'establishment_number' => $est->establishment_number,
                ] : null;

                $holder = $paginated->getCollection()->firstWhere('id', $row['id'])?->assignments->first()?->employee;
                $row['holder'] = $holder ? [
                    'id' => $holder->id,
                    'employee_number' => $holder->employee_number,
                    'first_name' => $holder->first_name,
                    'last_name' => $holder->last_name,
                    'full_name' => $holder->full_name,
                ] : null;

                return $row;
            })
            ->values()
            ->all();

        $jobFamilies = Position::query()
            ->when($isAccessRestricted, fn ($query) => $query->whereIn('organization_id', $accessibleOrganizationIds))
            ->when($organizationFilterIds !== null, fn ($query) => $query->whereIn('organization_id', $organizationFilterIds))
            ->whereNotNull('job_family')
            ->distinct()
            ->orderBy('job_family')
            ->pluck('job_family')
            ->filter()
            ->values()
            ->all();

        return Inertia::render('Positions/Index', [
            'isOrganizationScoped' => $isOrganizationScoped,
            'showOrganizationColumn' => ! $isOrganizationScoped,
            'organizations' => $organizations->map(fn (Organization $organization): array => [
                'id' => $organization->id,
                'name_en' => $organization->name_en,
                'name_am' => $organization->name_am,
            ])->values()->all(),
            'organizationUnits' => $organizationUnits->values()->all(),
            'jobFamilies' => $jobFamilies,
            'selectedOrganization' => $selectedOrganization,
            'selectedUnit' => $selectedUnit ? [
                'id' => $selectedUnit->id,
                'name_en' => $selectedUnit->name_en,
                'name_am' => $selectedUnit->name_am,
            ] : null,
            'positions' => $positionData,
            'summary' => [
                'total' => $summaryTotal,
                'held' => $summaryHeld,
                'vacant' => max(0, $summaryTotal - $summaryHeld),
                'occupancy_rate' => $summaryTotal > 0 ? round($summaryHeld / $summaryTotal * 100, 1) : 0.0,
                'repeated_old_code' => $summaryRepeatedOldCode,
                'not_approved' => $summaryNotApproved,
            ],
            'repeatedOldCodes' => [
                'items' => $repeatedOldCodes,
                'total' => $repeatedOldCodeTotal,
            ],
            'positions_pagination' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
            'filters' => [
                ...$request->only(['search', 'job_family', 'grade_level', 'is_active', 'occupancy', 'old_code']),
                'repeated_old_code' => $repeatedOnly ? '1' : '',
                'organization_id' => $organizationFilter ?? '',
                'organization_unit_id' => $unitFilter ?? '',
            ],
            'can' => [
                'create' => $user?->can('create', Position::class) ?? false,
                'approve_establishment' => $user?->can('position-establishments.approve') ?? false,
                'unlock' => $user?->can('positions.unlock') ?? false,
            ],
        ]);
    }

    public function create(
        Request $request,
        OrganizationScopeService $organizationScopeService,
        PositionCodeContextResolver $positionCodeContextResolver,
    ): Response {
        $this->authorize('create', Position::class);

        $organizationId = $request->string('organization_id')->toString() ?: null;
        $organizationUnitId = $request->string('organization_unit_id')->toString() ?: null;

        // Prefill params arrive from the structure tree, but they are just query
        // string values — validate them against the actor's scope, and make sure
        // the unit really belongs to the organization it is paired with.
        if ($organizationId !== null && ! $organizationScopeService->canAccess($request->user(), $organizationId)) {
            abort(403);
        }

        if ($organizationUnitId !== null) {
            $unitOrganizationId = OrganizationUnit::query()
                ->whereKey($organizationUnitId)
                ->value('organization_id');

            if ($unitOrganizationId !== null) {
                if (! $organizationScopeService->canAccess($request->user(), (string) $unitOrganizationId)) {
                    abort(403);
                }

                if ($organizationId !== null && (string) $unitOrganizationId !== $organizationId) {
                    abort(403);
                }

                $organizationId ??= (string) $unitOrganizationId;
            }
        }

        $organizationUnits = $organizationId
            ? OrganizationUnit::query()
                ->where('organization_id', $organizationId)
                ->whereNull('deleted_at')
                ->orderBy('name_en')
                ->get(['id', 'name_en', 'name_am', 'code', 'organization_unit_type_id'])
                ->map(function (OrganizationUnit $unit) use ($organizationId, $positionCodeContextResolver): array {
                    $resolved = $positionCodeContextResolver->resolve($organizationId, $unit->id);

                    $ownerOrganization = null;
                    $hostOrganization = null;

                    // Only hosted units carry the owner/host pair to the form.
                    if ($resolved['host_organization_id'] !== null) {
                        $pair = Organization::query()
                            ->whereIn('id', array_filter([$resolved['owner_organization_id'], $resolved['host_organization_id']]))
                            ->get(['id', 'code', 'name_en', 'name_am'])
                            ->keyBy('id');

                        $ownerOrganization = $pair->get($resolved['owner_organization_id'])?->only(['id', 'code', 'name_en', 'name_am']);
                        $hostOrganization = $pair->get($resolved['host_organization_id'])?->only(['id', 'code', 'name_en', 'name_am']);
                    }

                    return [
                        'id' => $unit->id,
                        'name_en' => $unit->name_en,
                        'name_am' => $unit->name_am,
                        'code' => $unit->code,
                        'organization_unit_type_id' => $unit->organization_unit_type_id,
                        'owner_organization' => $ownerOrganization,
                        'host_organization' => $hostOrganization,
                    ];
                })
                ->all()
            : [];

        $occupations = Occupation::query()
            ->whereNull('deleted_at')
            ->orderBy('isco_code')
            ->get(['id', 'isco_code', 'name_en', 'name_am'])
            ->toArray();

        $gradeLevels = GradeLevel::query()
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return Inertia::render('Positions/Create', [
            'organizations' => Organization::query()
                ->whereIn('id', $organizationScopeService->accessibleOrganizationIds(request()->user()))
                ->orderBy('name_en')
                ->get(['id', 'name_en', 'name_am']),
            'organizationUnits' => $organizationUnits,
            'occupations' => $occupations,
            'gradeLevels' => $gradeLevels,
            'jobFamilies' => $this->jobFamilySuggestions($organizationScopeService->accessibleOrganizationIds($request->user())->all()),
            'selectedOrganizationId' => $organizationId,
            'selectedOrganizationUnitId' => $organizationUnitId,
        ]);
    }

    /**
     * Job families already written on positions the actor may see, offered as
     * suggestions on the forms so one institution keeps one spelling. The
     * field itself stays free text (plan decision D-10: no job-family master).
     *
     * @param  list<string>  $organizationIds
     * @return list<string>
     */
    private function jobFamilySuggestions(array $organizationIds): array
    {
        return Position::query()
            ->whereIn('organization_id', $organizationIds)
            ->whereNotNull('job_family')
            ->where('job_family', '!=', '')
            ->distinct()
            ->orderBy('job_family')
            ->limit(200)
            ->pluck('job_family')
            ->values()
            ->all();
    }

    public function store(StorePositionRequest $request, CreatePositionAction $action): RedirectResponse
    {
        $position = $action->execute($request->validated(), $request->user());

        return to_route('positions.show', $position)
            ->with('flash', ['message' => __('positions.created_successfully'), 'type' => 'success']);
    }

    public function show(Request $request, Position $position, PositionPerformance $performance): Response
    {
        $this->authorize('view', $position);

        $position->load('organization:id,name_en,name_am', 'organizationUnit:id,name_en,name_am,code', 'occupation:id,isco_code,name_en,name_am');
        $position->loadCount('assignments');

        $user = $request->user();
        $canViewServices = $user->can('createForPosition', [PositionService::class, $position]);
        $plans = $performance->positionPlans($user, $position->getKey(), $position->organization_id);

        $movementHistory = $position->movements()
            ->with([
                'fromOrganizationUnit:id,name_en,name_am,code',
                'toOrganizationUnit:id,name_en,name_am,code',
                'movedBy:id,name',
            ])
            ->get()
            ->map(fn ($movement): array => [
                'id' => $movement->id,
                'from_organization_unit' => $movement->fromOrganizationUnit?->only(['id', 'name_en', 'name_am', 'code']),
                'to_organization_unit' => $movement->toOrganizationUnit?->only(['id', 'name_en', 'name_am', 'code']),
                'moved_by' => $movement->movedBy?->only(['id', 'name']),
                'reason' => $movement->reason,
                'moved_at' => $movement->moved_at?->toISOString(),
            ])
            ->values();

        return Inertia::render('Positions/Show', [
            'position' => [
                ...(new PositionResource($position))->resolve(),
                'is_approved' => PositionEstablishment::query()->where('position_id', $position->getKey())->where('status', EstablishmentStatus::Approved->value)->exists(),
            ],
            'movementHistory' => $movementHistory,
            'positionServices' => $canViewServices ? PositionService::query()->where('position_id', $position->getKey())
                ->where('organization_id', $position->organization_id)->orderBy('sort_order')->orderBy('service_no')
                ->get(['id', 'service_no', 'name_en', 'name_am', 'description', 'is_active'])->toArray() : [],
            'currentPerformancePlans' => $plans['current'],
            'historicalPerformancePlans' => $plans['historical'],
            'canViewPerformancePlans' => $plans['can_view'],
            'canViewPositionServices' => $canViewServices,
            // Floating employees come first when the position is filled; shown, never enforced (ADR 0071).
            'floatingCandidates' => $user->can('employees.viewFloating') ? $this->floatingCandidates($position) : [],
            'canPlaceFloating' => $user->can('employees.float'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function floatingCandidates(Position $position): array
    {
        $capacity = app(PositionCapacityService::class);
        if (! $position->is_active || ! $capacity->hasFreeSlot((string) $position->getKey())) {
            return [];
        }

        return app(FloatingPeriods::class)->candidatesFor($position)
            ->map(fn (EmployeeFloatingPeriod $period): array => [
                'id' => (string) $period->id,
                'employee_number' => $period->employee?->employee_number,
                'name_en' => $period->employee?->fullNameEn(),
                'name_am' => $period->employee?->fullNameAm(),
                'from_title_en' => $period->fromPosition?->title_en,
                'from_title_am' => $period->fromPosition?->title_am,
                'grade_level' => $period->fromPosition?->grade_level,
                'started_on' => $period->started_on->toDateString(),
            ])->all();
    }

    public function move(Position $position): Response
    {
        $this->authorize('move', $position);

        $position->load(
            'organization:id,name_en,name_am',
            'organizationUnit:id,name_en,name_am,code',
        );

        $targetOrganizationUnits = OrganizationUnit::query()
            ->where('organization_id', $position->organization_id)
            ->active()
            ->whereKeyNot($position->organization_unit_id)
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_am', 'code']);

        $isOccupied = $position->assignments()
            ->where('assignment_status', AssignmentStatus::Active->value)
            ->where('is_current', true)
            ->exists();

        return Inertia::render('Positions/Move', [
            'position' => (new PositionResource($position))->resolve(),
            'targetOrganizationUnits' => $targetOrganizationUnits,
            'isOccupied' => $isOccupied,
        ]);
    }

    public function storeMove(
        MovePositionRequest $request,
        Position $position,
        MovePositionAction $action,
    ): RedirectResponse {
        $validated = $request->validated();

        $action->execute(
            $position,
            $validated['target_organization_unit_id'],
            $validated['reason'],
            $request->user(),
            $request,
        );

        return to_route('positions.show', $position)
            ->with('flash', ['message' => __('positions.moved_successfully'), 'type' => 'success']);
    }

    public function edit(Position $position, OrganizationScopeService $organizationScopeService): Response
    {
        $this->authorize('update', $position);

        $position->load('organization:id,name_en,name_am', 'organizationUnit:id,name_en,name_am,code', 'occupation:id,isco_code,name_en,name_am');

        $organizationUnits = $position->organization_id
            ? OrganizationUnit::query()
                ->where('organization_id', $position->organization_id)
                ->whereNull('deleted_at')
                ->orderBy('name_en')
                ->get(['id', 'name_en', 'name_am', 'code', 'organization_unit_type_id'])
                ->toArray()
            : [];

        $occupations = Occupation::query()
            ->whereNull('deleted_at')
            ->orderBy('isco_code')
            ->get(['id', 'isco_code', 'name_en', 'name_am'])
            ->toArray();

        $gradeLevels = GradeLevel::query()
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return Inertia::render('Positions/Edit', [
            'position' => (new PositionResource($position))->resolve(),
            'organizations' => Organization::query()
                ->whereIn('id', $organizationScopeService->accessibleOrganizationIds(request()->user()))
                ->orderBy('name_en')
                ->get(['id', 'name_en', 'name_am']),
            'organizationUnits' => $organizationUnits,
            'occupations' => $occupations,
            'gradeLevels' => $gradeLevels,
            'jobFamilies' => $this->jobFamilySuggestions($position->organization_id ? [$position->organization_id] : []),
        ]);
    }

    public function update(UpdatePositionRequest $request, Position $position, UpdatePositionAction $action): RedirectResponse
    {
        $action->execute($position, $request->validated(), $request->user());

        return to_route('positions.show', $position)
            ->with('flash', ['message' => __('positions.updated_successfully'), 'type' => 'success']);
    }

    public function archive(Request $request, Position $position, ArchivePositionAction $action): RedirectResponse
    {
        $this->authorize('archive', $position);

        $action->execute($position, $request->user(), $request->string('reason')->toString() ?: null, $request);

        return to_route('positions.index')->with('flash', ['message' => __('recycle-bin.archived_successfully'), 'type' => 'success']);
    }

    public function approveEstablishment(
        Position $position,
        ApprovePositionEstablishmentAction $action,
    ): RedirectResponse {
        $this->authorize('create', PositionEstablishment::class);

        /** @var User $actor */
        $actor = Auth::user();

        $establishment = $this->establishmentOf($position);
        if ($establishment->status->value === EstablishmentStatus::Approved->value) {
            return back()->with('flash', ['message' => __('position-establishments.alreadyApproved'), 'type' => 'info']);
        }

        $this->authorize('approve', $establishment);

        $action->execute($establishment, $actor);

        return back()->with('flash', ['message' => __('position-establishments.approved'), 'type' => 'success']);
    }

    /**
     * Approves the establishment of several positions in one go (the registry's
     * row selection). Each position is handled as the single action handles it:
     * a position already approved is counted and left alone, one the actor may
     * not approve is counted and skipped, so one refusal never undoes the rest.
     */
    public function approveEstablishments(Request $request, ApprovePositionEstablishmentAction $action): RedirectResponse
    {
        $this->authorize('create', PositionEstablishment::class);

        /** @var User $actor */
        $actor = Auth::user();
        $data = $request->validate([
            'position_ids' => ['required', 'array', 'min:1', 'max:500'],
            'position_ids.*' => ['required', 'uuid', 'distinct'],
        ]);

        $approved = 0;
        $already = 0;
        $skipped = 0;
        foreach (Position::query()->whereIn('id', $data['position_ids'])->get() as $position) {
            $establishment = $this->establishmentOf($position);
            if ($establishment->status->value === EstablishmentStatus::Approved->value) {
                $already++;

                continue;
            }
            if (! $actor->can('approve', $establishment)) {
                $skipped++;

                continue;
            }
            $action->execute($establishment, $actor);
            $approved++;
        }

        $message = __('position-establishments.approvedMany', ['approved' => $approved]);
        if ($already > 0) {
            $message .= ' '.__('position-establishments.approvedManyAlready', ['count' => $already]);
        }
        if ($skipped > 0) {
            $message .= ' '.__('position-establishments.approvedManySkipped', ['count' => $skipped]);
        }

        return back()->with('flash', ['message' => $message, 'type' => $approved > 0 ? 'success' : 'info']);
    }

    /** The position's open establishment (draft or approved), created as a one-slot draft when it has none. */
    /** Opens a locked position so that one employee can be placed on it (ADR 0055). */
    public function unlock(Request $request, Position $position, PositionLockService $locks): RedirectResponse
    {
        $this->authorize('unlock', $position);
        // The reason, or the letter that asks for the placement, is required for the audit (ADR 0055).
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $locks->unlock($position, $request->user(), trim($data['reason']));

        return back()->with('flash', ['message' => __('positions.unlocked_successfully'), 'type' => 'success']);
    }

    /** Locks an opened position again without a placement. */
    public function lock(Request $request, Position $position, PositionLockService $locks): RedirectResponse
    {
        $this->authorize('unlock', $position);
        $locks->lock($position, $request->user(), 'manual');

        return back()->with('flash', ['message' => __('positions.locked_successfully'), 'type' => 'success']);
    }

    private function establishmentOf(Position $position): PositionEstablishment
    {
        $establishment = PositionEstablishment::query()
            ->where('position_id', $position->id)
            ->where('organization_id', $position->organization_id)
            ->whereIn('status', [EstablishmentStatus::Draft->value, EstablishmentStatus::Approved->value])
            ->first();

        return $establishment ?? PositionEstablishment::create([
            'establishment_number' => app(GenerateCodeAction::class)->execute(CodeRuleEntityType::PositionEstablishment, [], null, null, 'establishment_number'),
            'organization_id' => $position->organization_id,
            'organization_unit_id' => $position->organization_unit_id,
            'position_id' => $position->id,
            'approved_slots' => 1,
            'effective_from' => now()->toDateString(),
            'status' => EstablishmentStatus::Draft->value,
        ]);
    }

    public function restore(Request $request, string $position, RestorePositionAction $action): RedirectResponse
    {
        $position = Position::query()->withTrashed()->findOrFail($position);

        $this->authorize('restore', $position);

        $action->execute($position, $request->user(), $request);

        return back()->with('flash', ['message' => __('recycle-bin.restored_successfully'), 'type' => 'success']);
    }
}
