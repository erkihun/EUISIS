<?php

declare(strict_types=1);

namespace Modules\HrAudit\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditEngagement;
use Modules\HrAudit\Domain\Models\HrAuditFinding;
use Modules\HrAudit\Domain\Models\HrAuditObservation;

/**
 * The first page of the human resource audit (ADR 0070): the figures of the
 * reader's side. The audit side sees the audits, every finding and the
 * automatic checks; an institution sees the findings issued to it; a leader
 * with an unrestricted scope sees the issued findings of every institution.
 */
class OverviewController extends HrAuditController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $powers = $this->powers($user);
        $idle = $this->access->auditRoleIdle($user);
        abort_unless($powers['findings'] || $powers['settings'] || $idle, 403);
        $today = $this->today();
        $auditSide = $powers['audit_side'];

        $findings = fn () => $this->access->constrainFindings(HrAuditFinding::query(), $user);
        $byStatus = $powers['findings']
            ? $findings()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status')->map(fn ($n): int => (int) $n)->all()
            : [];
        $bySeverity = $powers['findings']
            ? $findings()->whereIn('status', HrAuditStatus::FINDING_OPEN)->selectRaw('severity, count(*) as aggregate')->groupBy('severity')
                ->pluck('aggregate', 'severity')->map(fn ($n): int => (int) $n)->all()
            : [];
        $overdue = fn () => $findings()->where(function ($where) use ($today): void {
            $where->where(fn ($late) => $late->where('status', HrAuditStatus::FINDING_ISSUED)->where('response_due_on', '<', $today))
                ->orWhere(fn ($late) => $late->where('status', HrAuditStatus::FINDING_ACTION)->where('action_due_on', '<', $today));
        });
        $byInstitution = $powers['findings']
            ? $findings()->whereIn('hr_audit_findings.status', HrAuditStatus::FINDING_OPEN)
                ->join('organizations', 'organizations.id', '=', 'hr_audit_findings.organization_id')
                ->selectRaw('organizations.id as id, organizations.name_en as name_en, organizations.name_am as name_am, count(*) as aggregate')
                ->groupBy('organizations.id', 'organizations.name_en', 'organizations.name_am')
                ->orderByDesc('aggregate')->orderBy('organizations.name_en')->limit(10)->get()
                ->map(fn ($row): array => ['id' => (string) $row->id, 'name_en' => $row->name_en, 'name_am' => $row->name_am, 'open' => (int) $row->aggregate])->all()
            : [];

        return Inertia::render('modules/hr-audit/Overview', [
            'hrAuditCan' => $powers,
            'hrAuditState' => [
                'unit_chosen' => $this->access->unitChosen(),
                'role_idle' => $idle,
                'checks_run_at' => $auditSide ? $this->access->settings()->checks_run_at?->toIso8601String() : null,
            ],
            'hrAuditFigures' => [
                'findings_by_status' => $byStatus,
                'open_by_severity' => $bySeverity,
                'overdue' => $powers['findings'] ? $overdue()->count() : 0,
                'escalated' => $powers['findings'] ? $findings()->whereIn('status', HrAuditStatus::FINDING_OPEN)->whereNotNull('escalated_at')->count() : 0,
                'repeat_open' => $powers['findings'] ? $findings()->whereIn('status', HrAuditStatus::FINDING_OPEN)->whereNotNull('repeat_of_id')->count() : 0,
                'engagements_by_status' => $auditSide
                    ? HrAuditEngagement::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status')->map(fn ($n): int => (int) $n)->all()
                    : null,
                'observations_open' => $auditSide ? HrAuditObservation::query()->where('status', HrAuditStatus::OBSERVATION_OPEN)->count() : null,
                'open_by_institution' => $byInstitution,
            ],
            'hrAuditOverdue' => $powers['findings']
                ? $overdue()->with(['organization:id,name_en,name_am', 'engagement:id,number'])->orderBy('response_due_on')->orderBy('action_due_on')->limit(10)->get()
                    ->map(fn (HrAuditFinding $finding): array => $this->presenter->findingRow($finding, $today))->all()
                : [],
        ]);
    }
}
