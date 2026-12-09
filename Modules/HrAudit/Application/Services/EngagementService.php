<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\HrAudit\Application\Support\NumberSeries;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditChecklistItem;
use Modules\HrAudit\Domain\Models\HrAuditEngagement;
use Modules\HrAudit\Domain\Models\HrAuditEngagementCheck;
use Modules\HrAudit\Domain\Models\HrAuditEngagementMember;
use Modules\HrAudit\Domain\Models\HrAuditFinding;
use Modules\HrAudit\Domain\Models\HrAuditFindingEvent;
use Modules\HrAudit\Domain\Models\HrAuditPlan;
use Modules\HrAudit\Domain\Models\HrAuditSample;

/**
 * The audit unit's work on plans and audits (ADR 0070): the yearly plan, an
 * audit from opening to closing, its team, its checklist and its sample.
 * Every step is checked against HrAuditAccess by the caller and checked again
 * here where the state decides, and written to the audit log.
 */
class EngagementService
{
    /** The most employees one draw adds, and the most one audit holds. */
    public const SAMPLE_DRAW_MAX = 100;

    public const SAMPLE_TOTAL_MAX = 500;

    public function __construct(
        private readonly HrAuditAccess $access,
        private readonly WriteAuditLogAction $audit,
        private readonly HrAuditNotifier $notifier,
    ) {}

    /** @param array{fiscal_year: int, title: string, note?: ?string} $data */
    public function savePlan(User $actor, ?HrAuditPlan $plan, array $data): HrAuditPlan
    {
        $this->must($this->access->canManage($actor), 'plan', 'not_allowed');
        if ($plan !== null && $plan->isApproved()) {
            $this->fail('plan', 'plan_approved_locked');
        }
        $taken = HrAuditPlan::query()->where('fiscal_year', $data['fiscal_year'])
            ->when($plan !== null, fn ($query) => $query->whereKeyNot($plan->id))->exists();
        if ($taken) {
            $this->fail('fiscal_year', 'plan_year_taken');
        }

        $values = ['fiscal_year' => $data['fiscal_year'], 'title' => $data['title'], 'note' => $data['note'] ?? null, 'updated_by' => $actor->id];
        if ($plan === null) {
            $plan = HrAuditPlan::query()->create([...$values, 'status' => HrAuditStatus::PLAN_DRAFT, 'created_by' => $actor->id]);
        } else {
            $plan->update($values);
        }
        $this->audit->execute(AuditEventType::HrAuditPlanSaved, $actor, $plan, null, null, ['fiscal_year' => $plan->fiscal_year, 'title' => $plan->title]);

        return $plan;
    }

    public function approvePlan(User $actor, HrAuditPlan $plan): HrAuditPlan
    {
        $this->must($this->access->canManage($actor), 'plan', 'not_allowed');
        $changed = HrAuditPlan::query()->whereKey($plan->id)->where('status', HrAuditStatus::PLAN_DRAFT)
            ->update(['status' => HrAuditStatus::PLAN_APPROVED, 'approved_by' => $actor->id, 'approved_at' => now(), 'updated_by' => $actor->id]);
        if ($changed === 0) {
            $this->fail('plan', 'plan_already_approved');
        }
        $plan->refresh();
        $this->audit->execute(AuditEventType::HrAuditPlanApproved, $actor, $plan, null, null, ['fiscal_year' => $plan->fiscal_year]);

        return $plan;
    }

    /**
     * Opens an audit. A regular or follow-up audit belongs to an approved
     * plan; a special audit stands outside the plan and says why.
     *
     * @param  array<string, mixed>  $data
     */
    public function open(User $actor, array $data): HrAuditEngagement
    {
        $this->must($this->access->canManage($actor), 'engagement', 'not_allowed');
        $values = $this->engagementValues($data);

        $engagement = NumberSeries::create(HrAuditEngagement::class, 'HA', [
            ...$values, 'status' => HrAuditStatus::ENGAGEMENT_PLANNED, 'created_by' => $actor->id, 'updated_by' => $actor->id,
        ]);
        $this->audit->execute(AuditEventType::HrAuditEngagementOpened, $actor, $engagement, (string) $engagement->organization_id, null, [
            'number' => $engagement->number, 'type' => $engagement->type, 'areas' => $engagement->areaList(),
        ]);

        return $engagement;
    }

