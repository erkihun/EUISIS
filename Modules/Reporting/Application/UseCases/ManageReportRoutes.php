<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\UseCases;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Modules\Reporting\Application\Data\ActorContext;
use Modules\Reporting\Application\Data\OrganizationSummary;
use Modules\Reporting\Application\Data\UnitSummary;
use Modules\Reporting\Application\Ports\AuditRecorder;
use Modules\Reporting\Application\Ports\OrganizationDirectory;
use Modules\Reporting\Application\Support\ReportingAccessDenied;
use Modules\Reporting\Application\Support\ReportingGuard;
use Modules\Reporting\Application\Support\ReportingSettings;
use Modules\Reporting\Contracts\Data\ReportingRoles;
use Modules\Reporting\Domain\Workflow\WorkflowViolation;
use Modules\Reporting\Infrastructure\Persistence\Models\MonitoringUnit;
use Modules\Reporting\Infrastructure\Persistence\Models\ReportRoute;

/**
 * Report routes.
 *
 * - Between institutions, the route is the institution's reporting line in the
 *   organization structure (the Core's reporting lines). It is read here, not
 *   kept: it decides the receiving institution of the reports an institution
 *   owes when the schedule names none (PublishCycles).
 * - Inside an institution, a work unit's route names the unit its reports pass
 *   through on the way to the institution's report follow-up unit. The people
 *   placed in units further along the path see the reports of the units behind
 *   them (CoreAccessResolver), and the next unit is told when a report is
 *   submitted (NotifyReviewersOnSubmission). One route leaves each unit; saving
 *   another replaces it. A route that leads back to where it started is refused.
 */
