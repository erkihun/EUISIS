<?php

declare(strict_types=1);

use App\Enums\AssignmentStatus;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Reporting\Application\Ports\ReportingAccessResolver;
use Modules\Reporting\Application\Queries\ComplianceQuery;
use Modules\Reporting\Application\Support\ReportingAccessDenied;
use Modules\Reporting\Application\Support\ReportingGuard;
use Modules\Reporting\Application\UseCases\ManageMonitoringUnits;
use Modules\Reporting\Application\UseCases\ManageReportRoutes;
use Modules\Reporting\Contracts\Data\ReportingRoles;
use Modules\Reporting\Domain\Workflow\WorkflowViolation;
use Modules\Reporting\Infrastructure\Outbox\DatabaseOutbox;
use Modules\Reporting\Infrastructure\Persistence\Models\Obligation;
use Modules\Reporting\Infrastructure\Persistence\Models\ReportRoute;
use Tests\Support\ReportingScenario;

/*
 * Report routes: an institution sends its reports to the institution its
 * route names (when the schedule names none), and inside an institution a
 * work unit's reports pass through the units on its route on the way to the
 * report follow-up unit. Units further along the path see the report and the
 * next one is told when it is submitted; nobody on the path gains a decision.
 */

beforeEach(function (): void {
    ReportingScenario::clock();
    $this->s = ReportingScenario::build();
    $this->routes = app(ManageReportRoutes::class);
    $this->admin = fn () => $this->s->actor($this->s->admin);
    $this->unit = fn (string $org, string $code, ?string $parent = null): OrganizationUnit => OrganizationUnit::query()->create([
        'organization_id' => $this->s->org[$org]->id, 'unit_type' => 'department', 'code' => $code, 'name_en' => $code.' unit', 'name_am' => $code.' ክፍል',
        'status' => 'active', 'parent_unit_id' => $parent,
    ]);
    // A user with Reporting permissions and no organization scope at all, placed in a unit through HR.
    $this->placed = function (OrganizationUnit $unit, array $permissions): User {
        $user = $this->s->user($permissions);
        $employee = Employee::query()->create(['employee_number' => 'RPT-'.Str::upper(Str::random(6)), 'first_name' => 'Unit', 'last_name' => 'Staff', 'full_name' => 'Unit Staff', 'status' => EmployeeStatus::Active->value]);
        $assignment = EmployeeAssignment::query()->create([
            'employee_id' => $employee->id, 'organization_id' => $unit->organization_id, 'organization_unit_id' => $unit->id, 'is_current' => true,
            'assignment_status' => AssignmentStatus::Active->value, 'effective_from' => now()->subYear()->toDateString(),
        ]);
        $employee->forceFill(['current_assignment_id' => $assignment->id])->save();
        $user->forceFill(['employee_id' => $employee->id])->save();

        return $user;
    };
    $this->context = fn (User $user) => app(ReportingAccessResolver::class)->contextFor((int) $user->id);
    // A line as the /reporting-lines page keeps it: from a work unit of $child to the institution $parent.
    $this->line = function (string $child, string $parent, string $type = 'reports_to', bool $primary = true, array $extra = []): void {
        $source = OrganizationUnit::query()->firstOrCreate(['organization_id' => $this->s->org[$child]->id, 'code' => $child.'-HEAD'], ['unit_type' => 'department', 'name_en' => $child.' head office', 'name_am' => $child.' ጽሕፈት ቤት', 'status' => 'active']);
        DB::table('organization_unit_relationships')->insert([
            'id' => (string) Str::uuid(), 'source_unit_id' => $source->id, 'target_type' => 'organization', 'target_id' => $this->s->org[$parent]->id,
            'relationship_type' => $type, 'is_primary' => $primary, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(), ...$extra,
        ]);
    };
});

it('sends an institution\'s reports along its reporting line when the schedule names no receiver', function (): void {
    $this->s->configure([], ['receiving_organization_id' => null]);
    ($this->line)('A', 'B');

    $cycle = $this->s->publish();
    $a = $this->s->obligation($cycle, 'A');
    $b = $this->s->obligation($cycle, 'B');

    // A follows its route; B has none and keeps the report type's receiver.
    expect($a->receiving_organization_id)->toBe($this->s->org['B']->id)
        ->and($a->receiving_name_en)->toBe('Health Bureau')
        ->and($b->receiving_organization_id)->toBe($this->s->org['HQ']->id)
        ->and($b->receiving_name_en)->toBe('Public Service Bureau')
        // The receiving side of A's report is now B.
        ->and(ReportingGuard::onReceivingSide($this->s->actor($this->s->reviewer('B')), $a))->toBeTrue()
        ->and(ReportingGuard::onReceivingSide($this->s->actor($this->s->reviewer('HQ')), $a))->toBeFalse();
});

