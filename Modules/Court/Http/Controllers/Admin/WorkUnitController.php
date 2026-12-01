<?php

declare(strict_types=1);

namespace Modules\Court\Http\Controllers\Admin;

use App\Enums\AssignmentStatus;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\OrganizationUnit;
use App\Models\User as PlatformUser;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Court\Application\Services\WorkUnit\CourtWorkUnitPlacement;
use Modules\Court\Application\Services\WorkUnit\CourtWorkUnitService;
use Modules\Court\Domain\Models\CourtWorkUnit;
use Modules\Court\Domain\Models\CourtWorkUnitMember;
use Modules\Court\Http\Controllers\Controller;

/**
 * The court's work unit (ADR 0049): the organization unit that is the court is
 * chosen here, and the employees placed in it are assigned their court
 * responsibility. Every route asks for `court.work-unit.manage`.
 */
class WorkUnitController extends Controller
{
    public function __construct(
        private readonly CourtWorkUnitService $workUnits,
        private readonly CourtWorkUnitPlacement $placement,
        private readonly OrganizationScopeService $scope,
    ) {}

    public function index(Request $request): Response
    {
        $account = $this->account($request);
        $designation = $this->workUnits->current();
        if ($designation?->isActive()) {
            // Staff who were transferred out or left the service are no longer the court's.
            $this->workUnits->endAssignmentsOfThoseWhoLeft($designation);
        }
        $designation?->load(['organization:id,name_en,name_am', 'organizationUnit:id,name_en,name_am']);

        // The staff are listed in the order of the court's structure: bench, bench services, information.
        $order = array_flip(CourtWorkUnitMember::responsibilities());
        $members = $designation === null ? collect() : $designation->members()->where('status', 'active')
            ->with(['employee.currentAssignment.organizationUnit:id,name_en,name_am', 'employee.currentAssignment.position:id,title_en,title_am'])
            ->get()
            ->sortBy(fn (CourtWorkUnitMember $m) => [$order[$m->responsibility] ?? 99, (string) $m->employee?->full_name])
            ->values();
        $withAccount = PlatformUser::query()->whereIn('employee_id', $members->pluck('employee_id'))->pluck('employee_id')->flip();

        $ended = $designation === null ? collect() : $designation->members()->where('status', 'ended')
            ->with('employee:id,full_name,name_en,employee_number')->latest('updated_at')->limit(10)->get();

        $organizations = $this->scope->applyOrganizationScope(Organization::query(), $account, 'id')
            ->where('status', 'active')->orderBy('name_en')->limit(2000)->get(['id', 'name_en', 'name_am']);

        return Inertia::render('Court/WorkUnit/Index', [
            'work_unit' => $designation === null ? null : [
                'id' => $designation->getKey(),
                'status' => $designation->status,
                'organization' => $designation->organization?->only(['id', 'name_en', 'name_am']),
                'unit' => $designation->organizationUnit?->only(['id', 'name_en', 'name_am']),
                'staff_in_unit' => $this->staffOfUnit((string) $designation->organization_unit_id)->count(),
                'problems' => array_map(fn (string $key): string => __($key), $this->workUnits->problems($designation)),
            ],
            'members' => $members->map(fn (CourtWorkUnitMember $m): array => [
                'id' => $m->getKey(),
                'responsibility' => $m->responsibility,
                'effective_from' => $m->effective_from?->toDateString(),
                'employee' => $this->employeeRef($m->employee),
                'has_account' => $withAccount->has($m->employee_id),
                'is_self' => $account->employee_id !== null && (string) $account->employee_id === (string) $m->employee_id,
            ])->all(),
            'ended' => $ended->map(fn (CourtWorkUnitMember $m): array => [
                'id' => $m->getKey(),
                'responsibility' => $m->responsibility,
                'effective_from' => $m->effective_from?->toDateString(),
                'effective_to' => $m->effective_to?->toDateString(),
                'end_reason' => $m->end_reason,
                'employee' => $m->employee === null ? null : ['name' => $m->employee->full_name, 'name_en' => $m->employee->name_en ?: $m->employee->full_name, 'employee_number' => $m->employee->employee_number],
            ])->all(),
            'options' => [
                'organizations' => $organizations,
                'responsibilities' => CourtWorkUnitMember::responsibilities(),
                // The positions by the part of the court's structure they belong to.
                'position_groups' => collect(CourtWorkUnitMember::POSITIONS)
                    ->map(fn (array $position, string $key): array => ['key' => $key, 'group' => $position['group']])
                    ->groupBy('group')->map(fn ($rows) => $rows->pluck('key')->all())->all(),
            ],
            'can' => [
                // Choosing or moving the court's work unit is for an account whose scope covers an institution.
                'designate' => $account->hasRole('Super Admin') || $organizations->isNotEmpty(),
            ],
        ]);
    }

