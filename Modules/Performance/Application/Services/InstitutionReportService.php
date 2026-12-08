<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use App\Enums\AuditEventType;
use App\Models\User;
use App\Support\EthiopianCalendar;
use App\Support\Math\Dec;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Domain\Enums\CycleStatus;
use Modules\Performance\Domain\Models\InstitutionReport;
use Modules\Performance\Domain\Models\PerformanceCycle;

/**
 * The institution's plan implementation reports (Directive 177/2017, Article 19):
 * twelve monthly reports, three quarterly ones and the annual report, each with
 * the days it may be handed in. A late report costs points per day and is not
 * accepted after the set number of days (Article 35(6)). Every figure comes
 * from System Settings → Performance.
 */
final class InstitutionReportService
{
    /** Ethiopian months that close a quarter of the budget year, in order: Meskerem, Tahsas, Megabit. */
    private const QUARTER_MONTHS = [1 => 1, 4 => 2, 7 => 3];

    private const SENE = 10;

    public function __construct(
        private readonly EpmsAccess $access,
        private readonly EpmsAudit $audit,
        private readonly EpmsSettings $settings,
    ) {}

    /**
     * Every report the cycle expects, oldest first.
     *
     * @return list<array{report_type: string, period_no: int, window_start: Carbon, due_date: Carbon}>
     */
    public function schedule(PerformanceCycle $cycle): array
    {
        $monthly = $this->settings->monthlyReportWindow();
        $quarterly = $this->settings->quarterlyReportWindow();
        $annualDay = $this->settings->annualReportDueDay();

        $rows = [];
        foreach ($this->calendar($cycle) as ['month' => $month, 'dates' => $dates]) {
            // Pagume has no report of its own.
            if ($month > 12) {
                continue;
            }
            if (isset($dates[$monthly['from']], $dates[$monthly['to']])) {
                $rows[] = ['report_type' => InstitutionReport::MONTHLY, 'period_no' => $month, 'window_start' => $dates[$monthly['from']], 'due_date' => $dates[$monthly['to']]];
            }
            if (isset(self::QUARTER_MONTHS[$month], $dates[$quarterly['from']], $dates[$quarterly['to']])) {
                $rows[] = ['report_type' => InstitutionReport::QUARTERLY, 'period_no' => self::QUARTER_MONTHS[$month], 'window_start' => $dates[$quarterly['from']], 'due_date' => $dates[$quarterly['to']]];
            }
            if ($month === self::SENE && isset($dates[$annualDay])) {
                $rows[] = ['report_type' => InstitutionReport::ANNUAL, 'period_no' => 1, 'window_start' => $dates[1] ?? $dates[$annualDay], 'due_date' => $dates[$annualDay]];
            }
        }

        usort($rows, fn (array $a, array $b): int => [$a['due_date']->timestamp, $a['report_type']] <=> [$b['due_date']->timestamp, $b['report_type']]);

        return $rows;
    }

    /**
     * One slot for each Ethiopian month of the cycle that holds both days, oldest
     * first. Work unit reports use it with their own, earlier days.
     *
     * @return list<array{period_no: int, window_start: Carbon, due_date: Carbon}>
     */
    public function monthlySlots(PerformanceCycle $cycle, int $fromDay, int $toDay): array
    {
        $rows = [];
        foreach ($this->calendar($cycle) as ['month' => $month, 'dates' => $dates]) {
            if ($month <= 12 && isset($dates[$fromDay], $dates[$toDay])) {
                $rows[] = ['period_no' => $month, 'window_start' => $dates[$fromDay], 'due_date' => $dates[$toDay]];
            }
        }

        return $rows;
    }

    /**
     * One pass over the cycle's days: where each Ethiopian day of each month falls.
     *
     * @return list<array{month: int, dates: array<int, Carbon>}>
     */
    private function calendar(PerformanceCycle $cycle): array
    {
        $days = [];
        $start = Carbon::parse($cycle->start_date)->startOfDay();
        $end = Carbon::parse($cycle->end_date)->startOfDay();
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $ethiopian = EthiopianCalendar::toEthiopian($day);
            $key = $ethiopian['year'].'-'.$ethiopian['month'];
            $days[$key] ??= ['month' => $ethiopian['month'], 'dates' => []];
            $days[$key]['dates'][$ethiopian['day']] = $day->copy();
        }

