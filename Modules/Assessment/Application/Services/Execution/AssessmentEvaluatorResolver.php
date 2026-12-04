<?php

declare(strict_types=1);

namespace Modules\Assessment\Application\Services\Execution;

use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Modules\DailyWork\Contracts\DailyWorkReviewers;

/**
 * Who evaluates an employee, for the evaluator types the system can resolve
 * on its own. Never inferred from job titles or from "any user with a
 * manager role":
 *
 *  - SELF: the active account linked to the employee record.
 *  - DIRECT_MANAGER: the immediate supervisor from the reporting line — the
 *    person on the unit's head position for the unit's staff (owner's rule,
 *    ADR 0025). Only when that names nobody with an account do the explicit
 *    reviewer assignments decide (most specific wins; a tie resolves to
 *    nobody, flagged, not guessed).
 *
 * Peers, subordinates, committees and named employees need a person to
 * choose them; they are assigned through the reassignment workflow.
 */
class AssessmentEvaluatorResolver
{
    public const RESOLVABLE = ['self', 'direct_manager'];

    public function __construct(private readonly DailyWorkReviewers $reviewers) {}

    public function selfUser(Employee $employee): ?User
    {
        return User::query()->where('employee_id', $employee->id)->where('status', 'active')->orderBy('id')->first();
    }

    public function directManager(Employee $employee, ?EmployeeAssignment $assignment, Carbon $date): ?User
    {
        // The reviewer assignments that define line-manager authority belong to Daily work.
        return $this->reviewers->directManager($employee, $assignment, $date);
    }
}
