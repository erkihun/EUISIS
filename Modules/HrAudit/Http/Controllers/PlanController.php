<?php

declare(strict_types=1);

namespace Modules\HrAudit\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\HrAudit\Application\Services\EngagementService;
use Modules\HrAudit\Application\Services\HrAuditAccess;
use Modules\HrAudit\Application\Services\HrAuditPresenter;
use Modules\HrAudit\Domain\Models\HrAuditPlan;

/** The yearly audit plans (ADR 0070): written and approved by the head of the audit unit. */
class PlanController extends HrAuditController
{
    public function __construct(HrAuditAccess $access, HrAuditPresenter $presenter, private readonly EngagementService $engagements)
    {
        parent::__construct($access, $presenter);
    }

    public function index(Request $request): Response
    {
        $user = $this->auditSide($request);

        return Inertia::render('modules/hr-audit/Plans', [
            'hrAuditCan' => $this->powers($user),
            'hrAuditPlans' => HrAuditPlan::query()->with('approver:id,name')->withCount('engagements')->orderByDesc('fiscal_year')
                ->paginate(25)->withQueryString()->through(fn (HrAuditPlan $plan): array => $this->presenter->plan($plan)),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->manager($request);

        return Inertia::render('modules/hr-audit/PlanForm', ['hrAuditPlan' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->manager($request);
        $this->engagements->savePlan($user, null, $this->validated($request));

        return redirect()->route('hr-audit.plans.index')->with('success', __('hr_audit::messages.flash.plan_saved'));
    }

    public function edit(Request $request, HrAuditPlan $plan): Response
    {
        $this->manager($request);
        abort_if($plan->isApproved(), 403);

        return Inertia::render('modules/hr-audit/PlanForm', ['hrAuditPlan' => $this->presenter->plan($plan)]);
    }

    public function update(Request $request, HrAuditPlan $plan): RedirectResponse
    {
        $user = $this->manager($request);
        $this->engagements->savePlan($user, $plan, $this->validated($request));

        return redirect()->route('hr-audit.plans.index')->with('success', __('hr_audit::messages.flash.plan_saved'));
    }

    public function approve(Request $request, HrAuditPlan $plan): RedirectResponse
    {
        $user = $this->manager($request);
        $this->engagements->approvePlan($user, $plan);

        return back()->with('success', __('hr_audit::messages.flash.plan_approved'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'fiscal_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'title' => ['required', 'string', 'max:200'],
            'note' => ['nullable', 'string', 'max:5000'],
        ], [], $this->attributes());
    }
}