        return array_values($days);
    }

    /**
     * The schedule with what the institution handed in, as the list page shows it.
     *
     * state: SUBMITTED, NOT_OPEN (too early), OPEN (inside its days), LATE (points are being lost), MISSED (no longer accepted).
     *
     * @return list<array<string, mixed>>
     */
    public function rows(PerformanceCycle $cycle, string $organizationId, ?Carbon $today = null): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $submitted = InstitutionReport::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $organizationId)
            ->get()->keyBy(fn (InstitutionReport $report): string => $report->report_type.'-'.$report->period_no);
        $maxDays = $this->settings->lateReportMaxDays();
        // A cycle still being drawn up expects nothing yet: no report is late or missed before the year is opened.
        $started = $cycle->status !== CycleStatus::Draft;

        return array_map(function (array $slot) use ($submitted, $today, $maxDays, $started): array {
            /** @var InstitutionReport|null $report */
            $report = $submitted->get($slot['report_type'].'-'.$slot['period_no']);
            $lateNow = $started ? max(0, (int) $slot['due_date']->diffInDays($today, false)) : 0;
            $state = match (true) {
                $report !== null => 'SUBMITTED',
                ! $started, $today->lt($slot['window_start']) => 'NOT_OPEN',
                $lateNow === 0 => 'OPEN',
                $lateNow <= $maxDays => 'LATE',
                default => 'MISSED',
            };

            return [
                'report_type' => $slot['report_type'],
                'period_no' => $slot['period_no'],
                'window_start' => $slot['window_start']->toDateString(),
                'due_date' => $slot['due_date']->toDateString(),
                'state' => $state,
                'id' => $report?->getKey(),
                'submitted_at' => $report?->submitted_at?->toDateString(),
                'days_late' => $report?->days_late ?? ($state === 'LATE' ? $lateNow : 0),
                'deduction_points' => match ($state) {
                    'SUBMITTED' => (string) $report->deduction_points,
                    'LATE' => number_format($lateNow * $this->settings->lateReportPenaltyPerDay(), 2, '.', ''),
                    'MISSED' => number_format($this->settings->missingReportPenalty(), 2, '.', ''),
                    default => '0.00',
                },
                'can_submit' => in_array($state, ['OPEN', 'LATE'], true),
            ];
        }, $this->schedule($cycle));
    }

    /**
     * @param  array{achievements: string, problems?: ?string, solutions?: ?string, approved_by_name: string}  $data
     */
    public function submit(PerformanceCycle $cycle, string $organizationId, string $type, int $periodNo, array $data, ?UploadedFile $attachment, User $actor): InstitutionReport
    {
        $this->access->authorize($this->access->inScope($actor, 'institution_performance.submit_report', $organizationId));
        if (PerformanceCycleService::isReadOnly($cycle) || $cycle->status === CycleStatus::Draft || ($cycle->organization_id !== null && $cycle->organization_id !== $organizationId)) {
            throw ValidationException::withMessages(['report' => __('performance.directive.report_cycle_closed')]);
        }
        $slot = collect($this->schedule($cycle))->first(fn (array $row): bool => $row['report_type'] === $type && $row['period_no'] === $periodNo);
        if ($slot === null) {
            throw ValidationException::withMessages(['report' => __('performance.directive.report_unknown')]);
        }

        $today = now()->startOfDay();
        if ($today->lt($slot['window_start'])) {
            throw ValidationException::withMessages(['report' => __('performance.directive.report_not_open')]);
        }
        $daysLate = max(0, (int) $slot['due_date']->diffInDays($today, false));
        if ($daysLate > $this->settings->lateReportMaxDays()) {
            // Article 35(6): past the accepted days the report counts as not submitted.
            throw ValidationException::withMessages(['report' => __('performance.directive.report_too_late', ['days' => $this->settings->lateReportMaxDays()])]);
        }

        return DB::transaction(function () use ($cycle, $organizationId, $type, $periodNo, $data, $attachment, $actor, $slot, $daysLate): InstitutionReport {
            $taken = InstitutionReport::query()->where('cycle_id', $cycle->getKey())->where('organization_id', $organizationId)
                ->where('report_type', $type)->where('period_no', $periodNo)->lockForUpdate()->exists();
            if ($taken) {
                throw ValidationException::withMessages(['report' => __('performance.directive.report_exists')]);
            }
            $path = $attachment?->storeAs('performance-institution-reports', Str::uuid7().'.'.$attachment->extension(), 'local');
            $report = InstitutionReport::query()->create([
                'cycle_id' => $cycle->getKey(),
                'organization_id' => $organizationId,
                'report_type' => $type,
                'period_no' => $periodNo,
                'window_start' => $slot['window_start']->toDateString(),
                'due_date' => $slot['due_date']->toDateString(),
                'status' => InstitutionReport::SUBMITTED,
                'achievements' => $data['achievements'],
                'problems' => $data['problems'] ?? null,
                'solutions' => $data['solutions'] ?? null,
                'approved_by_name' => $data['approved_by_name'],
                'attachment_path' => $path,
                'attachment_name' => $attachment?->getClientOriginalName(),
                'submitted_at' => now(),
                'submitted_by' => $actor->getKey(),
                'days_late' => $daysLate,
                'deduction_points' => $daysLate * $this->settings->lateReportPenaltyPerDay(),
            ]);
            $this->audit->record(AuditEventType::PerformanceInstitutionReportSubmitted, $actor, $report, $report->only(['report_type', 'period_no', 'due_date', 'days_late', 'deduction_points']));

            return $report;
        });
    }

    /**
     * Points lost on reports that were due up to a date: the days late of the
     * ones handed in, and the fixed figure for each one that never came.
     *
     * @return array{total: string, late: list<array<string, mixed>>, missing: list<array<string, mixed>>}
     */
    public function deductions(PerformanceCycle $cycle, string $organizationId, Carbon $until, ?Carbon $today = null): array
    {
        $rows = collect($this->rows($cycle, $organizationId, $today))->filter(fn (array $row): bool => Carbon::parse($row['due_date'])->lte($until));
        $late = $rows->filter(fn (array $row): bool => $row['state'] === 'SUBMITTED' && (float) $row['deduction_points'] > 0)->values();
        $missing = $rows->where('state', 'MISSED')->values();
        $total = Dec::sum($late->concat($missing)->map(fn (array $row) => Dec::of($row['deduction_points'])));

        return ['total' => Dec::str($total, 2), 'late' => $this->brief($late), 'missing' => $this->brief($missing)];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function brief(Collection $rows): array
    {
        return $rows->map(fn (array $row): array => [
            'report_type' => $row['report_type'], 'period_no' => $row['period_no'], 'due_date' => $row['due_date'],
            'days_late' => $row['days_late'], 'deduction_points' => $row['deduction_points'],
        ])->all();
    }
}
