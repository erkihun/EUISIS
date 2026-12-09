<?php

declare(strict_types=1);

namespace Modules\Performance\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Performance\Application\Services\EpmsAccess;
use Modules\Performance\Application\Services\EpmsSettings;
use Modules\Performance\Application\Services\InstitutionAssessmentService;
use Modules\Performance\Domain\Models\AssessmentComplaint;
use Modules\Performance\Domain\Models\InstitutionAssessment;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Http\Controllers\Concerns\ResolvesInstitutionContext;

/** Institutional assessment, levels, ranking and complaints (Directive 177/2017, Articles 35 to 41). */
class InstitutionAssessmentController extends PerformanceController
{
    use ResolvesInstitutionContext;

    public function __construct(
        private readonly InstitutionAssessmentService $assessments,
        private readonly EpmsAccess $access,
        private readonly EpmsSettings $epmsSettings,
    ) {}

    public function index(Request $request): Response
    {
        $this->ensureEnabled();
        $user = $request->user();
        // Without an institution in context the page is an empty shell; it still belongs to these roles only.
        abort_unless($user->canAny(['institution_performance.view_assessments', 'institution_performance.assess', 'institution_performance.decide_complaint', 'institution_performance.complain']), 403);
        $context = $this->institutionContext($request, $user);
        $period = in_array($request->string('period')->toString(), InstitutionAssessment::PERIODS, true) ? $request->string('period')->toString() : InstitutionAssessment::ANNUAL;
        $cycle = $context['cycle'];

        $rows = [];
        $mayAssessAny = false;
        if ($cycle !== null) {
            $all = InstitutionAssessment::query()->where('cycle_id', $cycle->getKey())->where('period', $period)->get();
            $ranks = $this->assessments->ranks($all);
            $byOrganization = $all->keyBy('organization_id');
            $top = $this->epmsSettings->recognizedTopRanks();

            foreach ($context['organizations'] as $organization) {
                $id = (string) $organization->getKey();
                if (($context['organization_id'] !== '' && $context['organization_id'] !== $id) || ($cycle->organization_id !== null && $cycle->organization_id !== $id)) {
                    continue;
                }
                $insider = $this->insider($user, $id);
                if (! $insider && ! $this->access->inScope($user, 'institution_performance.view_assessments', $id)) {
                    continue;
                }
                $mayAssess = $this->access->inScope($user, 'institution_performance.assess', $id);
                $mayAssessAny = $mayAssessAny || $mayAssess;
                /** @var InstitutionAssessment|null $assessment */
                $assessment = $byOrganization->get($id);
                // Article 38: until the result is released only the Bureau's people see it.
                $visible = $assessment !== null && ($insider || $assessment->status === InstitutionAssessment::RELEASED);
                $rank = $visible ? ($ranks[$assessment->getKey()] ?? null) : null;
                $rows[] = [
                    'organization' => $organization->only(['id', 'name_en', 'name_am']),
                    'id' => $visible ? $assessment->getKey() : null,
                    'status' => $visible ? $assessment->status : null,
                    'final_score' => $visible ? $assessment->final_score : null,
                    'level_en' => $visible ? $assessment->level_en : null,
                    'level_am' => $visible ? $assessment->level_am : null,
                    'late_deduction' => $visible ? (string) $assessment->late_deduction : null,
                    'rank' => $rank,
                    'recognized' => $rank !== null && $rank <= $top,
                    'can_start' => $mayAssess && ($assessment === null || $assessment->status === InstitutionAssessment::CANCELLED),
                ];
            }
            usort($rows, fn (array $a, array $b): int => [$a['rank'] ?? PHP_INT_MAX, $a['organization']['name_en']] <=> [$b['rank'] ?? PHP_INT_MAX, $b['organization']['name_en']]);
        }

        return Inertia::render('Performance/InstitutionAssessments/Index', [
            ...$this->contextProps($context),
            'period' => $period,
            'periods' => InstitutionAssessment::PERIODS,
            'rows' => $rows,
            'formula' => $this->formula(),
            'can' => ['assess' => $mayAssessAny],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'cycle_id' => ['required', 'uuid'],
            'organization_id' => ['required', 'uuid'],
            'period' => ['required', Rule::in(InstitutionAssessment::PERIODS)],
        ]);
        $assessment = $this->assessments->calculate(PerformanceCycle::query()->findOrFail($data['cycle_id']), $data['organization_id'], $data['period'], $request->user());

        return to_route('performance.institution-assessments.show', $assessment->getKey())->with('flash', ['message' => __('performance.saved'), 'type' => 'success']);
    }

