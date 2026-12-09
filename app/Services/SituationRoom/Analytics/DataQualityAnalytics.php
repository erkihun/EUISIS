<?php

declare(strict_types=1);

namespace App\Services\SituationRoom\Analytics;

use App\Services\SituationRoom\SituationContext;
use App\Services\SituationRoom\SituationLabel;
use App\Services\SituationRoom\SituationPanel;
use App\Services\SituationRoom\SituationPermissions;
use App\Services\SituationRoom\SituationScopeResolver;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Data Quality: how far the numbers elsewhere in the room can be trusted.
 * Each check is a count of records in scope that are missing or
 * contradictory, against the base it is drawn from. Nothing is corrected
 * here; each check names the module where it is fixed.
 */
final class DataQualityAnalytics extends SituationAnalytics
{
    public function panels(SituationContext $context): array
    {
        return [
            'quality_checks' => fn (): SituationPanel => $this->checks($context),
        ];
    }

    /** @return list<array{check: string, base: string, count: int, of: int, permission: string}> */
    public function results(SituationContext $context): array
    {
        $checks = [];
        $headcount = WorkforceQueries::headcount($context);
        // One current assignment per employee (unique partial index), so a row count is a people count.
        $distinct = fn ($query): int => (int) $query->count();

        if ($context->can(SituationPermissions::WORKFORCE)) {
            foreach (['gender_missing', 'birth_date_missing_or_implausible', 'phone_missing', 'photo_missing', 'employment_type_missing', 'assignment_without_position'] as $check) {
                $checks[] = ['check' => $check, 'count' => $distinct($this->employeeCheck($context, $check)), 'of' => $headcount];
            }
            $checks[] = ['check' => 'multiple_current_assignments', 'count' => (int) DB::query()->fromSub(
                WorkforceQueries::assignments($context)->selectRaw('ea.employee_id')->groupBy('ea.employee_id')->havingRaw('COUNT(*) > 1'), 'm')->count(), 'of' => $headcount];

            $capacity = WorkforceQueries::capacityByOrganization($context);
            $positions = array_sum(array_column($capacity, 'positions'));
            $checks[] = ['check' => 'positions_over_capacity', 'count' => array_sum(array_map(fn (array $r): int => $r['over'] > 0 ? 1 : 0, $capacity)), 'of' => count($capacity)];
            $checks[] = ['check' => 'positions_without_establishment', 'count' => $this->positionsWithoutEstablishmentQuery($context)->count(), 'of' => $positions];
        }

        if ($context->can(SituationPermissions::PUBLIC_VOICE)) {
            $checks[] = ['check' => 'tip_offs_unclassified_legacy', 'count' => $this->unclassifiedTipOffs($context)->count(), 'of' => $this->tipOffs($context)->count()];
        }

        [$organizations, $notInHierarchy] = $this->organizationsNotInHierarchy($context);
        $checks[] = ['check' => 'organizations_not_in_hierarchy', 'count' => $notInHierarchy->count(), 'of' => $organizations->count()];

        return $checks;
    }