it('keeps the receiver a schedule names itself', function (): void {
    $this->s->configure();
    ($this->line)('A', 'B');

    expect($this->s->obligation($this->s->publish(), 'A')->receiving_organization_id)->toBe($this->s->org['HQ']->id);
});

it('shows each institution with the reporting line that carries its reports and the whole way up, read only', function (): void {
    ($this->line)('A', 'B');
    ($this->line)('B', 'HQ', 'oversight');
    // Lines that do not carry reports: a geographic one, one that has ended, one not yet in force.
    ($this->line)('C', 'HQ', 'geographically_under');
    ($this->line)('X', 'HQ', 'reports_to', true, ['effective_to' => now()->subDay()->toDateString()]);
    ($this->line)('X', 'B', 'reports_to', true, ['effective_from' => now()->addMonth()->toDateString()]);

    $rows = collect($this->routes->institutionPage(($this->admin)())->items())->keyBy(fn (array $row): string => $row['from']['code']);

    expect(array_column($rows['RPT-A']['path'], 'code'))->toBe(['RPT-B', 'RPT-HQ'])
        ->and($rows['RPT-A']['to']['code'])->toBe('RPT-B')
        ->and($rows['RPT-A']['line']['via']['code'])->toBe('A-HEAD')
        ->and($rows['RPT-A']['line']['type'])->toBe('reports_to')
        ->and($rows['RPT-B']['line']['type'])->toBe('oversight')
        ->and($rows['RPT-C']['to'])->toBeNull()
        ->and($rows['RPT-X']['to'])->toBeNull()
        ->and($rows['RPT-HQ']['path'])->toBe([]);
});

it('lists every line registered on the reporting-lines page and marks the one the reports follow', function (): void {
    ($this->line)('A', 'B');
    ($this->line)('A', 'A', 'oversight');
    ($this->line)('A', 'HQ', 'geographically_under', false);
    ($this->line)('A', 'C', 'reports_to', false, ['status' => 'inactive', 'effective_to' => now()->subDay()->toDateString()]);
    ($this->line)('C', 'C', 'structural_parent');

    $rows = collect($this->routes->institutionPage(($this->admin)())->items())->keyBy(fn (array $row): string => $row['from']['code']);
    $a = collect($rows['RPT-A']['lines']);

    expect($a)->toHaveCount(4)
        ->and($a->where('carries', true)->pluck('institution.code')->all())->toBe(['RPT-B'])
        ->and($a->where('inside', true)->pluck('type')->all())->toBe(['oversight'])
        ->and($a->firstWhere('type', 'geographically_under')['institution']['code'])->toBe('RPT-HQ')
        ->and($a->firstWhere('status', 'inactive')['to'])->toBe(now()->subDay()->toDateString())
        // A line only inside the institution is listed, but carries nothing out of it.
        ->and($rows['RPT-C']['lines'])->toHaveCount(1)
        ->and($rows['RPT-C']['lines'][0]['inside'])->toBeTrue()
        ->and($rows['RPT-C']['to'])->toBeNull()
        ->and($rows['RPT-B']['lines'])->toBe([]);
});

it('prefers a primary line, then the more direct kind, and ignores lines inside one institution', function (): void {
    ($this->line)('A', 'C', 'oversight', false);
    ($this->line)('A', 'B', 'budget_reporting');
    ($this->line)('A', 'A', 'reports_to');
    $directory = app(\Modules\Reporting\Application\Ports\OrganizationDirectory::class);

    expect($directory->reportingLines([$this->s->org['A']->id])[$this->s->org['A']->id]['to'])->toBe($this->s->org['B']->id);

    ($this->line)('A', 'HQ', 'reports_to');
    expect($directory->reportingLines([$this->s->org['A']->id])[$this->s->org['A']->id]['to'])->toBe($this->s->org['HQ']->id);
});