    public function show(Request $request, InstitutionAssessment $assessment): Response
    {
        $this->ensureEnabled();
        $user = $request->user();
        $insider = $this->insider($user, $assessment->organization_id);
        $released = $assessment->status === InstitutionAssessment::RELEASED;
        abort_unless($insider || ($released && $this->access->inScope($user, 'institution_performance.view_assessments', $assessment->organization_id)), 404);

        $assessment->load(['cycle:id,code,name_en,name_am', 'complaints.filer:id,name', 'complaints.decider:id,name']);
        $ranks = $this->assessments->ranks(InstitutionAssessment::query()->where('cycle_id', $assessment->cycle_id)->where('period', $assessment->period)->get());
        $rank = $ranks[$assessment->getKey()] ?? null;
        $mayAssess = $this->access->inScope($user, 'institution_performance.assess', $assessment->organization_id);
        $draft = $assessment->status === InstitutionAssessment::DRAFT;
        $hasOpenComplaint = $assessment->complaints->contains('status', AssessmentComplaint::OPEN);

        return Inertia::render('Performance/InstitutionAssessments/Show', [
            'assessment' => [
                ...$assessment->only(['id', 'cycle_id', 'organization_id', 'period', 'status', 'sector_score', 'institutional_score', 'field_score', 'field_note', 'final_score', 'level_en', 'level_am', 'cancel_reason']),
                'late_deduction' => (string) $assessment->late_deduction,
                'trace' => $assessment->trace_json,
                'organization' => Organization::query()->find($assessment->organization_id, ['id', 'name_en', 'name_am'])?->toArray(),
                'cycle' => $assessment->cycle?->only(['id', 'code', 'name_en', 'name_am']),
                'calculated_at' => $assessment->calculated_at?->toDateString(),
                'released_at' => $assessment->released_at?->toDateString(),
                'rank' => $rank,
                'recognized' => $rank !== null && $rank <= $this->epmsSettings->recognizedTopRanks(),
            ],
            'complaints' => $assessment->complaints->map(fn (AssessmentComplaint $complaint): array => [
                ...$complaint->only(['id', 'reason', 'status', 'decision_note']),
                'filed_at' => $complaint->filed_at?->toDateString(),
                'decision_due_on' => $complaint->decision_due_on?->toDateString(),
                'decided_at' => $complaint->decided_at?->toDateString(),
                'filed_by' => $complaint->filer?->name,
                'decided_by' => $complaint->decider?->name,
                'overdue' => $complaint->status === AssessmentComplaint::OPEN && now()->startOfDay()->gt($complaint->decision_due_on),
            ])->values()->all(),
            'formula' => $this->formula(),
            'can' => [
                'edit' => $mayAssess && $draft,
                'release' => $mayAssess && $assessment->status === InstitutionAssessment::FINALIZED,
                'cancel' => $mayAssess && in_array($assessment->status, [InstitutionAssessment::FINALIZED, InstitutionAssessment::RELEASED], true),
                'complain' => $released && ! $hasOpenComplaint && $this->access->inScope($user, 'institution_performance.complain', $assessment->organization_id),
                'decide' => $hasOpenComplaint && $this->access->inScope($user, 'institution_performance.decide_complaint', $assessment->organization_id),
            ],
        ]);
    }

    /** Brings the figures up to date from the latest reported results. */
    public function refresh(Request $request, InstitutionAssessment $assessment): RedirectResponse
    {
        $this->ensureEnabled();
        $this->assessments->calculate($assessment->cycle, $assessment->organization_id, $assessment->period, $request->user());

        return $this->saved();
    }

    public function field(Request $request, InstitutionAssessment $assessment): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $request->validate(['field_score' => ['required', 'numeric', 'min:0', 'max:100'], 'field_note' => ['nullable', 'string', 'max:5000']]);
        $this->assessments->recordField($assessment, (string) $data['field_score'], $data['field_note'] ?? null, $request->user());

        return $this->saved();
    }

    public function finalize(Request $request, InstitutionAssessment $assessment): RedirectResponse
    {
        $this->ensureEnabled();
        $this->assessments->finalize($assessment, $request->user());

        return $this->saved();
    }

    public function release(Request $request, InstitutionAssessment $assessment): RedirectResponse
    {
        $this->ensureEnabled();
        $this->assessments->release($assessment, $request->user());

        return $this->saved(__('performance.directive.assessment_released'));
    }

    public function cancel(Request $request, InstitutionAssessment $assessment): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $request->validate(['reason' => ['required', 'string', 'max:5000']]);
        $this->assessments->cancel($assessment, $data['reason'], $request->user());

        return $this->saved();
    }

    public function complain(Request $request, InstitutionAssessment $assessment): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $request->validate(['reason' => ['required', 'string', 'max:5000']]);
        $this->assessments->complain($assessment, $data['reason'], $request->user());

        return $this->saved(__('performance.directive.complaint_received', ['days' => $this->epmsSettings->complaintDecisionDays()]));
    }

    public function decideComplaint(Request $request, AssessmentComplaint $complaint): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $request->validate(['upheld' => ['required', 'boolean'], 'decision_note' => ['required', 'string', 'max:5000']]);
        $this->assessments->decideComplaint($complaint, (bool) $data['upheld'], $data['decision_note'], $request->user());

        return $this->saved();
    }

    /** The Bureau's people: those who assess or decide complaints for this institution. */
    private function insider(User $user, string $organizationId): bool
    {
        return $this->access->inScope($user, 'institution_performance.assess', $organizationId)
            || $this->access->inScope($user, 'institution_performance.decide_complaint', $organizationId);
    }

    /** @return array<string, int> the figures of the formula, as set in the settings */
    private function formula(): array
    {
        $split = $this->epmsSettings->goalWeightSplit();

        return [
            'sector' => $split['sector'],
            'institutional' => $split['institutional'],
            'field' => $this->epmsSettings->fieldVerificationWeight(),
            'penalty_per_day' => $this->epmsSettings->lateReportPenaltyPerDay(),
            'max_days' => $this->epmsSettings->lateReportMaxDays(),
            'missing' => $this->epmsSettings->missingReportPenalty(),
            'complaint_days' => $this->epmsSettings->complaintDecisionDays(),
            'top_ranks' => $this->epmsSettings->recognizedTopRanks(),
        ];
    }
}
