<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Services\Employees\PositionCorrectionService;
use App\Services\OrganizationScope\OrganizationScopeService;
use App\Services\Positions\PositionCapacityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Corrects a placement recorded on the wrong position (ADR 0072).
 *
 * A page of its own, reached from the employee's page. The employee's own
 * institution decides who may do it: the permission is checked inside the
 * organization scope of that institution.
 */
class EmployeePositionCorrectionController extends Controller
{
    private const PERMISSION = 'employees.correctPosition';

    public function __construct(
        private readonly OrganizationScopeService $scope,
        private readonly PositionCorrectionService $corrections,
    ) {}

    public function create(Request $request, Employee $employee, PositionCapacityService $capacity): Response
    {
        $current = $this->corrections->correctable($employee);
        abort_if($current === null, 404);
        $this->authorizeFor($request->user(), (string) $current->organization_id);

        $current->load(['organization:id,name_en,name_am', 'organizationUnit:id,name_en,name_am', 'position:id,job_position_code,title_en,title_am,grade_level']);

        $positions = $capacity->whereHasFreeSlot(
            Position::query()->where('organization_id', $current->organization_id)->where('is_active', true)->whereKeyNot($current->position_id)
        )
            ->with('organizationUnit:id,name_en,name_am')
            ->orderBy('title_en')
            ->limit(500)
            ->get(['id', 'job_position_code', 'title_en', 'title_am', 'grade_level', 'organization_unit_id', 'locked_at'])
            ->map(fn (Position $position): array => [
                'id' => (string) $position->id,
                'job_position_code' => $position->job_position_code,
                'title_en' => $position->title_en,
                'title_am' => $position->title_am,
                'grade_level' => $position->grade_level,
                'unit' => $position->organizationUnit?->only(['id', 'name_en', 'name_am']),
                'is_locked' => $position->locked_at !== null,
            ])
            ->all();

        return Inertia::render('Employees/CorrectPosition', [
            'employee' => [
                'id' => (string) $employee->id,
                'employee_number' => $employee->employee_number,
                'name_en' => $employee->fullNameEn(),
                'name_am' => $employee->fullNameAm(),
            ],
            'current' => [
                'organization' => $current->organization?->only(['id', 'name_en', 'name_am']),
                'unit' => $current->organizationUnit?->only(['id', 'name_en', 'name_am']),
                'position' => $current->position?->only(['id', 'job_position_code', 'title_en', 'title_am', 'grade_level']),
                'effective_from' => $current->effective_from?->toDateString(),
            ],
            'positions' => $positions,
        ]);
    }

    public function store(Request $request, Employee $employee): RedirectResponse
    {
        $current = $this->corrections->correctable($employee);
        abort_if($current === null, 404);
        $this->authorizeFor($request->user(), (string) $current->organization_id);

        $data = $request->validate([
            'position_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $position = Position::query()->findOrFail($data['position_id']);
        $gradeBefore = $current->position?->grade_level;

        $this->corrections->correct($employee, $position, trim($data['reason']), $request->user());

        $message = (string) $position->grade_level !== (string) $gradeBefore
            ? __('floating.correction.done_grade_differs', ['grade' => $position->grade_level ?? '—'])
            : __('floating.correction.done');

        return to_route('employees.show', $employee)->with('flash', ['message' => $message, 'type' => 'success']);
    }

    private function authorizeFor(User $user, string $organizationId): void
    {
        abort_unless($this->scope->canExercisePermission($user, self::PERMISSION, $organizationId), 403);
    }
}