    /** The active work units of an institution, for choosing the court's. */
    public function units(Request $request): JsonResponse
    {
        $data = $request->validate(['organization_id' => ['required', 'uuid']]);
        abort_unless($this->workUnits->canDesignateIn($this->account($request), $data['organization_id']), 403);

        $units = OrganizationUnit::query()->where('organization_id', $data['organization_id'])->where('status', 'active')
            ->with('parent:id,name_en,name_am')->orderBy('name_en')->limit(3000)->get(['id', 'name_en', 'name_am', 'parent_unit_id']);

        return response()->json($units->map(fn (OrganizationUnit $u): array => [
            'id' => $u->getKey(), 'name_en' => $u->name_en, 'name_am' => $u->name_am,
            'parent_en' => $u->parent?->name_en, 'parent_am' => $u->parent?->name_am,
        ]));
    }

    /** Employees of the court's work unit who hold no court responsibility yet. */
    public function candidates(Request $request): JsonResponse
    {
        $designation = $this->workUnits->current();
        if ($designation === null || ! $designation->isActive()) {
            return response()->json([]);
        }

        $employees = $this->staffOfUnit((string) $designation->organization_unit_id)
            ->whereNotIn('id', $designation->members()->where('status', 'active')->select('employee_id'))
            ->with(['currentAssignment.organizationUnit:id,name_en,name_am', 'currentAssignment.position:id,title_en,title_am'])
            ->orderBy('full_name')->limit(1000)
            ->get(['id', 'full_name', 'name_en', 'employee_number', 'current_assignment_id']);

        return response()->json($employees->map(fn (Employee $e): ?array => $this->employeeRef($e))->all());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'uuid', 'exists:organizations,id'],
            'organization_unit_id' => ['required', 'uuid', Rule::exists('organization_units', 'id')->where('organization_id', $request->input('organization_id'))],
        ]);
        $this->workUnits->designate($this->account($request), $data['organization_unit_id']);

        return redirect()->route('court.work-unit.index')->with('success', __('court::work_unit.flash.designated'));
    }

    public function update(Request $request, CourtWorkUnit $workUnit): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        abort_unless($this->workUnits->canDesignateIn($this->account($request), (string) $workUnit->organization_id), 403);
        $this->workUnits->setStatus($workUnit, $data['status']);

        return redirect()->route('court.work-unit.index')->with('success', __($data['status'] === 'active' ? 'court::work_unit.flash.reactivated' : 'court::work_unit.flash.set_aside'));
    }

    public function storeMember(Request $request, CourtWorkUnit $workUnit): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'uuid', 'exists:employees,id'],
            'responsibility' => ['required', Rule::in(CourtWorkUnitMember::responsibilities())],
            'effective_from' => ['nullable', 'date'],
        ]);
        $this->workUnits->assign($workUnit, $this->account($request), $data);

        return redirect()->route('court.work-unit.index')->with('success', __('court::work_unit.flash.assigned'));
    }

    public function updateMember(Request $request, CourtWorkUnitMember $workUnitMember): RedirectResponse
    {
        $data = $request->validate(['responsibility' => ['required', Rule::in(CourtWorkUnitMember::responsibilities())]]);
        $this->workUnits->changeResponsibility($workUnitMember, $this->account($request), $data['responsibility']);

        return redirect()->route('court.work-unit.index')->with('success', __('court::work_unit.flash.responsibility_changed'));
    }

    public function endMember(Request $request, CourtWorkUnitMember $workUnitMember): RedirectResponse
    {
        $this->workUnits->end($workUnitMember, $this->account($request));

        return redirect()->route('court.work-unit.index')->with('success', __('court::work_unit.flash.ended'));
    }

    /** The signed-in platform account (the court guard holds its court record). */
    private function account(Request $request): PlatformUser
    {
        return $request->user()->platformAccount();
    }

    /** Active employees whose current assignment is in the unit or a unit beneath it. */
    private function staffOfUnit(string $unitId)
    {
        $unitIds = $this->placement->unitWithDescendants($unitId);

        return Employee::query()->where('status', 'active')
            ->whereHas('currentAssignment', fn ($a) => $a->where('assignment_status', AssignmentStatus::Active->value)->whereIn('organization_unit_id', $unitIds));
    }

    /** @return array<string, mixed>|null */
    private function employeeRef(?Employee $employee): ?array
    {
        if ($employee === null) {
            return null;
        }
        $assignment = $employee->currentAssignment;

        return [
            'id' => $employee->getKey(),
            'name' => $employee->full_name,
            'name_en' => $employee->name_en ?: $employee->full_name,
            'employee_number' => $employee->employee_number,
            'unit' => $assignment?->organizationUnit?->only(['name_en', 'name_am']),
            'position' => $assignment?->position ? ['name_en' => $assignment->position->title_en, 'name_am' => $assignment->position->title_am] : null,
        ];
    }
}
