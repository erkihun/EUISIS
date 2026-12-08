<?php

declare(strict_types=1);

namespace Modules\Performance\Application\Services;

use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;

/**
 * Typed access to System Settings → Performance Management. Policy lives in
 * settings so it can change without code (docs/epms-calculation-rules.md §7).
 */
final class EpmsSettings
{
    private const GROUP = SystemSettingsRegistry::GROUP_PERFORMANCE;

    public function __construct(private readonly SystemSettingsService $settings) {}

    public function enabled(): bool
    {
        return $this->bool('enabled', true);
    }

    /** @return array{results: int, competency: int} always totalling 100 */
    public function componentWeights(): array
    {
        $results = max(0, min(100, $this->int('results_weight', 80)));

        return ['results' => $results, 'competency' => 100 - $results];
    }

    public function defaultAchievementCap(): int
    {
        return max(100, min(200, $this->int('default_achievement_cap', 120)));
    }

    public function requireEmployeeAcknowledgement(): bool
    {
        return $this->bool('require_employee_acknowledgement', true);
    }

    public function requireMidyearReview(): bool
    {
        return $this->bool('require_midyear_review', true);
    }

    public function requireYearendSelfAssessment(): bool
    {
        return $this->bool('require_yearend_self_assessment', true);
    }

    public function requireCalibration(): bool
    {
        return $this->bool('require_calibration', false);
    }

    public function requireResultRelease(): bool
    {
        return $this->bool('require_result_release', true);
    }

    public function allowManualActual(): bool
    {
        return $this->bool('allow_manual_kpi_actual', true);
    }

    public function allowScoreAdjustment(): bool
    {
        return $this->bool('allow_score_adjustment', false);
    }

    public function appealWindowDays(): int
    {
        return max(0, $this->int('appeal_window_days', 15));
    }

    public function checkinFrequency(): string
    {
        return (string) $this->settings->get(self::GROUP, 'checkin_frequency', 'monthly');
    }

    public function pipThreshold(): int
    {
        return $this->int('pip_threshold', 60);
    }

    public function atRiskThreshold(): int
    {
        return $this->int('at_risk_threshold', 80);
    }

    public function offTrackThreshold(): int
    {
        return $this->int('off_track_threshold', 60);
    }

    public function amendmentRequiresApproval(): bool
    {
        return $this->bool('amendment_requires_approval', true);
    }

    public function allowSelfApproval(): bool
    {
        return $this->bool('allow_self_approval', false);
    }

    public function prorateTransferResults(): bool
    {
        return $this->bool('prorate_transfer_results', true);
    }

    // ── Plan and Development Bureau Directive 177/2017 (ADR 0064) ──────────

    public function enforceGoalWeightSplit(): bool
    {
        return $this->bool('enforce_goal_weight_split', true);
    }

    /** @return array{institutional: int, sector: int} always totalling 100 (Article 9(6)) */
    public function goalWeightSplit(): array
    {
        $institutional = max(0, min(100, $this->int('institutional_goal_weight', 15)));

        return ['institutional' => $institutional, 'sector' => 100 - $institutional];
    }

    /** Share of the sector result taken from field verification (Article 36(4)). */
    public function fieldVerificationWeight(): int
    {
        return max(0, min(100, $this->int('field_verification_weight', 40)));
    }

    public function lateReportPenaltyPerDay(): int
    {
        return max(0, $this->int('late_report_penalty_per_day', 1));
    }

    public function lateReportMaxDays(): int
    {
        return max(0, $this->int('late_report_max_days', 3));
    }

    public function missingReportPenalty(): int
    {
        return max(0, $this->int('missing_report_penalty', 3));
    }

    /** @return array{from: int, to: int} days of the Ethiopian month */
    public function monthlyReportWindow(): array
    {
        return $this->window('monthly_report_from_day', 25, 'monthly_report_to_day', 28);
    }

    /** @return array{from: int, to: int} days of the Ethiopian month a work unit reports to its institution */
    public function unitReportWindow(): array
    {
        return $this->window('unit_report_from_day', 20, 'unit_report_to_day', 23);
    }

    /** @return array{from: int, to: int} days of the quarter's last Ethiopian month */
    public function quarterlyReportWindow(): array
    {
        return $this->window('quarterly_report_from_day', 27, 'quarterly_report_to_day', 30);
    }

    public function annualReportDueDay(): int
    {
        return max(1, min(30, $this->int('annual_report_due_day', 22)));
    }

    public function leaderScoreFromUnit(): bool
    {
        return $this->bool('leader_score_from_unit', true);
    }

    /** Article 36(10)(a): the head of the institution is scored on the institution's plan. */
    public function headScoreFromInstitution(): bool
    {
        return $this->bool('head_score_from_institution', true);
    }

    /** @return array{results: int, competency: int} always totalling 100 (Article 36(10)(d)) */
    public function leaderWeights(): array
    {
        $unit = max(0, min(100, $this->int('leader_unit_result_weight', 80)));

        return ['results' => $unit, 'competency' => 100 - $unit];
    }

    public function forbidTargetReduction(): bool
    {
        return $this->bool('forbid_target_reduction', true);
    }

    public function complaintDecisionDays(): int
    {
        return max(1, $this->int('complaint_decision_days', 3));
    }

    public function recognizedTopRanks(): int
    {
        return max(1, $this->int('recognized_top_ranks', 3));
    }

    /** @return array{from: int, to: int} */
    private function window(string $fromKey, int $from, string $toKey, int $to): array
    {
        $start = max(1, min(30, $this->int($fromKey, $from)));

        return ['from' => $start, 'to' => max($start, min(30, $this->int($toKey, $to)))];
    }

    private function bool(string $key, bool $default): bool
    {
        return filter_var($this->settings->get(self::GROUP, $key, $default), FILTER_VALIDATE_BOOLEAN);
    }

    private function int(string $key, int $default): int
    {
        return (int) $this->settings->get(self::GROUP, $key, $default);
    }
}