    /** @param array<string, mixed> $data */
    public function change(User $actor, HrAuditEngagement $engagement, array $data): HrAuditEngagement
    {
        $this->must($this->access->canManage($actor), 'engagement', 'not_allowed');
        if (! $engagement->isPlanned()) {
            $this->fail('engagement', 'engagement_not_planned');
        }
        $engagement->update([...$this->engagementValues($data), 'updated_by' => $actor->id]);
        $this->audit->execute(AuditEventType::HrAuditEngagementChanged, $actor, $engagement, (string) $engagement->organization_id, null, [
            'number' => $engagement->number, 'areas' => $engagement->areaList(),
        ]);

        return $engagement;
    }

    /**
     * Sets the team: staff of the audit unit who hold the conduct permission,
     * exactly one of them the lead.
     *
     * @param  array<int, int>  $userIds
     */
    public function setTeam(User $actor, HrAuditEngagement $engagement, array $userIds, int $leadId): void
    {
        $this->must($this->access->canManage($actor), 'team', 'not_allowed');
        if (in_array($engagement->status, [HrAuditStatus::ENGAGEMENT_CLOSED, HrAuditStatus::ENGAGEMENT_CANCELLED], true)) {
            $this->fail('team', 'engagement_finished');
        }
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($userIds === [] || ! in_array($leadId, $userIds, true)) {
            $this->fail('lead', 'team_needs_lead');
        }
        $staff = $this->access->auditStaffUsers()->whereIn('users.id', $userIds)->get();
        $eligible = $staff->filter(fn (User $user): bool => $user->can('hr_audit.conduct'))->pluck('id')->map(fn ($id): int => (int) $id)->all();
        if (array_diff($userIds, $eligible) !== []) {
            $this->fail('members', 'team_member_not_auditor');
        }

        DB::transaction(function () use ($actor, $engagement, $userIds, $leadId): void {
            HrAuditEngagementMember::query()->where('engagement_id', $engagement->id)->whereNotIn('user_id', $userIds)->delete();
            foreach ($userIds as $userId) {
                HrAuditEngagementMember::query()->updateOrCreate(
                    ['engagement_id' => $engagement->id, 'user_id' => $userId],
                    ['is_lead' => $userId === $leadId, 'added_by' => $actor->id],
                );
            }
        });
        $this->access->forgetSettings();
        $this->audit->execute(AuditEventType::HrAuditTeamChanged, $actor, $engagement, (string) $engagement->organization_id, null, [
            'number' => $engagement->number, 'members' => $userIds, 'lead' => $leadId,
        ]);
    }

    /**
     * Fieldwork begins: the checklist of the audit's areas is copied in as it
     * reads today, so later edits of the checklist do not rewrite this audit.
     *
     * @param  array{notice_reference: string, notified_on: string}  $data
     */
    public function start(User $actor, HrAuditEngagement $engagement, array $data): HrAuditEngagement
    {
        $this->must($this->access->canLead($actor, $engagement), 'engagement', 'not_allowed');
        if (! HrAuditEngagementMember::query()->where('engagement_id', $engagement->id)->where('is_lead', true)->exists()) {
            $this->fail('engagement', 'start_needs_team');
        }

        DB::transaction(function () use ($actor, $engagement, $data): void {
            $changed = HrAuditEngagement::query()->whereKey($engagement->id)->where('status', HrAuditStatus::ENGAGEMENT_PLANNED)->update([
                'status' => HrAuditStatus::ENGAGEMENT_FIELDWORK, 'notice_reference' => $data['notice_reference'], 'notified_on' => $data['notified_on'],
                'started_at' => now(), 'started_by' => $actor->id, 'updated_by' => $actor->id, 'updated_at' => now(),
            ]);
            if ($changed === 0) {
                $this->fail('engagement', 'engagement_not_planned');
            }
            $items = HrAuditChecklistItem::query()->where('is_active', true)->whereIn('area', $engagement->areaList())
                ->orderBy('sort_order')->orderBy('code')->get();
            foreach ($items as $item) {
                HrAuditEngagementCheck::query()->create([
                    'engagement_id' => $engagement->id, 'checklist_item_id' => $item->id, 'area' => $item->area, 'code' => $item->code,
                    'text_en' => $item->text_en, 'text_am' => $item->text_am, 'legal_reference' => $item->legal_reference,
                    'sort_order' => $item->sort_order, 'result' => HrAuditStatus::CHECK_PENDING,
                ]);
            }
        });
        $engagement->refresh();
        $this->audit->execute(AuditEventType::HrAuditEngagementStarted, $actor, $engagement, (string) $engagement->organization_id, null, [
            'number' => $engagement->number, 'notice_reference' => $engagement->notice_reference,
        ]);

        return $engagement;
    }

