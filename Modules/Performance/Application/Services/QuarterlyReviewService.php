<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use App\Enums\AuditEventType;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Contracts\Data\PlanStatus;
use Modules\Performance\Domain\Enums\CycleStatus;
use Modules\Performance\Domain\Enums\PlanType;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\PerformancePlan;
use Modules\Performance\Domain\Models\QuarterlyReview;
use Modules\Performance\Domain\Models\UnitReport;

/**
 * Each quarter the institution reviews its performance with its management and
 * all staff (ADR 0064). The system does not run the meeting; it keeps what was
 * found and decided, next to the figures the meeting looks at: the result of
 * the institution's plan and how the work units reported in the three months.
 */
final class QuarterlyReviewService
{
    /** Ethiopian months of each quarter of the budget year, which starts in Hamle. */
    public const QUARTERS = [1 => [11, 12, 1], 2 => [2, 3, 4], 3 => [5, 6, 7], 4 => [8, 9, 10]];

    public function __construct(
        private readonly EpmsAccess $access,
        private readonly EpmsAudit $audit,
        private readonly InstitutionReportService $calendar,
        private readonly UnitReportService $unitReports,
        private readonly PerformanceAggregationService $plans,
    ) {}

    /**
     * The quarters that fall inside the cycle, with their first and last day.
     *
     * @return list<array{quarter_no: int, months: list<int>, starts: Carbon, ends: Carbon}>
     */
    public function quarters(PerformanceCycle $cycle): array
    {
        $months = collect($this->calendar->monthlySlots($cycle, 1, 30))->keyBy('period_no');
        $rows = [];
        foreach (self::QUARTERS as $quarter => $numbers) {
            $inside = collect($numbers)->filter(fn (int $month): bool => $months->has($month))->values();
            if ($inside->isEmpty()) {
                continue;
            }
            $rows[] = [
                'quarter_no' => $quarter,
                'months' => $inside->all(),
                'starts' => $months[$inside->first()]['window_start'],
                'ends' => $months[$inside->last()]['due_date'],
            ];
        }

        return $rows;
    }

    public function maySee(User $user, string $organizationId): bool
    {
        return $this->access->inScope($user, 'institution_performance.view_reports', $organizationId)
            || $this->mayRecord($user, $organizationId);
    }

    public function mayRecord(User $user, string $organizationId): bool
    {
        return $this->access->inScope($user, 'institution_performance.record_quarterly_review', $organizationId);
    }

