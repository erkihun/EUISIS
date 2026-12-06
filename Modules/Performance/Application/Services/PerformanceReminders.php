<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use Illuminate\Support\Carbon;
use Modules\Performance\Contracts\Data\AgreementStatus;
use Modules\Performance\Contracts\Data\PlanStatus;
use Modules\Performance\Contracts\Data\ReviewType;
use Modules\Performance\Domain\Models\EmployeePerformanceAgreement;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\PerformancePlan;

/**
 * Daily reminders for EPMS steps that are waiting on someone
 * (performance:send-reminders):
 *
 * - an agreement waiting for the employee, or for the manager's approval;
 * - a plan waiting for approval;
 * - a self-assessment: when the cycle's review window opens and two days
 *   before it closes, to employees who have not submitted yet.
 *
 * Waiting items are reminded on the 3rd day and then once a week, so a
 * daily run never sends the same reminder two days in a row. Cycles without
 * review window dates get no self-assessment reminder (there is no date to
 * count from).
 */
final class PerformanceReminders
{
    private const OPEN = [AgreementStatus::Active, AgreementStatus::UnderReview];

    public function __construct(
        private readonly PerformanceNotifier $notifier,
        private readonly PerformanceReviewService $reviews,
        private readonly PerformancePlanService $plans,
    ) {}

    /** Reminded on the 3rd day of waiting, then every 7th day. */
    public static function dueOn(?int $daysWaiting): bool
    {
        return $daysWaiting !== null && ($daysWaiting === 3 || ($daysWaiting >= 7 && $daysWaiting % 7 === 0));
    }

    /** @return array{agreements: int, plans: int, self_assessments: int} reminders sent */
    public function send(): array
    {
        return [
            'agreements' => $this->agreements(),
            'plans' => $this->waitingPlans(),
            'self_assessments' => $this->selfAssessments(),
        ];
    }

    private function agreements(): int
    {
        $sent = 0;

        EmployeePerformanceAgreement::query()
            ->whereIn('status', [AgreementStatus::PendingEmployeeReview->value, AgreementStatus::PendingManagerApproval->value])
            ->with(['employee', 'manager'])
            ->chunkById(200, function ($chunk) use (&$sent): void {
                foreach ($chunk as $agreement) {
                    if ($agreement->status === AgreementStatus::PendingEmployeeReview) {
                        if (self::dueOn($this->daysSince($agreement->submitted_at))) {
                            $this->notifier->toEmployee($agreement->employee, 'agreement_waiting_employee', $agreement);
                            $sent++;
                        }

                        continue;
                    }

                    // Waiting for the manager since the later of submission and acknowledgement.
                    $since = collect([$agreement->submitted_at, $agreement->employee_acknowledged_at])->filter()->max();
                    if ($agreement->manager !== null && self::dueOn($this->daysSince($since))) {
                        $this->notifier->toUser($agreement->manager, 'agreement_waiting_approval', '/performance/agreements/'.$agreement->getKey());
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    private function waitingPlans(): int
    {
        $sent = 0;

        PerformancePlan::query()
            ->where('status', PlanStatus::UnderReview->value)
            ->whereNotNull('submitted_at')
            ->chunkById(200, function ($chunk) use (&$sent): void {
                foreach ($chunk as $plan) {
                    if (self::dueOn($this->daysSince($plan->submitted_at))) {
                        $sent += $this->plans->notifyApprovers($plan, 'plan_review_overdue');
                    }
                }
            });

        return $sent;
    }

    private function selfAssessments(): int
    {
        $today = Carbon::today()->toDateString();
        $closingOn = Carbon::today()->addDays(2)->toDateString();
        $sent = 0;

        $windows = [
            [ReviewType::MidYear, 'midyear_review_start_date', 'midyear_review_end_date'],
            [ReviewType::YearEnd, 'yearend_review_start_date', 'yearend_review_end_date'],
        ];

        foreach ($windows as [$type, $start, $end]) {
            $cycles = PerformanceCycle::query()
                ->where(fn ($query) => $query->where($start, $today)->orWhere($end, $closingOn))
                ->get();

            foreach ($cycles as $cycle) {
                $kind = Carbon::parse($cycle->{$start})->toDateString() === $today ? 'self_assessment_open' : 'self_assessment_closing';

                EmployeePerformanceAgreement::query()
                    ->where('cycle_id', $cycle->getKey())
                    ->whereIn('status', array_map(fn (AgreementStatus $status) => $status->value, self::OPEN))
                    ->with(['employee', 'cycle'])
                    ->chunkById(200, function ($chunk) use ($type, $kind, &$sent): void {
                        foreach ($chunk as $agreement) {
                            if ($this->reviews->selfAssessmentDue($agreement, $type)) {
                                $this->notifier->toEmployee($agreement->employee, $kind, $agreement);
                                $sent++;
                            }
                        }
                    });
            }
        }

        return $sent;
    }

    private function daysSince(mixed $at): ?int
    {
        if ($at === null) {
            return null;
        }

        return (int) Carbon::parse($at)->startOfDay()->diffInDays(Carbon::today());
    }
}
