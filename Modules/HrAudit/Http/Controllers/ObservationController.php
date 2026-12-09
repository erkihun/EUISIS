<?php

declare(strict_types=1);

namespace Modules\HrAudit\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\HrAudit\Application\Services\HrAuditAccess;
use Modules\HrAudit\Application\Services\HrAuditPresenter;
use Modules\HrAudit\Application\Services\ObservationService;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditEngagement;
use Modules\HrAudit\Domain\Models\HrAuditObservation;

/**
 * What the automatic checks noticed (ADR 0070), for the audit side only. An
 * observation is not a finding: an auditor reads it and either dismisses it
 * with the reason or writes a finding from it inside an audit of that
 * institution.
 */
class ObservationController extends HrAuditController
{
    public function __construct(HrAuditAccess $access, HrAuditPresenter $presenter, private readonly ObservationService $observations)
    {
        parent::__construct($access, $presenter);
    }

    public function index(Request $request): Response
    {
        $user = $this->auditSide($request);
        $codes = $this->observations->ruleCodes();
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([HrAuditStatus::OBSERVATION_OPEN, HrAuditStatus::OBSERVATION_CONVERTED, HrAuditStatus::OBSERVATION_DISMISSED, HrAuditStatus::OBSERVATION_RESOLVED])],
            'rule' => ['nullable', Rule::in($codes)],
            'severity' => ['nullable', Rule::in(HrAuditStatus::SEVERITIES)],
            'organization' => ['nullable', 'uuid'],
        ]);
        $status = $filters['status'] ?? HrAuditStatus::OBSERVATION_OPEN;
        $query = HrAuditObservation::query()
            ->with(['organization:id,name_en,name_am', 'employee:id,employee_number,full_name,name_en', 'finding:id,number', 'decider:id,name'])
            ->where('status', $status)
            ->when($filters['rule'] ?? null, fn (Builder $q, string $rule) => $q->where('rule_code', $rule))
            ->when($filters['severity'] ?? null, fn (Builder $q, string $severity) => $q->where('severity', $severity))
            ->when($filters['organization'] ?? null, fn (Builder $q, string $id) => $q->where('organization_id', $id))
            ->orderByDesc('last_seen_at')->orderBy('id');
        $settings = $this->access->settings();
        $openByRule = HrAuditObservation::query()->where('status', HrAuditStatus::OBSERVATION_OPEN)
            ->selectRaw('rule_code, count(*) as aggregate')->groupBy('rule_code')->pluck('aggregate', 'rule_code');

        return Inertia::render('modules/hr-audit/Observations', [
            'hrAuditCan' => $this->powers($user),
            'hrAuditFilters' => ['status' => $status, 'rule' => $filters['rule'] ?? '', 'severity' => $filters['severity'] ?? '', 'organization' => $filters['organization'] ?? ''],
            'hrAuditRules' => array_map(fn (string $code): array => [
                'code' => $code, 'open' => (int) ($openByRule[$code] ?? 0),
                'state' => (string) (($settings->checks_summary[$code]['state'] ?? null) ?: (in_array($code, $settings->disabledRules(), true) ? 'off' : 'never')),
            ], $codes),
            'hrAuditChecksRunAt' => $settings->checks_run_at?->toIso8601String(),
            'hrAuditObservations' => $query->paginate(25)->withQueryString()->through(fn (HrAuditObservation $o): array => $this->presenter->observation($o)),
        ]);
    }

    /** One observation: dismiss it with the reason, or pick the audit a finding is written in. */
    public function show(Request $request, HrAuditObservation $observation): Response
    {
        $user = $this->auditSide($request);
        $observation->loadMissing(['organization:id,name_en,name_am', 'employee:id,employee_number,full_name,name_en', 'finding:id,number', 'decider:id,name']);
        $own = $observation->employee_id !== null && $user->employee_id !== null && (string) $observation->employee_id === (string) $user->employee_id;
        $engagements = $observation->organization_id === null ? collect() : HrAuditEngagement::query()
            ->where('organization_id', $observation->organization_id)
            ->whereIn('status', [HrAuditStatus::ENGAGEMENT_FIELDWORK, HrAuditStatus::ENGAGEMENT_REPORTED])
            ->orderByDesc('created_at')->limit(20)->get()
            ->filter(fn (HrAuditEngagement $engagement): bool => $this->access->canWorkOn($user, $engagement));

        return Inertia::render('modules/hr-audit/ObservationAction', [
            'hrAuditObservation' => $this->presenter->observation($observation),
            'hrAuditCanDecide' => $observation->isOpen() && ! $own && ($this->access->canConduct($user) || $this->access->canManage($user)),
            'hrAuditEngagements' => $engagements->map(fn (HrAuditEngagement $e): array => ['id' => (string) $e->id, 'number' => $e->number, 'title' => $e->title, 'status' => $e->status])->values()->all(),
        ]);
    }

    public function dismiss(Request $request, HrAuditObservation $observation): RedirectResponse
    {
        $user = $this->auditSide($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']], [], $this->attributes());
        $this->observations->dismiss($user, $observation, $data['reason']);

        return redirect()->route('hr-audit.observations.index')->with('success', __('hr_audit::messages.flash.observation_dismissed'));
    }

    /** Runs the checks now, without waiting for the night. */
    public function run(Request $request): RedirectResponse
    {
        $summary = $this->observations->run($this->manager($request));
        $failed = count(array_filter($summary, static fn (array $row): bool => $row['state'] === 'failed'));

        return $failed > 0
            ? back()->with('error', __('hr_audit::messages.flash.checks_failed', ['count' => $failed]))
            : back()->with('success', __('hr_audit::messages.flash.checks_ran', ['count' => array_sum(array_column($summary, 'new'))]));
    }
}