    /**
     * One row per quarter, as the list shows it.
     *
     * state: RECORDED, NOT_OPEN (the quarter has not started), OPEN (running), DUE (ended, nothing recorded).
     *
     * @return list<array<string, mixed>>
     */
    public function rows(PerformanceCycle $cycle, string $organizationId, User $viewer, ?Carbon $today = null): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $reviews = QuarterlyReview::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $organizationId)->get()->keyBy('quarter_no');
        $started = $cycle->status !== CycleStatus::Draft;
        $writable = $started && ! PerformanceCycleService::isReadOnly($cycle) && $this->mayRecord($viewer, $organizationId);

        return array_map(function (array $quarter) use ($reviews, $today, $started, $writable): array {
            /** @var QuarterlyReview|null $review */
            $review = $reviews->get($quarter['quarter_no']);
            $state = match (true) {
                $review !== null => 'RECORDED',
                ! $started, $today->lt($quarter['starts']) => 'NOT_OPEN',
                $today->lte($quarter['ends']) => 'OPEN',
                default => 'DUE',
            };

            return [
                'quarter_no' => $quarter['quarter_no'],
                'months' => $quarter['months'],
                'starts' => $quarter['starts']->toDateString(),
                'ends' => $quarter['ends']->toDateString(),
                'state' => $state,
                'held_on' => $review?->held_on?->toDateString(),
                'participants' => $review === null ? null : (int) $review->management_count + (int) $review->staff_count,
                'can_record' => $writable && $state !== 'NOT_OPEN',
            ];
        }, $this->quarters($cycle));
    }

    /**
     * The figures the review looks at: the institution's plan result at the end
     * of the quarter (or today, while it runs) and the unit reports of its months.
     *
     * @return array{plan_score: ?string, as_of: string, units: int, months: list<array{period_no: int, handed_in: int, accepted: int, late: int}>}
     */
    public function facts(PerformanceCycle $cycle, string $organizationId, int $quarterNo): array
    {
        $quarter = collect($this->quarters($cycle))->firstWhere('quarter_no', $quarterNo);
        abort_if($quarter === null, 404);
        $asOf = now()->min($quarter['ends']->copy()->endOfDay());
        $plan = PerformancePlan::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $organizationId)
            ->where('plan_type', PlanType::Organization->value)->where('status', PlanStatus::Published->value)->orderByDesc('version_no')->first();
        $reports = UnitReport::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $organizationId)
            ->whereIn('period_no', $quarter['months'])->get(['period_no', 'status', 'days_late'])->groupBy('period_no');

        return [
            'plan_score' => $plan === null ? null : $this->plans->planScore($plan, $asOf, persist: false)['score'],
            'as_of' => $asOf->toDateString(),
            'units' => $this->unitReports->units($cycle, $organizationId)->count(),
            'months' => array_map(fn (int $month): array => [
                'period_no' => $month,
                'handed_in' => $reports->get($month)?->count() ?? 0,
                'accepted' => $reports->get($month)?->where('status', UnitReport::ACCEPTED)->count() ?? 0,
                'late' => $reports->get($month)?->where('days_late', '>', 0)->count() ?? 0,
            ], $quarter['months']),
        ];
    }

    /**
     * Record the review of a quarter, or correct what was recorded.
     *
     * @param  array{held_on: string, management_count?: ?int, staff_count?: ?int, strengths: string, gaps?: ?string, decisions?: ?string}  $data
     */
    public function save(PerformanceCycle $cycle, string $organizationId, int $quarterNo, array $data, User $actor): QuarterlyReview
    {
        $this->access->authorize($this->mayRecord($actor, $organizationId));
        if (PerformanceCycleService::isReadOnly($cycle) || $cycle->status === CycleStatus::Draft || ($cycle->organization_id !== null && $cycle->organization_id !== $organizationId)) {
            throw ValidationException::withMessages(['review' => __('performance.directive.report_cycle_closed')]);
        }
        $quarter = collect($this->quarters($cycle))->firstWhere('quarter_no', $quarterNo);
        if ($quarter === null) {
            throw ValidationException::withMessages(['review' => __('performance.directive.report_unknown')]);
        }
        $held = Carbon::parse($data['held_on'])->startOfDay();
        // A review looks back on the quarter: it is held once the quarter has begun, and never in the future.
        if ($held->lt($quarter['starts']) || $held->gt(now()->startOfDay())) {
            throw ValidationException::withMessages(['held_on' => __('performance.directive.quarterly_review_date')]);
        }

        return DB::transaction(function () use ($cycle, $organizationId, $quarterNo, $data, $actor, $held): QuarterlyReview {
            $review = QuarterlyReview::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $organizationId)
                ->where('quarter_no', $quarterNo)->lockForUpdate()->first();
            $old = $review?->only(['held_on', 'management_count', 'staff_count']);
            $review ??= new QuarterlyReview(['cycle_id' => $cycle->getKey(), 'organization_id' => $organizationId, 'quarter_no' => $quarterNo]);
            $review->fill([
                'held_on' => $held->toDateString(),
                'management_count' => $data['management_count'] ?? null,
                'staff_count' => $data['staff_count'] ?? null,
                'strengths' => $data['strengths'],
                'gaps' => $data['gaps'] ?? null,
                'decisions' => $data['decisions'] ?? null,
                'recorded_by' => $actor->getKey(),
            ])->save();
            $this->audit->record(AuditEventType::PerformanceQuarterlyReviewRecorded, $actor, $review, $review->only(['quarter_no', 'held_on', 'management_count', 'staff_count']), $old);

            return $review;
        });
    }
}