final readonly class ManageReportRoutes
{
    public function __construct(
        private OrganizationDirectory $organizations,
        private AuditRecorder $audit,
        private ReportingSettings $settings,
    ) {}

    public function setUnitRoute(ActorContext $actor, string $organizationId, string $fromUnitId, string $toUnitId): ReportRoute
    {
        $this->authorize($actor, $organizationId);
        if ($fromUnitId === $toUnitId) {
            throw new WorkflowViolation('route_to_itself');
        }
        $units = $this->organizations->units($organizationId);
        $from = $units[$fromUnitId] ?? throw new WorkflowViolation('unknown_unit');
        $to = $units[$toUnitId] ?? throw new WorkflowViolation('unknown_unit');
        if ($this->followUpUnitOf($organizationId) === $fromUnitId) {
            throw new WorkflowViolation('route_from_follow_up_unit');
        }
        if (in_array($fromUnitId, ReportRoute::pathFrom($toUnitId), true)) {
            throw new WorkflowViolation('route_loop');
        }

        $before = ReportRoute::query()->where('from_id', $from->id)->value('to_id');
        $route = ReportRoute::query()->updateOrCreate(['from_id' => $from->id], [
            'organization_id' => $organizationId,
            'from_code' => $from->code, 'from_name_en' => $from->nameEn, 'from_name_am' => $from->nameAm,
            'to_id' => $to->id, 'to_code' => $to->code, 'to_name_en' => $to->nameEn, 'to_name_am' => $to->nameAm,
            'created_by' => $actor->userId,
        ]);
        $this->audit->record('settings_changed', $actor, 'reporting.route', $route->id, $organizationId,
            ['before' => ['from' => $from->id, 'to' => $before], 'after' => ['from' => $from->id, 'to' => $to->id]]);

        return $route;
    }

    /**
     * Routes many sending units (or all of them) through one unit. A unit that
     * cannot send there — the unit itself, the follow-up unit, or one whose
     * route would loop — is skipped and counted. With a single unit the reason
     * is reported instead, as setUnitRoute() does; with many, only when none
     * could be saved.
     *
     * @param  list<string>  $fromUnitIds
     * @return array{saved: int, skipped: int}
     */
    public function setUnitRoutes(ActorContext $actor, string $organizationId, array $fromUnitIds, string $toUnitId): array
    {
        $this->authorize($actor, $organizationId);
        $fromUnitIds = array_values(array_unique($fromUnitIds));
        if (count($fromUnitIds) === 1) {
            $this->setUnitRoute($actor, $organizationId, $fromUnitIds[0], $toUnitId);

            return ['saved' => 1, 'skipped' => 0];
        }
        if (! isset($this->organizations->units($organizationId)[$toUnitId])) {
            throw new WorkflowViolation('unknown_unit');
        }
        $saved = 0;
        foreach ($fromUnitIds as $fromUnitId) {
            try {
                $this->setUnitRoute($actor, $organizationId, $fromUnitId, $toUnitId);
                $saved++;
            } catch (WorkflowViolation) {
                // This unit cannot send there; the others still can.
            }
        }
        if ($saved === 0) {
            throw new WorkflowViolation('route_none_saved');
        }

        return ['saved' => $saved, 'skipped' => count($fromUnitIds) - $saved];
    }

    public function remove(ActorContext $actor, string $routeId): void
    {
        $route = ReportRoute::query()->find($routeId);
        if ($route === null) {
            return;
        }
        $this->authorize($actor, $route->organization_id);
        $route->delete();
        $this->audit->record('settings_changed', $actor, 'reporting.route', $route->id, $route->organization_id,
            ['before' => ['from' => $route->from_id, 'to' => $route->to_id], 'after' => null]);
    }

    /**
     * One page of the unit routes of the institutions the actor reaches, each
     * with the whole path the reports take, ending at the follow-up unit.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function unitPage(ActorContext $actor, string $search = '', int $perPage = 20): LengthAwarePaginator
    {
        $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
        $page = $this->reachable($actor)
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereRaw('LOWER(from_name_en) LIKE ?', [$like])->orWhere('from_name_am', ci_like_operator(), $like)->orWhereRaw('LOWER(from_code) LIKE ?', [$like])
                ->orWhereRaw('LOWER(to_name_en) LIKE ?', [$like])->orWhere('to_name_am', ci_like_operator(), $like)->orWhereRaw('LOWER(to_code) LIKE ?', [$like])))
            ->orderBy('from_code')->orderBy('id')->paginate(max(5, min($perPage, 50)));
        $organizations = $this->organizations->findMany($page->getCollection()->pluck('organization_id')->unique()->values()->all());
        $units = [];
        $followUp = [];

        return $page->through(function (ReportRoute $route) use ($organizations, &$units, &$followUp): array {
            $organizationId = $route->organization_id;
            $units[$organizationId] ??= $this->organizations->units($organizationId);
            $followUp[$organizationId] ??= $this->followUpUnitOf($organizationId) ?? '';
            $active = $units[$organizationId];
            $path = ReportRoute::pathFrom($route->from_id);
            // Reports end at the follow-up unit; show it as the last stop when the routes stop short of it.
            if ($followUp[$organizationId] !== '' && end($path) !== $followUp[$organizationId]) {
                $path[] = $followUp[$organizationId];
            }

            return [
                'id' => $route->id,
                'organization' => self::organizationRef($organizations[$organizationId] ?? null, $organizationId),
                'from' => ['id' => $route->from_id, 'code' => $route->from_code, 'name_en' => $route->from_name_en, 'name_am' => $route->from_name_am],
                'to' => ['id' => $route->to_id, 'code' => $route->to_code, 'name_en' => $route->to_name_en, 'name_am' => $route->to_name_am],
                'from_active' => isset($active[$route->from_id]),
                'to_active' => isset($active[$route->to_id]),
                'has_follow_up_unit' => $followUp[$organizationId] !== '',
                'path' => array_map(fn (string $id): array => [
                    ...(isset($active[$id]) ? self::unitRef($active[$id]) : ['id' => $id, 'code' => null, 'name_en' => null, 'name_am' => null]),
                    'follow_up' => $id === $followUp[$organizationId],
                ], $path),
                'set_at' => $route->updated_at?->toIso8601String(),
            ];
        });
    }

    /**
     * The institutions the actor reaches, each with every line registered for
     * it on the /reporting-lines page (inside the institution, ended and
     * inactive lines too), the line that carries its reports marked, and the
     * whole way up. Read only: the lines are kept on that page.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function institutionPage(ActorContext $actor, string $search = '', int $page = 1, int $perPage = 20): LengthAwarePaginator
    {
        $perPage = max(5, min($perPage, 50));
        if ($search === '') {
            $result = $this->organizations->page($actor, max(1, $page), $perPage);
            [$items, $total] = [$result['items'], $result['total']];
        } else {
            $items = $this->organizations->search($actor, $search, $perPage);
            [$total, $page] = [count($items), 1];
        }

        // Follow every line upward, a level at a time for the whole page.
        $chains = [];
        $first = [];
        $frontier = [];
        foreach ($items as $institution) {
            $chains[$institution->id] = [];
            $frontier[$institution->id] = $institution->id;
        }
        for ($hop = 0; $frontier !== [] && $hop < ReportRoute::MAX_HOPS; $hop++) {
            $next = $this->organizations->reportingLines(array_values(array_unique($frontier)));
            if ($hop === 0) {
                $first = $next;
            }
            $advanced = [];
            foreach ($frontier as $start => $current) {
                $target = $next[$current]['to'] ?? null;
                if ($target !== null && $target !== $start && ! in_array($target, $chains[$start], true)) {
                    $chains[$start][] = $target;
                    $advanced[$start] = $target;
                }
            }
            $frontier = $advanced;
        }
        // Every line registered for these institutions, the one that carries the reports marked.
        $registered = $this->organizations->registeredLines(array_map(fn (OrganizationSummary $institution): string => $institution->id, $items));
        $targetInstitutions = [];
        foreach ($registered as $lines) {
            foreach ($lines as $line) {
                if ($line['target']['organization_id'] !== null) {
                    $targetInstitutions[] = $line['target']['organization_id'];
                }
            }
        }
        $names = $this->organizations->findMany(array_values(array_unique(array_merge($targetInstitutions, ...array_values($chains)))));
        $lineRows = fn (string $institutionId): array => array_map(fn (array $line): array => [
            ...$line,
            'institution' => $line['target']['organization_id'] === null ? null : self::organizationRef($names[$line['target']['organization_id']] ?? null, $line['target']['organization_id']),
            'inside' => $line['target']['organization_id'] === $institutionId,
            'carries' => ($first[$institutionId]['id'] ?? null) === $line['id'],
        ], $registered[$institutionId] ?? []);

        $rows = array_map(fn (OrganizationSummary $institution): array => [
            'id' => $institution->id,
            'from' => $institution->toArray(),
            'to' => $chains[$institution->id] === [] ? null : self::organizationRef($names[$chains[$institution->id][0]] ?? null, $chains[$institution->id][0]),
            'line' => isset($first[$institution->id]) ? [
                'via' => $first[$institution->id]['via'],
                'type' => $first[$institution->id]['type'],
                'type_label' => $first[$institution->id]['type_label'],
                // The office or unit the line points at, when it is not the institution itself.
                'target' => $first[$institution->id]['target']['is_institution'] ? null : $first[$institution->id]['target'],
            ] : null,
            'path' => array_map(fn (string $id): array => self::organizationRef($names[$id] ?? null, $id), $chains[$institution->id]),
            'lines' => $lineRows($institution->id),
        ], $items);

        return new Paginator($rows, $total, $perPage, $page, ['path' => Paginator::resolveCurrentPath()]);
    }

    /** @return array{unit_routes: int, institutions: int} */
    public function summary(ActorContext $actor): array
    {
        return [
            'unit_routes' => $this->reachable($actor)->count(),
            'institutions' => $this->organizations->page($actor, 1, 1)['total'],
        ];
    }

    private function followUpUnitOf(string $organizationId): ?string
    {
        $id = MonitoringUnit::query()->where('organization_id', $organizationId)->value('organization_unit_id');

        return $id === null ? null : (string) $id;
    }

    /** @return array<string, mixed> */
    private static function organizationRef(?OrganizationSummary $organization, string $id): array
    {
        return $organization?->toArray() ?? ['id' => $id, 'code' => '?', 'name_en' => null, 'name_am' => null];
    }

    /** @return array{id: string, code: ?string, name_en: ?string, name_am: ?string} */
    private static function unitRef(UnitSummary $unit): array
    {
        return ['id' => $unit->id, 'code' => $unit->code, 'name_en' => $unit->nameEn, 'name_am' => $unit->nameAm];
    }

    /** @return Builder<ReportRoute> */
    private function reachable(ActorContext $actor): Builder
    {
        return ReportRoute::query()->when(! $actor->unrestricted, fn (Builder $q) => $q->whereIn('organization_id', $actor->organizationIds));
    }

    private function authorize(ActorContext $actor, string $organizationId): void
    {
        ReportingGuard::require($actor, ReportingRoles::MANAGE_SETTINGS);
        $this->settings->assertWritable();
        if (! $actor->reaches($organizationId)) {
            throw new ReportingAccessDenied(ReportingRoles::MANAGE_SETTINGS);
        }
    }
}
