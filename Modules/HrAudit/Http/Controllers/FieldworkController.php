<?php

declare(strict_types=1);

namespace Modules\HrAudit\Http\Controllers;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\HrAudit\Application\Services\EngagementService;
use Modules\HrAudit\Application\Services\HrAuditAccess;
use Modules\HrAudit\Application\Services\HrAuditPresenter;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditEngagement;
use Modules\HrAudit\Domain\Models\HrAuditEngagementCheck;
use Modules\HrAudit\Domain\Models\HrAuditSample;

/**
 * The field work of one audit (ADR 0070): the checklist and the sample of
 * employee records. Only the audit's own team works here. Opening a sampled
 * employee's record is written to the audit trail each time.
 */
class FieldworkController extends HrAuditController
{
    public function __construct(
        HrAuditAccess $access,
        HrAuditPresenter $presenter,
        private readonly EngagementService $engagements,
        private readonly WriteAuditLogAction $audit,
    ) {
        parent::__construct($access, $presenter);
    }

    public function editCheck(Request $request, HrAuditEngagementCheck $check): Response
    {
        $user = $this->auditSide($request);
        $engagement = $check->engagement()->firstOrFail();
        abort_unless($this->access->canWorkOn($user, $engagement) && $engagement->inFieldwork(), 403);

        return Inertia::render('modules/hr-audit/CheckForm', [
            'hrAuditEngagement' => $this->presenter->engagementRow($engagement->loadMissing('organization:id,name_en,name_am')),
            'hrAuditCheck' => $this->presenter->check($check->loadMissing('checker:id,name')),
        ]);
    }

    public function updateCheck(Request $request, HrAuditEngagementCheck $check): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $request->validate([
            'result' => ['required', Rule::in([HrAuditStatus::CHECK_COMPLIANT, HrAuditStatus::CHECK_NON_COMPLIANT, HrAuditStatus::CHECK_NOT_APPLICABLE])],
            'sample_size' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'exceptions_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:5000'],
        ], [], $this->attributes());
        $this->engagements->recordCheck($user, $check, $data);

        return redirect()->route('hr-audit.engagements.show', $check->engagement_id)->with('success', __('hr_audit::messages.flash.check_saved'));
    }

    public function drawSample(Request $request, HrAuditEngagement $engagement): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $request->validate(['size' => ['required', 'integer', 'min:1', 'max:'.EngagementService::SAMPLE_DRAW_MAX]], [], $this->attributes());
        $drawn = $this->engagements->drawSample($user, $engagement, (int) $data['size']);

        return back()->with('success', __('hr_audit::messages.flash.sample_drawn', ['count' => $drawn]));
    }

    /** One sampled employee: the facts of the record beside the auditor's outcome. */
    public function editSample(Request $request, HrAuditSample $sample): Response
    {
        $user = $this->auditSide($request);
        $engagement = $sample->engagement()->firstOrFail();
        abort_unless($this->access->canWorkOn($user, $engagement), 403);
        // Nobody audits their own record.
        abort_if($user->employee_id !== null && (string) $user->employee_id === (string) $sample->employee_id, 403);
        $employee = $sample->employee_id === null ? null : Employee::query()->find($sample->employee_id);
        if ($employee !== null) {
            $this->audit->execute(AuditEventType::HrAuditEmployeeRecordViewed, $user, $employee, (string) $engagement->organization_id, null, [
                'engagement' => $engagement->number, 'employee_number' => $employee->employee_number,
            ], null, $request);
        }

        return Inertia::render('modules/hr-audit/SampleReview', [
            'hrAuditEngagement' => $this->presenter->engagementRow($engagement->loadMissing('organization:id,name_en,name_am')),
            'hrAuditSample' => $this->presenter->sample($sample->loadMissing('reviewer:id,name')),
            'hrAuditEmployee' => $employee === null ? null : $this->presenter->employeeFacts($employee),
            'hrAuditCanReview' => $engagement->inFieldwork(),
            'hrAuditCanDraftFinding' => $engagement->isRunning(),
        ]);
    }

    public function updateSample(Request $request, HrAuditSample $sample): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $request->validate([
            'outcome' => ['required', Rule::in([HrAuditStatus::SAMPLE_CLEAR, HrAuditStatus::SAMPLE_EXCEPTION])],
            'note' => ['nullable', 'string', 'max:5000'],
        ], [], $this->attributes());
        $this->engagements->reviewSample($user, $sample, $data);

        return redirect()->route('hr-audit.engagements.show', $sample->engagement_id)->with('success', __('hr_audit::messages.flash.sample_saved'));
    }
}