it('lets only an administrator who reaches the institution set a unit route', function (): void {
    $team = ($this->unit)('A', 'A-TEAM');
    $directorate = ($this->unit)('A', 'A-DIR');
    $localAdmin = $this->s->actor($this->s->user([ReportingRoles::MANAGE_SETTINGS], ['C']));

    expect(fn () => $this->routes->setUnitRoute($this->s->actor($this->s->reviewer('A')), $this->s->org['A']->id, $team->id, $directorate->id))->toThrow(ReportingAccessDenied::class)
        ->and(fn () => $this->routes->setUnitRoute($localAdmin, $this->s->org['A']->id, $team->id, $directorate->id))->toThrow(ReportingAccessDenied::class)
        ->and(fn () => $this->routes->setUnitRoute(($this->admin)(), $this->s->org['A']->id, $team->id, $team->id))->toThrow(WorkflowViolation::class, 'route_to_itself');

    // One route leaves a unit: setting another replaces it.
    $this->routes->setUnitRoute(($this->admin)(), $this->s->org['A']->id, $team->id, $directorate->id);
    $this->routes->setUnitRoute(($this->admin)(), $this->s->org['A']->id, $team->id, ($this->unit)('A', 'A-DEP')->id);
    expect(ReportRoute::query()->where('from_id', $team->id)->pluck('to_code')->all())->toBe(['A-DEP']);
});

it('checks unit routes against the institution\'s units and its follow-up unit', function (): void {
    $followUp = ($this->unit)('A', 'A-MON');
    $team = ($this->unit)('A', 'A-TEAM');
    $directorate = ($this->unit)('A', 'A-DIR');
    app(ManageMonitoringUnits::class)->designate(($this->admin)(), $this->s->org['A']->id, $followUp->id);
    $org = $this->s->org['A']->id;

    $this->routes->setUnitRoute(($this->admin)(), $org, $team->id, $directorate->id);
    $this->routes->setUnitRoute(($this->admin)(), $org, $directorate->id, $followUp->id);

    expect(fn () => $this->routes->setUnitRoute(($this->admin)(), $org, $followUp->id, $team->id))->toThrow(WorkflowViolation::class, 'route_from_follow_up_unit')
        ->and(fn () => $this->routes->setUnitRoute(($this->admin)(), $org, $directorate->id, $team->id))->toThrow(WorkflowViolation::class, 'route_loop')
        ->and(fn () => $this->routes->setUnitRoute(($this->admin)(), $org, $team->id, ($this->unit)('B', 'B-DIR')->id))->toThrow(WorkflowViolation::class, 'unknown_unit');

    $row = collect($this->routes->unitPage(($this->admin)(), 'A-TEAM')->items())->first();
    expect(array_column($row['path'], 'code'))->toBe(['A-DIR', 'A-MON'])
        ->and(array_column($row['path'], 'follow_up'))->toBe([false, true]);
});

it('lets the units further along a unit route see its report, and tells the next one when it is submitted', function (): void {
    $this->s->configure();
    $cycle = $this->s->publish();
    $team = ($this->unit)('A', 'A-TEAM');
    $directorate = ($this->unit)('A', 'A-DIR');
    $deputy = ($this->unit)('A', 'A-DEP');
    $other = ($this->unit)('A', 'A-OTHER');
    $obligation = $this->s->obligation($cycle, 'A');
    $obligation->forceFill(['organization_unit_id' => $team->id, 'subject_key' => "unit:{$team->id}", 'unit_code' => 'A-TEAM'])->save();
    $this->routes->setUnitRoute(($this->admin)(), $this->s->org['A']->id, $team->id, $directorate->id);
    $this->routes->setUnitRoute(($this->admin)(), $this->s->org['A']->id, $directorate->id, $deputy->id);

    $atDirectorate = ($this->placed)($directorate, [ReportingRoles::VIEW]);
    $atDeputy = ($this->placed)($deputy, [ReportingRoles::VIEW]);
    $elsewhere = ($this->placed)($other, [ReportingRoles::VIEW]);
    $seen = fn (User $user): int => app(ComplianceQuery::class)->register(($this->context)($user), [])->total();

    expect(($this->context)($atDirectorate)->routedUnitIds)->toBe([$team->id])
        ->and(($this->context)($atDeputy)->routedUnitIds)->toEqualCanonicalizing([$directorate->id, $team->id])
        ->and(($this->context)($elsewhere)->routedUnitIds)->toBe([])
        ->and($seen($atDirectorate))->toBe(1)
        ->and($seen($atDeputy))->toBe(1)
        ->and(ReportingGuard::canView(($this->context)($atDirectorate), $obligation->fresh()))->toBeTrue()
        // Seeing is all a unit on the path gets: the decision stays with the receiving institution.
        ->and(ReportingGuard::onReceivingSide(($this->context)($atDirectorate), $obligation->fresh()))->toBeFalse();

    $this->s->writeAndSubmit(Obligation::query()->findOrFail($obligation->id), $this->s->officer('A'));
    app(DatabaseOutbox::class)->relay();

    expect($atDirectorate->notifications()->count())->toBe(1)
        ->and($atDeputy->notifications()->count())->toBe(0)
        ->and($elsewhere->notifications()->count())->toBe(0);
});

