<?php

declare(strict_types=1);

namespace Modules\Performance\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Performance\Application\Services\QuarterlyReviewService;
use Modules\Performance\Domain\Models\PerformanceCycle;
use Modules\Performance\Domain\Models\QuarterlyReview;
use Modules\Performance\Http\Controllers\Concerns\ResolvesInstitutionContext;

/** The institution's quarterly review with its management and all staff (ADR 0064). */
class QuarterlyReviewController extends PerformanceController
{
    use ResolvesInstitutionContext;

    public function __construct(private readonly QuarterlyReviewService $reviews) {}

    public function index(Request $request): Response
    {
        $this->ensureEnabled();
        $user = $request->user();
        // Without an institution in context the page is an empty shell; it still belongs to these roles only.
        abort_unless($user->canAny(['institution_performance.view_reports', 'institution_performance.record_quarterly_review']), 403);
        $context = $this->institutionContext($request, $user);
        $ready = $context['cycle'] !== null && $context['organization_id'] !== '';
        if ($ready) {
            abort_unless($this->reviews->maySee($user, $context['organization_id']), 403);
        }

        return Inertia::render('Performance/QuarterlyReviews/Index', [
            ...$this->contextProps($context),
            'rows' => $ready ? $this->reviews->rows($context['cycle'], $context['organization_id'], $user) : [],
        ]);
    }

    /** One page for recording, correcting and reading a quarter's review. */
    public function form(Request $request, int $quarter): Response
    {
        $this->ensureEnabled();
        $user = $request->user();
        $organizationId = $request->string('organization_id')->toString();
        $cycle = PerformanceCycle::query()->findOrFail($request->string('cycle_id')->toString());
        abort_unless($this->reviews->maySee($user, $organizationId), 403);
        $row = collect($this->reviews->rows($cycle, $organizationId, $user))->firstWhere('quarter_no', $quarter);
        abort_if($row === null, 404);
        $review = QuarterlyReview::query()->with('recorder:id,name')->where('cycle_id', $cycle->getKey())
            ->where('organization_id', $organizationId)->where('quarter_no', $quarter)->first();
        abort_if($review === null && ! $row['can_record'], 404);

        return Inertia::render('Performance/QuarterlyReviews/Form', [
            'quarter' => $row,
            'facts' => $this->reviews->facts($cycle, $organizationId, $quarter),
            'review' => $review === null ? null : [
                ...$review->only(['management_count', 'staff_count', 'strengths', 'gaps', 'decisions']),
                'held_on' => $review->held_on?->toDateString(),
                'recorded_by' => $review->recorder?->name,
                'recorded_at' => $review->updated_at?->toDateString(),
            ],
            'context' => [
                'cycle_id' => $cycle->getKey(), 'organization_id' => $organizationId,
                'cycle' => $cycle->only(['id', 'code', 'name_en', 'name_am']),
                'organization' => Organization::query()->find($organizationId, ['id', 'name_en', 'name_am'])?->toArray(),
            ],
        ]);
    }

    public function store(Request $request, int $quarter): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'cycle_id' => ['required', 'uuid'],
            'organization_id' => ['required', 'uuid'],
            'held_on' => ['required', 'date'],
            'management_count' => ['nullable', 'integer', 'min:0', 'max:60000'],
            'staff_count' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'strengths' => ['required', 'string', 'max:20000'],
            'gaps' => ['nullable', 'string', 'max:20000'],
            'decisions' => ['nullable', 'string', 'max:20000'],
        ]);
        $cycle = PerformanceCycle::query()->findOrFail($data['cycle_id']);
        $this->reviews->save($cycle, $data['organization_id'], $quarter, $data, $request->user());

        return to_route('performance.quarterly-reviews.index', ['cycle_id' => $cycle->getKey(), 'organization_id' => $data['organization_id']])
            ->with('flash', ['message' => __('performance.saved'), 'type' => 'success']);
    }
}
