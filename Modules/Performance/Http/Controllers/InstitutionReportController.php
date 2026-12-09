<?php

declare(strict_types=1);

namespace Modules\Performance\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Performance\Application\Services\EpmsAccess;
use Modules\Performance\Application\Services\EpmsSettings;
use Modules\Performance\Application\Services\InstitutionReportService;
use Modules\Performance\Application\Services\PerformanceCycleService;
use Modules\Performance\Domain\Models\InstitutionReport;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Http\Controllers\Concerns\ResolvesInstitutionContext;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The institution's monthly, quarterly and annual plan reports (Directive 177/2017, Article 19). */
class InstitutionReportController extends PerformanceController
{
    use ResolvesInstitutionContext;

    public function __construct(
        private readonly InstitutionReportService $reports,
        private readonly EpmsAccess $access,
        private readonly EpmsSettings $epmsSettings,
    ) {}

    public function index(Request $request): Response
    {
        $this->ensureEnabled();
        $user = $request->user();
        // Without an institution in context the page is an empty shell; it still belongs to these roles only.
        abort_unless($user->can('institution_performance.view_reports'), 403);
        $context = $this->institutionContext($request, $user);
        $ready = $context['cycle'] !== null && $context['organization_id'] !== '';
        if ($ready) {
            abort_unless($this->access->inScope($user, 'institution_performance.view_reports', $context['organization_id']), 403);
        }

        return Inertia::render('Performance/InstitutionReports/Index', [
            ...$this->contextProps($context),
            'rows' => $ready ? $this->reports->rows($context['cycle'], $context['organization_id']) : [],
            'rules' => $this->rules(),
            'can' => ['submit' => $ready && ! PerformanceCycleService::isReadOnly($context['cycle'])
                && $this->access->inScope($user, 'institution_performance.submit_report', $context['organization_id'])],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->ensureEnabled();
        [$cycle, $organizationId, $slot] = $this->slot($request);

        return Inertia::render('Performance/InstitutionReports/Form', [
            'slot' => $slot,
            'context' => [
                'cycle_id' => $cycle->getKey(), 'organization_id' => $organizationId,
                'cycle' => $cycle->only(['id', 'code', 'name_en', 'name_am']),
                'organization' => Organization::query()->find($organizationId, ['id', 'name_en', 'name_am'])?->toArray(),
            ],
            'rules' => $this->rules(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'cycle_id' => ['required', 'uuid'],
            'organization_id' => ['required', 'uuid'],
            'report_type' => ['required', Rule::in([InstitutionReport::MONTHLY, InstitutionReport::QUARTERLY, InstitutionReport::ANNUAL])],
            'period_no' => ['required', 'integer', 'min:1', 'max:12'],
            'achievements' => ['required', 'string', 'max:20000'],
            'problems' => ['nullable', 'string', 'max:10000'],
            'solutions' => ['nullable', 'string', 'max:10000'],
            'approved_by_name' => ['required', 'string', 'max:255'],
            'attachment' => ['nullable', 'file', 'max:20480', 'mimes:pdf,doc,docx,xls,xlsx'],
        ]);
        $cycle = PerformanceCycle::query()->findOrFail($data['cycle_id']);
        $this->reports->submit($cycle, $data['organization_id'], $data['report_type'], (int) $data['period_no'], $data, $request->file('attachment'), $request->user());

        return to_route('performance.institution-reports.index', ['cycle_id' => $cycle->getKey(), 'organization_id' => $data['organization_id']])
            ->with('flash', ['message' => __('performance.directive.report_received'), 'type' => 'success']);
    }

    public function show(Request $request, InstitutionReport $report): Response
    {
        $this->ensureEnabled();
        abort_unless($this->access->inScope($request->user(), 'institution_performance.view_reports', $report->organization_id), 403);
        $report->load(['organization:id,name_en,name_am', 'cycle:id,code,name_en,name_am', 'submitter:id,name']);

        return Inertia::render('Performance/InstitutionReports/Show', [
            'report' => [
                ...$report->only(['id', 'cycle_id', 'organization_id', 'report_type', 'period_no', 'achievements', 'problems', 'solutions', 'approved_by_name', 'attachment_name', 'days_late']),
                'window_start' => $report->window_start?->toDateString(), 'due_date' => $report->due_date?->toDateString(),
                'submitted_at' => $report->submitted_at?->toDateString(),
                'deduction_points' => (string) $report->deduction_points,
                'has_attachment' => $report->attachment_path !== null,
                'organization' => $report->organization?->only(['id', 'name_en', 'name_am']),
                'cycle' => $report->cycle?->only(['id', 'code', 'name_en', 'name_am']),
                'submitted_by' => $report->submitter?->name,
            ],
        ]);
    }

    public function attachment(Request $request, InstitutionReport $report): StreamedResponse
    {
        $this->ensureEnabled();
        abort_unless($report->attachment_path !== null && $this->access->inScope($request->user(), 'institution_performance.view_reports', $report->organization_id), 404);

        return Storage::disk('local')->download($report->attachment_path, $report->attachment_name ?? 'report', ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /** @return array{0: PerformanceCycle, 1: string, 2: array<string, mixed>} */
    private function slot(Request $request): array
    {
        $organizationId = $request->string('organization_id')->toString();
        $cycle = PerformanceCycle::query()->findOrFail($request->string('cycle_id')->toString());
        abort_unless($this->access->inScope($request->user(), 'institution_performance.submit_report', $organizationId), 403);
        $type = $request->string('type')->toString();
        $period = $request->integer('period');
        $slot = collect($this->reports->rows($cycle, $organizationId))->first(fn (array $row): bool => $row['report_type'] === $type && $row['period_no'] === $period);
        abort_if($slot === null || ! $slot['can_submit'], 404);

        return [$cycle, $organizationId, $slot];
    }

    /** @return array{penalty_per_day: float|int, max_days: int, missing: float|int} */
    private function rules(): array
    {
        return [
            'penalty_per_day' => $this->epmsSettings->lateReportPenaltyPerDay(),
            'max_days' => $this->epmsSettings->lateReportMaxDays(),
            'missing' => $this->epmsSettings->missingReportPenalty(),
        ];
    }
}
