<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Actions\Employees\RefreshDuplicateFlagsAction;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeDuplicateFlag;
use App\Services\OrganizationScope\OrganizationScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The detail behind the dashboard's "Duplicate Risk" count: each flagged
 * employee, the record it was matched with, which fields matched and both
 * values side by side. A flag belongs to the organization of the flagged
 * employee (the same rule the dashboard count uses); the matched record may
 * sit in another organization, and then only its name and number are shown.
 */
class EmployeeDuplicateController extends Controller
{
    private const FIELDS = ['employee_number', 'phone', 'full_name/date_of_birth'];

    public function index(Request $request, OrganizationScopeService $organizationScopeService): Response
    {
        $this->authorize('viewAny', Employee::class);

        $user = $request->user();
        $isUnrestricted = $organizationScopeService->isUnrestricted($user);
        $allowedOrganizationIds = $isUnrestricted ? [] : $organizationScopeService->allowedOrganizationIds($user);

        $field = $request->string('field')->toString();
        $field = in_array($field, self::FIELDS, true) ? $field : null;

        $scoped = fn (): Builder => EmployeeDuplicateFlag::query()
            ->where('status', RefreshDuplicateFlagsAction::OPEN)
            ->whereHas('employee', fn (Builder $employee) => $employee->when(
                ! $isUnrestricted,
                fn (Builder $query) => $query->whereHas(
                    'currentAssignment',
                    fn (Builder $assignment) => $assignment->whereIn('organization_id', $allowedOrganizationIds)
                )
            ));

        $byField = array_fill_keys(self::FIELDS, 0);

        foreach ($scoped()->pluck('matched_fields') as $fields) {
            foreach ((array) $fields as $name) {
                if (array_key_exists($name, $byField)) {
                    $byField[$name]++;
                }
            }
        }

        $flags = $scoped()
            ->with([
                'employee.currentAssignment.organization:id,name_en,name_am',
                'matchedEmployee.currentAssignment.organization:id,name_en,name_am',
            ])
            ->when($field !== null, fn (Builder $query) => $query->whereJsonContains('matched_fields', $field))
            ->latest()
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $canSee = fn (?Employee $employee): bool => $employee !== null && (
            $isUnrestricted
            || in_array($employee->currentAssignment?->organization_id, $allowedOrganizationIds, true)
        );

        $person = function (?Employee $employee) use ($canSee): ?array {
            if ($employee === null) {
                return null;
            }

            $visible = $canSee($employee);
            $organization = $employee->currentAssignment?->organization;

            return [
                'id' => $visible ? $employee->id : null,
                'employee_number' => $employee->employee_number,
                'full_name' => $employee->full_name,
                'name_en' => $employee->name_en,
                'in_scope' => $visible,
                // Contact and birth details stay with the people who may open the record.
                'phone' => $visible ? $employee->phone : null,
                'date_of_birth' => $visible ? $employee->date_of_birth?->toDateString() : null,
                'organization' => $organization ? [
                    'name_en' => $organization->name_en,
                    'name_am' => $organization->name_am,
                ] : null,
            ];
        };

        $topMatches = $scoped()
            ->selectRaw('matched_employee_id, count(*) as flag_count')
            ->whereNotNull('matched_employee_id')
            ->groupBy('matched_employee_id')
            ->orderByDesc('flag_count')
            ->limit(5)
            ->get();

        $topEmployees = Employee::query()
            ->with('currentAssignment.organization:id,name_en,name_am')
            ->whereIn('id', $topMatches->pluck('matched_employee_id'))
            ->get()
            ->keyBy('id');

        return Inertia::render('Employees/Duplicates', [
            'duplicateFlags' => $flags->getCollection()->map(fn (EmployeeDuplicateFlag $flag): array => [
                'id' => $flag->id,
                'risk_score' => $flag->risk_score,
                'status' => $flag->status,
                'matched_fields' => array_values((array) $flag->matched_fields),
                'flagged_at' => $flag->created_at?->toAtomString(),
                'employee' => $person($flag->employee),
                'matched_employee' => $person($flag->matchedEmployee),
            ])->values(),
            'duplicatePagination' => [
                'current_page' => $flags->currentPage(),
                'last_page' => $flags->lastPage(),
                'per_page' => $flags->perPage(),
                'total' => $flags->total(),
                'from' => $flags->firstItem(),
                'to' => $flags->lastItem(),
            ],
            'duplicateSummary' => [
                'total' => $scoped()->count(),
                'by_field' => $byField,
                'top_matches' => $topMatches
                    ->filter(fn ($row): bool => $topEmployees->has($row->matched_employee_id))
                    ->map(fn ($row): array => [
                        'count' => (int) $row->flag_count,
                        'employee' => $person($topEmployees->get($row->matched_employee_id)),
                    ])->values(),
            ],
            'duplicateFilters' => ['field' => $field],
        ]);
    }
}