    /**
     * The records behind one check, a page at a time: the same query the
     * count is taken from, so the list and the number always agree. Null
     * for a check that does not exist or that the viewer cannot see.
     *
     * @return array{kind: string, rows: list<array<string, mixed>>, total: int, page: int, per_page: int}|null
     */
    public function detail(SituationContext $context, string $check, int $page = 1, int $perPage = 50): ?array
    {
        $page = max(1, $page);
        $workforce = $context->can(SituationPermissions::WORKFORCE);
        $organizationName = fn (object $r): array => SituationLabel::names($r->organization_en ?? null, $r->organization_am ?? null);

        if (in_array($check, self::EMPLOYEE_CHECKS, true) || $check === 'multiple_current_assignments') {
            if (! $workforce) {
                return null;
            }
            $query = $check === 'multiple_current_assignments'
                ? WorkforceQueries::assignments($context)->whereIn('ea.employee_id', WorkforceQueries::assignments($context)
                    ->selectRaw('ea.employee_id')->groupBy('ea.employee_id')->havingRaw('COUNT(*) > 1'))
                : $this->employeeCheck($context, $check);
            $query->leftJoin('organizations as o', 'o.id', '=', 'ea.organization_id')
                ->select(['e.id', 'e.employee_number', 'e.full_name', 'e.name_en', 'e.gender', 'e.date_of_birth', 'o.name_en as organization_en', 'o.name_am as organization_am'])
                ->orderBy('e.full_name')->orderBy('e.id');

            return $this->page('employees', $query, $page, $perPage, fn (object $r): array => [
                'name' => SituationLabel::names($r->name_en ?: $r->full_name, $r->full_name ?: $r->name_en),
                'employee_number' => $r->employee_number,
                'organization' => $organizationName($r),
                'recorded' => match ($check) {
                    'gender_missing' => $r->gender,
                    'birth_date_missing_or_implausible' => $r->date_of_birth === null ? null : substr((string) $r->date_of_birth, 0, 10),
                    default => null,
                },
                'href' => route('employees.show', $r->id),
            ]);
        }

        if ($check === 'positions_without_establishment') {
            if (! $workforce) {
                return null;
            }
            $query = $this->positionsWithoutEstablishmentQuery($context)
                ->leftJoin('organizations as o', 'o.id', '=', 'p.organization_id')
                ->select(['p.id', 'p.title_en', 'p.title_am', 'p.code', 'o.name_en as organization_en', 'o.name_am as organization_am'])
                ->orderBy('o.name_am')->orderBy('p.title_am')->orderBy('p.id');

            return $this->page('positions', $query, $page, $perPage, fn (object $r): array => [
                'name' => SituationLabel::names($r->title_en ?: $r->title_am, $r->title_am ?: $r->title_en),
                'code' => $r->code,
                'organization' => $organizationName($r),
                'href' => route('positions.show', $r->id),
            ]);
        }

        if ($check === 'positions_over_capacity') {
            if (! $workforce) {
                return null;
            }
            $over = array_filter(WorkforceQueries::capacityByOrganization($context), fn (array $r): bool => $r['over'] > 0);
            $names = DB::table('organizations')->whereIn('id', array_map('strval', array_keys($over)))->get(['id', 'name_en', 'name_am'])->keyBy(fn ($o): string => (string) $o->id);
            $rows = [];
            foreach ($over as $id => $r) {
                $name = $names[(string) $id] ?? null;
                $rows[] = [
                    'name' => SituationLabel::names($name->name_en ?? null, $name->name_am ?? null),
                    'capacity' => $r['capacity'],
                    'occupied' => $r['occupied'],
                    'over' => $r['over'],
                    'href' => route('organizations.show', (string) $id),
                ];
            }
            usort($rows, fn (array $a, array $b): int => $b['over'] <=> $a['over']);

            return ['kind' => 'capacity', 'rows' => array_slice($rows, ($page - 1) * $perPage, $perPage), 'total' => count($rows), 'page' => $page, 'per_page' => $perPage];
        }

        if ($check === 'tip_offs_unclassified_legacy') {
            if (! $context->can(SituationPermissions::PUBLIC_VOICE)) {
                return null;
            }
            $query = $this->unclassifiedTipOffs($context)
                ->leftJoin('organizations as o', 'o.id', '=', 'f.organization_id')
                ->select(['f.id', 'f.reference_number', 'f.created_at', 'o.name_en as organization_en', 'o.name_am as organization_am'])
                ->orderByDesc('f.created_at')->orderBy('f.id');

            return $this->page('tip_offs', $query, $page, $perPage, fn (object $r): array => [
                'reference_number' => $r->reference_number,
                'received_on' => $r->created_at === null ? null : substr((string) $r->created_at, 0, 10),
                'organization' => $organizationName($r),
            ]);
        }

        if ($check === 'organizations_not_in_hierarchy') {
            $query = $this->organizationsNotInHierarchy($context)[1]
                ->select(['o.id', 'o.name_en', 'o.name_am'])->orderBy('o.name_am')->orderBy('o.id');

            return $this->page('organizations', $query, $page, $perPage, fn (object $r): array => [
                'name' => SituationLabel::names($r->name_en, $r->name_am),
                'href' => route('organizations.show', $r->id),
            ]);
        }

        return null;
    }

    /** The checks counted per employee from the current assignments. */
    public const EMPLOYEE_CHECKS = ['gender_missing', 'birth_date_missing_or_implausible', 'phone_missing', 'photo_missing', 'employment_type_missing', 'assignment_without_position'];

    /** Every check, in the order the page lists them. */
    public const CHECKS = [...self::EMPLOYEE_CHECKS, 'multiple_current_assignments', 'positions_over_capacity', 'positions_without_establishment', 'tip_offs_unclassified_legacy', 'organizations_not_in_hierarchy'];

