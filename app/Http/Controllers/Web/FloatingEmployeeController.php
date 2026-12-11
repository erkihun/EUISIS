<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\AssignmentStatus;
use App\Enums\EmployeeStatus;
use App\Enums\FloatingReason;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeFloatingPeriod;
use App\Models\Organization;
use App\Models\OrganizationUnit;
use App\Models\Position;
use App\Models\User;
use App\Services\Employees\EmployeeGradeResolver;
use App\Services\Floating\FloatingEmployeeService;
use App\Services\OrganizationScope\OrganizationScopeService;
use App\Services\Positions\PositionCapacityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Floating employees (ADR 0071): the list, making employees floating after a
 * structure change, and placing a floating employee on a vacant position.
 */
class FloatingEmployeeController extends Controller
{
    private const VIEW = 'employees.viewFloating';

    private const MANAGE = 'employees.float';

    public function __construct(
        private readonly OrganizationScopeService $scope,
        private readonly FloatingEmployeeService $floating,
        private readonly EmployeeGradeResolver $grades,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can(self::VIEW), 403);

        $organizationId = $this->uuid($request, 'organization_id');
        $search = trim((string) $request->query('search', ''));
        $show = $request->query('show') === 'ended' ? 'ended' : 'open';

        $query = EmployeeFloatingPeriod::query()
            ->with([
                'employee:id,employee_number,full_name,name_en,metadata,current_assignment_id',
                'organization:id,name_en,name_am',
                'hostUnit:id,name_en,name_am',
                'fromPosition:id,job_position_code,title_en,title_am,grade_level',
                'toPosition:id,job_position_code,title_en,title_am,grade_level',
                'toOrganization:id,name_en,name_am',
            ])
            ->when($show === 'open', fn (Builder $q) => $q->open(), fn (Builder $q) => $q->whereNotNull('ended_on'))
            ->when($organizationId !== null, fn (Builder $q) => $q->where('organization_id', $organizationId))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->whereHas('employee', fn (Builder $e) => $e->where(fn (Builder $inner) => $inner
                    ->where('employee_number', ci_like_operator(), $like)
                    ->orWhere('full_name', ci_like_operator(), $like)
                    ->orWhere('name_en', ci_like_operator(), $like)));
            });
        $this->scope->applyOrganizationScope($query, $user);

        $page = $query->orderBy($show === 'open' ? 'started_on' : 'ended_on', $show === 'open' ? 'asc' : 'desc')->paginate(25)->withQueryString();
        $this->grades->prime($page->getCollection()->map(fn (EmployeeFloatingPeriod $p) => $p->employee));
        $today = now()->startOfDay();

        return Inertia::render('FloatingEmployees/Index', [
            'periods' => $page->through(fn (EmployeeFloatingPeriod $period): array => [
                ...$this->periodRow($period),
                'days' => (int) $period->started_on->diffInDays($period->ended_on ?? $today),
                'ended_on' => $period->ended_on?->toDateString(),
                'end_kind' => $period->end_kind,
                'pay_outcome' => $period->pay_outcome,
                'to_position' => $this->positionRow($period->toPosition),
                // Named only when the employee was placed in another institution.
                'to_organization' => $period->to_organization_id !== null && (string) $period->to_organization_id !== (string) $period->organization_id
                    ? $period->toOrganization?->only(['id', 'name_en', 'name_am'])
                    : null,
                'placement_reference' => $period->placement_reference,
            ]),
            'filters' => ['organization_id' => $organizationId, 'search' => $search, 'show' => $show],
            'organizations' => $this->organizationOptions($user),
            'can' => ['manage' => $user->can(self::MANAGE)],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can(self::MANAGE), 403);

        $organizations = $this->organizationOptions($user);
        $organizationId = $this->uuid($request, 'organization_id') ?? (count($organizations) === 1 ? $organizations[0]['id'] : null);
        if ($organizationId !== null && ! $this->scope->canExercisePermission($user, self::MANAGE, $organizationId)) {
            $organizationId = null;
        }
        $unitId = $this->uuid($request, 'unit_id');
        $search = trim((string) $request->query('search', ''));

        $units = $organizationId === null ? [] : OrganizationUnit::query()->where('organization_id', $organizationId)->active()
            ->orderBy('name_en')->get(['id', 'name_en', 'name_am', 'code'])->toArray();

        // People on a position in the chosen institution; a work unit or a search narrows the list.
        $employees = [];
        if ($organizationId !== null && ($unitId !== null || $search !== '')) {
            $employees = Employee::query()
                ->where('employees.status', EmployeeStatus::Active->value)
                ->whereHas('currentAssignment', fn (Builder $a) => $a
                    ->where('organization_id', $organizationId)
                    ->where('assignment_status', AssignmentStatus::Active->value)
                    ->whereNotNull('position_id')
                    ->when($unitId !== null, fn (Builder $q) => $q->where('organization_unit_id', $unitId)))
                ->when($search !== '', function (Builder $q) use ($search): void {
                    $like = '%'.addcslashes($search, '%_\\').'%';
                    $q->where(fn (Builder $inner) => $inner->where('employee_number', ci_like_operator(), $like)
                        ->orWhere('full_name', ci_like_operator(), $like)->orWhere('name_en', ci_like_operator(), $like));
                })
                ->with(['currentAssignment.position:id,job_position_code,title_en,title_am,grade_level', 'currentAssignment.organizationUnit:id,name_en,name_am'])
                ->orderBy('full_name')
                ->limit(200)
                ->get()
                ->map(fn (Employee $employee): array => [
                    'id' => (string) $employee->id,
                    'employee_number' => $employee->employee_number,
                    'name_en' => $employee->fullNameEn(),
                    'name_am' => $employee->fullNameAm(),
                    'position' => $this->positionRow($employee->currentAssignment?->position),
                    'unit' => $employee->currentAssignment?->organizationUnit?->only(['id', 'name_en', 'name_am']),
                    'assigned_from' => $employee->currentAssignment?->effective_from?->toDateString(),
                ])
                ->all();
        }

        return Inertia::render('FloatingEmployees/Create', [
            'organizations' => $organizations,
            'units' => $units,
            'employees' => $employees,
            'filters' => ['organization_id' => $organizationId, 'unit_id' => $unitId, 'search' => $search],
            'reasons' => FloatingReason::selectable(),
            'today' => now()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can(self::MANAGE), 403);

        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1', 'max:200'],
            'employee_ids.*' => ['uuid', 'distinct'],
            'started_on' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', Rule::in(FloatingReason::selectable())],
            'decision_reference' => ['required', 'string', 'max:120'],
            'decision_date' => ['nullable', 'date', 'before_or_equal:today'],
            'host_organization_unit_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $employees = Employee::query()->whereIn('id', $data['employee_ids'])->with('currentAssignment')->get();
        abort_unless($employees->count() === count($data['employee_ids']), 404);
        foreach ($employees as $employee) {
            abort_unless($this->scope->canExercisePermission($user, self::MANAGE, $employee->currentAssignment?->organization_id), 403);
        }

        // One decision, one transaction: either everyone named becomes floating or nobody does.
        DB::transaction(function () use ($employees, $data, $user): void {
            foreach ($employees as $employee) {
                $this->floating->float($employee, $data, $user);
            }
        });

        return to_route('floating-employees.index')
            ->with('flash', ['message' => trans_choice('floating.made_floating', $employees->count(), ['count' => $employees->count()]), 'type' => 'success']);
    }

    public function place(Request $request, EmployeeFloatingPeriod $period, PositionCapacityService $capacity): Response
    {
        $user = $request->user();
        $this->authorizePeriod($user, $period);
        abort_unless($period->isOpen(), 404);

        $period->load([
            'employee:id,employee_number,full_name,name_en,metadata,current_assignment_id',
            'organization:id,name_en,name_am',
            'hostUnit:id,name_en,name_am',
            'fromPosition:id,job_position_code,title_en,title_am,grade_level',
        ]);

        // The employee's own institution first; another one only where the user
        // holds the same authority (ADR 0071, decisions 11 and 12).
        $organizations = collect($this->organizationOptions($user))
            ->filter(fn (array $o): bool => $this->scope->canExercisePermission($user, self::MANAGE, $o['id']))
            ->values()->all();
        $targetId = $this->uuid($request, 'organization_id') ?? (string) $period->organization_id;
        if (! in_array($targetId, array_column($organizations, 'id'), true)) {
            $targetId = (string) $period->organization_id;
        }

        $positions = $capacity->whereHasFreeSlot(
            Position::query()->where('organization_id', $targetId)->where('is_active', true)
        )
            ->with('organizationUnit:id,name_en,name_am')
            ->orderBy('title_en')
            ->limit(500)
            ->get(['id', 'job_position_code', 'title_en', 'title_am', 'grade_level', 'organization_unit_id', 'locked_at'])
            ->map(fn (Position $position): array => [
                ...$this->positionRow($position),
                'unit' => $position->organizationUnit?->only(['id', 'name_en', 'name_am']),
                'is_locked' => $position->locked_at !== null,
            ])
            ->all();

        return Inertia::render('FloatingEmployees/Place', [
            'period' => $this->periodRow($period),
            'positions' => $positions,
            'organizations' => $organizations,
            'targetOrganizationId' => $targetId,
            'earliestDate' => $period->started_on->copy()->addDay()->toDateString(),
            'today' => now()->toDateString(),
            'payEnabled' => (bool) config('features.pay'),
        ]);
    }

    public function storePlacement(Request $request, EmployeeFloatingPeriod $period): RedirectResponse
    {
        $user = $request->user();
        $this->authorizePeriod($user, $period);

        $data = $request->validate([
            'position_id' => ['required', 'uuid'],
            'effective_date' => ['required', 'date', 'before_or_equal:today'],
            'placement_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $position = Position::query()->findOrFail($data['position_id']);

        $period = $this->floating->place($period, $position, $data, $user);

        return to_route('floating-employees.index')
            ->with('flash', ['message' => __('floating.placed.'.($period->pay_outcome ?? EmployeeFloatingPeriod::PAY_NOT_CHECKED)), 'type' => 'success']);
    }

    private function authorizePeriod(User $user, EmployeeFloatingPeriod $period): void
    {
        abort_unless($this->scope->canExercisePermission($user, self::MANAGE, (string) $period->organization_id), 403);
    }

    /** @return array<string, mixed> */
    private function periodRow(EmployeeFloatingPeriod $period): array
    {
        $employee = $period->employee;
        $grade = $employee === null ? ['grade' => null, 'step_no' => null] : $this->grades->resolve($employee);

        return [
            'id' => (string) $period->id,
            'employee' => $employee === null ? null : [
                'id' => (string) $employee->id,
                'employee_number' => $employee->employee_number,
                'name_en' => $employee->fullNameEn(),
                'name_am' => $employee->fullNameAm(),
            ],
            'organization' => $period->organization?->only(['id', 'name_en', 'name_am']),
            'host_unit' => $period->hostUnit?->only(['id', 'name_en', 'name_am']),
            'from_position' => $this->positionRow($period->fromPosition),
            'grade' => $grade['grade'] ?? $period->fromPosition?->grade_level,
            'step_no' => $grade['step_no'] ?? null,
            'reason' => $period->reason->value,
            'decision_reference' => $period->decision_reference,
            'decision_date' => $period->decision_date?->toDateString(),
            'started_on' => $period->started_on->toDateString(),
            'notes' => $period->notes,
        ];
    }

    /** @return array{id: string, job_position_code: ?string, title_en: ?string, title_am: ?string, grade_level: ?string}|null */
    private function positionRow(?Position $position): ?array
    {
        return $position === null ? null : [
            'id' => (string) $position->id,
            'job_position_code' => $position->job_position_code,
            'title_en' => $position->title_en,
            'title_am' => $position->title_am,
            'grade_level' => $position->grade_level,
        ];
    }

    /** @return list<array{id: string, name_en: ?string, name_am: ?string}> */
    private function organizationOptions(User $user): array
    {
        $query = Organization::query()->orderBy('name_en');
        $this->scope->applyOrganizationScope($query, $user, 'id');

        return $query->limit(1000)->get(['id', 'name_en', 'name_am'])
            ->map(fn (Organization $o): array => ['id' => (string) $o->id, 'name_en' => $o->name_en, 'name_am' => $o->name_am])->all();
    }

    private function uuid(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^[0-9a-f-]{36}$/i', $value) === 1 ? $value : null;
    }
}