    /** @param array{result: string, sample_size?: ?int, exceptions_count?: ?int, note?: ?string} $data */
    public function recordCheck(User $actor, HrAuditEngagementCheck $check, array $data): HrAuditEngagementCheck
    {
        $engagement = $check->engagement;
        $this->must($engagement !== null && $this->access->canWorkOn($actor, $engagement), 'check', 'not_allowed');
        if (! $engagement->inFieldwork()) {
            $this->fail('check', 'engagement_not_fieldwork');
        }
        $sample = $data['sample_size'] ?? null;
        $exceptions = $data['exceptions_count'] ?? null;
        if ($sample !== null && $exceptions !== null && $exceptions > $sample) {
            $this->fail('exceptions_count', 'exceptions_over_sample');
        }
        if ($data['result'] === HrAuditStatus::CHECK_NON_COMPLIANT && trim((string) ($data['note'] ?? '')) === '') {
            $this->fail('note', 'check_note_required');
        }
        $check->update([
            'result' => $data['result'], 'sample_size' => $sample, 'exceptions_count' => $exceptions, 'note' => $data['note'] ?? null,
            'checked_by' => $actor->id, 'checked_at' => now(),
        ]);
        $this->audit->execute(AuditEventType::HrAuditCheckRecorded, $actor, $check, (string) $engagement->organization_id, null, [
            'number' => $engagement->number, 'code' => $check->code, 'result' => $check->result,
        ]);

        return $check;
    }

    /**
     * Draws employees of the audited institution at random for review, among
     * those not drawn yet. Returns how many were added.
     */
    public function drawSample(User $actor, HrAuditEngagement $engagement, int $size): int
    {
        $this->must($this->access->canWorkOn($actor, $engagement), 'size', 'not_allowed');
        if (! $engagement->inFieldwork()) {
            $this->fail('size', 'engagement_not_fieldwork');
        }
        $held = HrAuditSample::query()->where('engagement_id', $engagement->id)->count();
        $size = min($size, self::SAMPLE_DRAW_MAX, self::SAMPLE_TOTAL_MAX - $held);
        if ($size < 1) {
            $this->fail('size', 'sample_full');
        }

        $employees = Employee::query()
            ->where('employees.status', '!=', EmployeeStatus::Draft->value)
            ->whereIn('employees.current_assignment_id', EmployeeAssignment::query()->select('id')->where('organization_id', $engagement->organization_id))
            ->whereNotIn('employees.id', HrAuditSample::query()->select('employee_id')->where('engagement_id', $engagement->id)->whereNotNull('employee_id'))
            // An auditor never reviews their own record.
            ->when($actor->employee_id !== null, fn ($query) => $query->where('employees.id', '!=', $actor->employee_id))
            ->inRandomOrder()->limit($size)
            ->get(['employees.id', 'employees.employee_number', 'employees.full_name', 'employees.name_en']);
        if ($employees->isEmpty()) {
            $this->fail('size', 'sample_nobody_left');
        }

        DB::transaction(function () use ($actor, $engagement, $employees): void {
            foreach ($employees as $employee) {
                HrAuditSample::query()->firstOrCreate(
                    ['engagement_id' => $engagement->id, 'employee_id' => $employee->id],
                    [
                        'employee_number' => $employee->employee_number,
                        'employee_name' => (string) ($employee->full_name ?: $employee->name_en ?: $employee->employee_number),
                        'outcome' => HrAuditStatus::SAMPLE_PENDING, 'drawn_by' => $actor->id,
                    ],
                );
            }
        });
        $this->audit->execute(AuditEventType::HrAuditSampleDrawn, $actor, $engagement, (string) $engagement->organization_id, null, [
            'number' => $engagement->number, 'drawn' => $employees->count(),
        ]);

        return $employees->count();
    }

