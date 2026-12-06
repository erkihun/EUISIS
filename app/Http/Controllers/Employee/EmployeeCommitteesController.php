<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Discipline\Contracts\DisciplineCases;
use Modules\Grievance\Contracts\CommitteeSeats;

/**
 * My Portal → Committee work (ADR 0043): the signed-in employee's committee
 * seats and the cases now before them as a member. With ?committee={id} the
 * page shows one committee the employee serves on (the sidebar lists each one
 * under "Committee work"): the member's role there and that committee's
 * cases. The work itself opens in the case workspace, where the member's seat
 * on that case decides what they may do. Only the signed-in person's own
 * seats are shown; no URL carries an employee id, and a committee the person
 * does not serve on is refused.
 */
final class EmployeeCommitteesController extends Controller
{
    public function index(Request $request, CommitteeSeats $seats, DisciplineCases $discipline): Response
    {
        $user = $request->user();
        $employeeId = $user->employee_id !== null ? (string) $user->employee_id : null;
        $memberships = $employeeId !== null ? $seats->membershipsOf($employeeId) : [];
        $grievanceCases = $employeeId !== null ? $seats->openGrievanceCasesOf($user) : [];
        $disciplineCases = $employeeId !== null ? $discipline->seatedOpenCasesOf($employeeId) : [];

        $committeeId = $request->query('committee');
        $committee = null;
        if (is_string($committeeId) && $committeeId !== '') {
            // A committee awaiting approval opens too (named members see it coming); it has no work yet.
            $committee = collect($memberships)->first(fn (array $m): bool => $m['committee_id'] === $committeeId
                && ($m['serving'] || ($m['seat_active'] && $m['committee_status'] === 'pending_approval')));
            abort_if($committee === null, 404);
            $grievanceCases = array_values(array_filter($grievanceCases, fn (array $c): bool => ($c['committee_id'] ?? null) === $committeeId));
            $disciplineCases = array_values(array_filter($disciplineCases, fn (array $c): bool => ($c['committee_id'] ?? null) === $committeeId));
            $memberships = array_values(array_filter($memberships, fn (array $m): bool => $m['committee_id'] === $committeeId));
        }

        return Inertia::render('Employee/MyCommittees', [
            'linked' => $employeeId !== null,
            'committee' => $committee,
            'memberships' => $memberships,
            'grievance_cases' => $grievanceCases,
            'discipline_cases' => $disciplineCases,
        ]);
    }
}
