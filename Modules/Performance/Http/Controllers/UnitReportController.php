<?php

declare(strict_types=1);

namespace Modules\Performance\Http\Controllers;

use App\Models\Organization;
use App\Models\OrganizationUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Performance\Application\Services\EpmsAccess;
use Modules\Performance\Application\Services\PerformanceCycleService;
use Modules\Performance\Application\Services\UnitReportService;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\UnitReport;
use Modules\Performance\Http\Controllers\Concerns\ResolvesInstitutionContext;

/** Work unit monthly reports and their monthly review by the head of the institution (ADR 0064). */
class UnitReportController extends PerformanceController
{
    use ResolvesInstitutionContext;

    public function __construct(
        private readonly UnitReportService $reports,
        private readonly EpmsAccess $access,
    ) {}

    public function index(Request $request): Response
    {
        $this->ensureEnabled();
        $user = $request->user();
        // Without an institution in context the page is an empty shell; it still belongs to these roles only.
        abort_unless($user->canAny(['institution_performance.view_reports', 'institution_performance.review_unit_reports', 'institution_performance.submit_unit_report']), 403);
        $context = $this->institutionContext($request, $user);
        $ready = $context['cycle'] !== null && $context['organization_id'] !== '';
        $months = [];
        $month = null;
        $rows = [];
        if ($ready) {
            abort_unless($this->mayOpen($request, $context['organization_id']), 403);
            $months = $this->reports->months($context['cycle']);
            $asked = $request->integer('month');
            $month = collect($months)->contains('period_no', $asked) ? $asked : $this->reports->currentMonth($context['cycle']);
            $rows = $month === null ? [] : $this->reports->rows($context['cycle'], $context['organization_id'], $month, $user);
        }

        return Inertia::render('Performance/UnitReports/Index', [
            ...$this->contextProps($context),
            'months' => array_map(fn (array $slot): array => [
                'period_no' => $slot['period_no'], 'window_start' => $slot['window_start']->toDateString(), 'due_date' => $slot['due_date']->toDateString(),
            ], $months),
            'month' => $month,
            'rows' => $rows,
            'can' => [
                'review' => $ready && ! PerformanceCycleService::isReadOnly($context['cycle'])
                    && $this->access->inScope($user, 'institution_performance.review_unit_reports', $context['organization_id']),
                'see_all' => $ready && $this->reports->seesAll($user, $context['organization_id']),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->ensureEnabled();
        $user = $request->user();
        $organizationId = $request->string('organization_id')->toString();
        $unitId = $request->string('unit_id')->toString();
        $cycle = PerformanceCycle::query()->findOrFail($request->string('cycle_id')->toString());
        abort_unless($this->reports->canSubmitFor($user, $organizationId, $unitId), 403);
        $month = $request->integer('month');
        $row = collect($this->reports->rows($cycle, $organizationId, $month, $user))->first(fn (array $r): bool => $r['unit']['id'] === $unitId);
        abort_if($row === null || ! $row['can_submit'], 404);
        $slot = collect($this->reports->months($cycle))->firstWhere('period_no', $month);
        $previous = $row['id'] === null ? null : UnitReport::query()->find($row['id']);

        return Inertia::render('Performance/UnitReports/Form', [
            'slot' => [
                'period_no' => $month, 'window_start' => $slot['window_start']->toDateString(), 'due_date' => $slot['due_date']->toDateString(),
                'state' => $row['state'], 'days_late' => $row['days_late'],
            ],
            'unit' => $row['unit'],
            'previous' => $previous?->only(['achievements', 'problems', 'solutions', 'review_note']),
            'context' => [
                'cycle_id' => $cycle->getKey(), 'organization_id' => $organizationId,
                'cycle' => $cycle->only(['id', 'code', 'name_en', 'name_am']),
                'organization' => Organization::query()->find($organizationId, ['id', 'name_en', 'name_am'])?->toArray(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'cycle_id' => ['required', 'uuid'],
            'organization_id' => ['required', 'uuid'],
            'unit_id' => ['required', 'uuid'],
            'period_no' => ['required', 'integer', 'min:1', 'max:12'],
            'achievements' => ['required', 'string', 'max:20000'],
            'problems' => ['nullable', 'string', 'max:10000'],
            'solutions' => ['nullable', 'string', 'max:10000'],
        ]);
        $cycle = PerformanceCycle::query()->findOrFail($data['cycle_id']);
        $this->reports->submit($cycle, $data['organization_id'], $data['unit_id'], (int) $data['period_no'], $data, $request->user());

        return to_route('performance.unit-reports.index', ['cycle_id' => $cycle->getKey(), 'organization_id' => $data['organization_id'], 'month' => $data['period_no']])
            ->with('flash', ['message' => __('performance.directive.report_received'), 'type' => 'success']);
    }

    public function show(Request $request, UnitReport $report): Response
    {
        $this->ensureEnabled();
        $user = $request->user();
        $own = in_array((string) $report->organization_unit_id, $this->reports->unitIdsOf($user), true)
            && $this->access->inScope($user, 'institution_performance.submit_unit_report', $report->organization_id);
        abort_unless($own || $this->reports->seesAll($user, $report->organization_id), 403);
        $report->load(['organization:id,name_en,name_am', 'cycle:id,code,name_en,name_am,status', 'unit:id,name_en,name_am', 'submitter:id,name', 'reviewer:id,name']);

        return Inertia::render('Performance/UnitReports/Show', [
            'report' => [
                ...$report->only(['id', 'cycle_id', 'organization_id', 'period_no', 'status', 'achievements', 'problems', 'solutions', 'days_late', 'review_note']),
                'due_date' => $report->due_date?->toDateString(),
                'submitted_at' => $report->submitted_at?->toDateString(),
                'reviewed_at' => $report->reviewed_at?->toDateString(),
                'organization' => $report->organization?->only(['id', 'name_en', 'name_am']),
                'unit' => OrganizationUnit::query()->find($report->organization_unit_id, ['id', 'name_en', 'name_am'])?->only(['id', 'name_en', 'name_am']),
                'cycle' => $report->cycle?->only(['id', 'code', 'name_en', 'name_am']),
                'submitted_by' => $report->submitter?->name,
                'reviewed_by' => $report->reviewer?->name,
            ],
            'can' => [
                'review' => $report->status === UnitReport::SUBMITTED && ! PerformanceCycleService::isReadOnly($report->cycle)
                    && $this->access->inScope($user, 'institution_performance.review_unit_reports', $report->organization_id),
                'resubmit' => $report->status === UnitReport::RETURNED && ! PerformanceCycleService::isReadOnly($report->cycle)
                    && $this->reports->canSubmitFor($user, (string) $report->organization_id, (string) $report->organization_unit_id),
            ],
        ]);
    }

    public function review(Request $request, UnitReport $report): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'decision' => ['required', 'in:accept,return'],
            'review_note' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->reports->review($report, $data['decision'] === 'accept', $data['review_note'] ?? null, $request->user());

        return to_route('performance.unit-reports.index', ['cycle_id' => $report->cycle_id, 'organization_id' => $report->organization_id, 'month' => $report->period_no])
            ->with('flash', ['message' => __('performance.saved'), 'type' => 'success']);
    }

    private function mayOpen(Request $request, string $organizationId): bool
    {
        $user = $request->user();

        return $this->reports->seesAll($user, $organizationId)
            || $this->access->inScope($user, 'institution_performance.submit_unit_report', $organizationId);
    }
}