    private function employeeCheck(SituationContext $context, string $check): Builder
    {
        $query = WorkforceQueries::assignments($context);

        switch ($check) {
            case 'gender_missing':
                [$gender, $bindings] = WorkforceQueries::genderExpression();

                return $query->whereRaw("{$gender} = 'unknown'", $bindings);
            case 'birth_date_missing_or_implausible':
                [$age, $bindings] = WorkforceQueries::ageBandExpression();

                return $query->whereRaw("{$age} = 'unknown'", $bindings);
            case 'assignment_without_position':
                return $query->whereNull('ea.position_id');
            default:
                $column = ['phone_missing' => 'e.phone', 'photo_missing' => 'e.photo_path', 'employment_type_missing' => 'e.employment_type'][$check];

                return $query->where(fn ($q) => $q->whereNull($column)->orWhere($column, ''));
        }
    }

    private function tipOffs(SituationContext $context): Builder
    {
        $query = DB::table('employee_service_feedback as f')->where('f.status', '!=', 'hidden')->where('f.type', 'suggestion');
        $context->scope->apply($query, 'f.organization_id');

        return $query;
    }

    private function unclassifiedTipOffs(SituationContext $context): Builder
    {
        return $this->tipOffs($context)->whereNull('f.tip_type');
    }

    /** @return array{0: Builder, 1: Builder} every organization in scope, and those outside the published hierarchy */
    private function organizationsNotInHierarchy(SituationContext $context): array
    {
        $versionId = app(SituationScopeResolver::class)->publishedVersionId();
        $organizations = DB::table('organizations as o')->whereNull('o.deleted_at');
        $context->scope->apply($organizations, 'o.id');
        $missing = clone $organizations;
        if ($versionId !== null) {
            $missing->whereNotExists(fn ($q) => $q->selectRaw('1')->from('organization_closure_paths as cp')
                ->whereColumn('cp.descendant_organization_id', 'o.id')->where('cp.hierarchy_version_id', $versionId));
        }

        return [$organizations, $missing];
    }

    /**
     * @param  callable(object): array<string, mixed>  $map
     * @return array{kind: string, rows: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    private function page(string $kind, Builder $query, int $page, int $perPage, callable $map): array
    {
        $total = (clone $query)->reorder()->count();
        $rows = $query->forPage($page, $perPage)->get()->map(fn (object $r): array => $map($r))->all();

        return ['kind' => $kind, 'rows' => array_values($rows), 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    private function checks(SituationContext $context): SituationPanel
    {
        $rows = array_map(fn (array $c): array => [
            'check' => SituationLabel::key("situationRoom.quality.{$c['check']}"),
            'count' => $c['count'],
            'of' => $c['of'],
            'share' => $this->percent($c['count'], $c['of']),
            'state' => $c['count'] === 0 ? SituationLabel::key('situationRoom.quality.state_ok') : SituationLabel::key('situationRoom.quality.state_review'),
            'fix_in' => SituationLabel::key("situationRoom.quality.fix.{$c['check']}"),
            // Each row opens the records behind it, in the same scope and filters.
            'href' => route('situation-room.data-quality', ['check' => $c['check'], ...$context->filters->query()]),
        ], $this->results($context));

        return SituationPanel::table('quality_checks', $this->title('quality_checks'), $this->hint('quality_checks'), 'situationRoom.sources.quality', [
            ['key' => 'check', 'label' => SituationLabel::key('situationRoom.columns.check'), 'type' => 'label'],
            ['key' => 'count', 'label' => SituationLabel::key('situationRoom.columns.records'), 'type' => 'number'],
            ['key' => 'of', 'label' => SituationLabel::key('situationRoom.columns.of'), 'type' => 'number'],
            ['key' => 'share', 'label' => SituationLabel::key('situationRoom.columns.share'), 'type' => 'percent'],
            ['key' => 'state', 'label' => SituationLabel::key('situationRoom.columns.state'), 'type' => 'label'],
            ['key' => 'fix_in', 'label' => SituationLabel::key('situationRoom.columns.fix_in'), 'type' => 'label'],
        ], $rows, span: 3);
    }

    private function positionsWithoutEstablishmentQuery(SituationContext $context): Builder
    {
        $today = now()->toDateString();
        $query = DB::table('positions as p')->whereNull('p.deleted_at')->where('p.is_active', true)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('position_establishments as pe')
                ->whereColumn('pe.position_id', 'p.id')->where('pe.status', 'approved')->whereNull('pe.deleted_at')
                ->whereRaw('DATE(pe.effective_from) <= ?', [$today])
                ->where(fn ($w) => $w->whereNull('pe.effective_to')->orWhereRaw('DATE(pe.effective_to) >= ?', [$today])));
        $context->scope->apply($query, 'p.organization_id');

        return $query;
    }
}
