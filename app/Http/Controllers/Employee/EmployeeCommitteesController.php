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
 * My Portal → My Committees (ADR 0043): the signed-in employee's committee
 * seats and the cases now before them as a member. The work itself opens in
 * the case workspace, where the member's seat on that case decides what they
 * may do. Only the signed-in person's own seats are shown; no URL carries an
 * employee id.
 */
final class EmployeeCommitteesController extends Controller
{
    public function index(Request $request, CommitteeSeats $seats, DisciplineCases $discipline): Response
    {
        $user = $request->user();
        $employeeId = $user->employee_id !== null ? (string) $user->employee_id : null;

        return Inertia::render('Employee/MyCommittees', [
            'linked' => $employeeId !== null,
            'memberships' => $employeeId !== null ? $seats->membershipsOf($employeeId) : [],
            'grievance_cases' => $employeeId !== null ? $seats->openGrievanceCasesOf($user) : [],
            'discipline_cases' => $employeeId !== null ? $discipline->seatedOpenCasesOf($employeeId) : [],
        ]);
    }
}