    /** @param array{outcome: string, note?: ?string} $data */
    public function reviewSample(User $actor, HrAuditSample $sample, array $data): HrAuditSample
    {
        $engagement = $sample->engagement;
        $this->must($engagement !== null && $this->access->canWorkOn($actor, $engagement), 'sample', 'not_allowed');
        if (! $engagement->inFieldwork()) {
            $this->fail('sample', 'engagement_not_fieldwork');
        }
        if ($sample->employee_id !== null && $actor->employee_id !== null && (string) $sample->employee_id === (string) $actor->employee_id) {
            $this->fail('sample', 'own_record');
        }
        if ($data['outcome'] === HrAuditStatus::SAMPLE_EXCEPTION && trim((string) ($data['note'] ?? '')) === '') {
            $this->fail('note', 'sample_note_required');
        }
        $sample->update(['outcome' => $data['outcome'], 'note' => $data['note'] ?? null, 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
        $this->audit->execute(AuditEventType::HrAuditSampleReviewed, $actor, $sample, (string) $engagement->organization_id, null, [
            'number' => $engagement->number, 'employee_id' => $sample->employee_id, 'outcome' => $sample->outcome,
        ]);

        return $sample;
    }

    /**
     * The findings go to the institution: the checklist and the sample are
     * complete, every draft is issued with the date an answer is due.
     *
     * @param  array{summary: string, response_due_on: string}  $data
     */
    public function report(User $actor, HrAuditEngagement $engagement, array $data): HrAuditEngagement
    {
        $this->must($this->access->canLead($actor, $engagement), 'engagement', 'not_allowed');
        if (! $engagement->inFieldwork()) {
            $this->fail('engagement', 'engagement_not_fieldwork');
        }
        if (HrAuditEngagementCheck::query()->where('engagement_id', $engagement->id)->where('result', HrAuditStatus::CHECK_PENDING)->exists()) {
            $this->fail('engagement', 'report_checks_pending');
        }
        if (HrAuditSample::query()->where('engagement_id', $engagement->id)->where('outcome', HrAuditStatus::SAMPLE_PENDING)->exists()) {
            $this->fail('engagement', 'report_samples_pending');
        }
        if ($data['response_due_on'] <= $this->today()) {
            $this->fail('response_due_on', 'due_date_must_be_future');
        }

        $issued = DB::transaction(function () use ($actor, $engagement, $data): int {
            $changed = HrAuditEngagement::query()->whereKey($engagement->id)->where('status', HrAuditStatus::ENGAGEMENT_FIELDWORK)->update([
                'status' => HrAuditStatus::ENGAGEMENT_REPORTED, 'summary' => $data['summary'], 'response_due_on' => $data['response_due_on'],
                'reported_at' => now(), 'reported_by' => $actor->id, 'updated_by' => $actor->id, 'updated_at' => now(),
            ]);
            if ($changed === 0) {
                $this->fail('engagement', 'engagement_not_fieldwork');
            }
            $drafts = HrAuditFinding::query()->where('engagement_id', $engagement->id)->where('status', HrAuditStatus::FINDING_DRAFT)->lockForUpdate()->get();
            foreach ($drafts as $finding) {
                $finding->update([
                    'status' => HrAuditStatus::FINDING_ISSUED, 'issued_at' => now(), 'response_due_on' => $data['response_due_on'], 'updated_by' => $actor->id,
                ]);
                HrAuditFindingEvent::query()->create([
                    'finding_id' => $finding->id, 'event' => 'issued', 'from_status' => HrAuditStatus::FINDING_DRAFT,
                    'to_status' => HrAuditStatus::FINDING_ISSUED, 'side' => HrAuditStatus::SIDE_AUDITOR, 'actor_id' => $actor->id,
                ]);
            }

            return $drafts->count();
        });
        $engagement->refresh();
        $this->audit->execute(AuditEventType::HrAuditEngagementReported, $actor, $engagement, (string) $engagement->organization_id, null, [
            'number' => $engagement->number, 'findings_issued' => $issued, 'response_due_on' => $data['response_due_on'],
        ]);
        $this->notifier->reported($engagement, $issued);

        return $engagement;
    }

    /** The audit is over: nothing is left in draft and every finding is closed or withdrawn. */
    public function close(User $actor, HrAuditEngagement $engagement, ?string $note): HrAuditEngagement
    {
        $this->must($this->access->canManage($actor), 'engagement', 'not_allowed');
        if (! $engagement->isReported()) {
            $this->fail('engagement', 'engagement_not_reported');
        }
        $unfinished = HrAuditFinding::query()->where('engagement_id', $engagement->id)
            ->whereIn('status', [HrAuditStatus::FINDING_DRAFT, ...HrAuditStatus::FINDING_OPEN])->count();
        if ($unfinished > 0) {
            throw ValidationException::withMessages(['engagement' => __('hr_audit::messages.errors.close_findings_open', ['count' => $unfinished])]);
        }
        $changed = HrAuditEngagement::query()->whereKey($engagement->id)->where('status', HrAuditStatus::ENGAGEMENT_REPORTED)->update([
            'status' => HrAuditStatus::ENGAGEMENT_CLOSED, 'closure_note' => $note, 'closed_at' => now(), 'closed_by' => $actor->id,
            'updated_by' => $actor->id, 'updated_at' => now(),
        ]);
        if ($changed === 0) {
            $this->fail('engagement', 'engagement_not_reported');
        }
        $engagement->refresh();
        $this->audit->execute(AuditEventType::HrAuditEngagementClosed, $actor, $engagement, (string) $engagement->organization_id, null, ['number' => $engagement->number]);

        return $engagement;
    }

    /** Before anything was issued to the institution; the row and its working papers stay. */
    public function cancel(User $actor, HrAuditEngagement $engagement, string $reason): HrAuditEngagement
    {
        $this->must($this->access->canManage($actor), 'engagement', 'not_allowed');
        $changed = HrAuditEngagement::query()->whereKey($engagement->id)
            ->whereIn('status', [HrAuditStatus::ENGAGEMENT_PLANNED, HrAuditStatus::ENGAGEMENT_FIELDWORK])->update([
                'status' => HrAuditStatus::ENGAGEMENT_CANCELLED, 'cancel_reason' => $reason, 'cancelled_at' => now(), 'cancelled_by' => $actor->id,
                'updated_by' => $actor->id, 'updated_at' => now(),
            ]);
        if ($changed === 0) {
            $this->fail('engagement', 'cancel_too_late');
        }
        $engagement->refresh();
        $this->audit->execute(AuditEventType::HrAuditEngagementCancelled, $actor, $engagement, (string) $engagement->organization_id, null, [
            'number' => $engagement->number,
        ], $reason);

        return $engagement;
    }

    public function today(): string
    {
        return now('Africa/Addis_Ababa')->toDateString();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function engagementValues(array $data): array
    {
        $type = (string) $data['type'];
        $planId = $data['plan_id'] ?? null;
        if ($type === HrAuditStatus::TYPE_SPECIAL) {
            if (trim((string) ($data['special_reason'] ?? '')) === '') {
                $this->fail('special_reason', 'special_reason_required');
            }
        } else {
            $plan = $planId === null ? null : HrAuditPlan::query()->find($planId);
            if ($plan === null || ! $plan->isApproved()) {
                $this->fail('plan_id', 'plan_must_be_approved');
            }
        }
        if (! Organization::query()->whereKey($data['organization_id'])->where('status', 'active')->exists()) {
            $this->fail('organization_id', 'organization_not_active');
        }
        $areas = array_values(array_intersect(HrAuditStatus::AREAS, (array) $data['areas']));
        if ($areas === []) {
            $this->fail('areas', 'areas_required');
        }
        if ($data['period_to'] < $data['period_from']) {
            $this->fail('period_to', 'period_order');
        }
        if ($data['planned_end'] < $data['planned_start']) {
            $this->fail('planned_end', 'planned_order');
        }

        return [
            'plan_id' => $planId, 'organization_id' => $data['organization_id'], 'type' => $type, 'title' => $data['title'], 'areas' => $areas,
            'period_from' => $data['period_from'], 'period_to' => $data['period_to'], 'planned_start' => $data['planned_start'],
            'planned_end' => $data['planned_end'],
            'special_reason' => $type === HrAuditStatus::TYPE_SPECIAL ? $data['special_reason'] : null,
        ];
    }

    private function must(bool $allowed, string $field, string $error): void
    {
        if (! $allowed) {
            $this->fail($field, $error);
        }
    }

    private function fail(string $field, string $error): never
    {
        throw ValidationException::withMessages([$field => __("hr_audit::messages.errors.{$error}")]);
    }
}