it('routes many or all units through one unit at once, leaving out those that cannot send there', function (): void {
    $followUp = ($this->unit)('A', 'A-MON');
    $directorate = ($this->unit)('A', 'A-DIR');
    $deputy = ($this->unit)('A', 'A-DEP');
    foreach (['A-T1', 'A-T2', 'A-T3'] as $code) {
        ($this->unit)('A', $code);
    }
    app(ManageMonitoringUnits::class)->designate(($this->admin)(), $this->s->org['A']->id, $followUp->id);
    $org = $this->s->org['A']->id;
    // The deputy office already sends through the directorate, so routing the directorate to it would loop.
    $this->routes->setUnitRoute(($this->admin)(), $org, $deputy->id, $directorate->id);

    // "Choose all": every unit of the institution, the target and the follow-up unit included.
    $all = array_keys(app(\Modules\Reporting\Application\Ports\OrganizationDirectory::class)->units($org));
    $this->actingAs($this->s->admin)->post(route('reporting.routes.store'), ['organization_id' => $org, 'from_unit_ids' => $all, 'to_unit_id' => $deputy->id])
        ->assertRedirect()->assertSessionHas('success');

    expect(ReportRoute::query()->where('to_id', $deputy->id)->pluck('from_code')->sort()->values()->all())->toBe(['A-T1', 'A-T2', 'A-T3'])
        // Left as they were: the target itself, the follow-up unit, and the directorate (it would loop).
        ->and(ReportRoute::query()->whereIn('from_id', [$followUp->id, $directorate->id])->count())->toBe(0)
        ->and(ReportRoute::query()->where('from_id', $deputy->id)->value('to_id'))->toBe($directorate->id);

    // When none of the chosen units can send there, nothing is saved and the reason is given.
    expect(fn () => $this->routes->setUnitRoutes(($this->admin)(), $org, [$followUp->id, $directorate->id], $deputy->id))
        ->toThrow(WorkflowViolation::class, 'route_none_saved');
});

it('sets, lists and removes routes on its own page', function (): void {
    $team = ($this->unit)('A', 'A-TEAM');
    $directorate = ($this->unit)('A', 'A-DIR');

    ($this->line)('A', 'HQ');
    $this->actingAs($this->s->admin)->post(route('reporting.routes.store'), ['organization_id' => $this->s->org['A']->id, 'from_unit_ids' => [$team->id], 'to_unit_id' => $directorate->id])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($this->s->admin)->get(route('reporting.routes.index', ['search' => 'Trade']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/reporting/ReportRoutes', false)
            ->where('filters.kind', 'organization')->where('summary.unit_routes', 1)
            ->where('routes.data.0.from.code', 'RPT-A')->where('routes.data.0.to.code', 'RPT-HQ')->where('can.manage', true));
    $this->actingAs($this->s->admin)->get(route('reporting.routes.index', ['kind' => 'unit']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('routes.data.0.from.code', 'A-TEAM')->where('routes.data.0.to.code', 'A-DIR')
            ->where('routes.data.0.organization.code', 'RPT-A')->where('routes.data.0.has_follow_up_unit', false));

    // A reviewer may not change routes.
    $this->actingAs($this->s->reviewer('A'))->post(route('reporting.routes.store'), ['organization_id' => $this->s->org['A']->id, 'from_unit_ids' => [$directorate->id], 'to_unit_id' => $team->id])->assertForbidden();

    $id = ReportRoute::query()->value('id');
    $this->actingAs($this->s->admin)->delete(route('reporting.routes.destroy', $id))->assertRedirect();
    expect(ReportRoute::query()->count())->toBe(0);
});
