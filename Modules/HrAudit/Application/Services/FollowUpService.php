<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Services;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use Illuminate\Support\Carbon;
use Modules\HrAudit\Contracts\Data\HrAuditStatus;
use Modules\HrAudit\Domain\Models\HrAuditFinding;
use Modules\HrAudit\Domain\Models\HrAuditFindingEvent;

/**
 * The daily follow-up of findings that are late (ADR 0070): an answer not
 * given by its date, or a correction not reported by its date. The
 * institution is reminded every few days; past the escalation limit the
 * finding is marked escalated, once, and the heads of the audit unit are told.
 * Safe to run more than once a day: a reminder is sent only when the last one
 * is old enough, and the escalation mark is set by a guarded update.
 */
class FollowUpService
{
    public function __construct(
        private readonly HrAuditAccess $access,
        private readonly HrAuditNotifier $notifier,
        private readonly WriteAuditLogAction $audit,
    ) {}

    /** @return array{reminded: int, escalated: int} */
    public function run(): array
    {
        $settings = $this->access->settings();
        $today = now('Africa/Addis_Ababa')->toDateString();
        $remindBefore = now()->subDays(max(1, $settings->reminder_days));
        $result = ['reminded' => 0, 'escalated' => 0];

        HrAuditFinding::query()
            ->where(function ($where) use ($today): void {
                $where->where(fn ($late) => $late->where('status', HrAuditStatus::FINDING_ISSUED)->where('response_due_on', '<', $today))
                    ->orWhere(fn ($late) => $late->where('status', HrAuditStatus::FINDING_ACTION)->where('action_due_on', '<', $today));
            })
            ->orderBy('id')
            ->chunkById(200, function ($findings) use ($today, $remindBefore, $settings, &$result): void {
                foreach ($findings as $finding) {
                    $due = $finding->overdueSince($today);
                    if ($due === null) {
                        continue;
                    }
                    $awaitingAnswer = $finding->status === HrAuditStatus::FINDING_ISSUED;
                    if ($finding->last_reminded_at === null || $finding->last_reminded_at->lte($remindBefore)) {
                        $changed = HrAuditFinding::query()->whereKey($finding->id)->where('status', $finding->status)
                            ->where(fn ($where) => $where->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<=', $remindBefore))
                            ->update(['last_reminded_at' => now()]);
                        if ($changed === 1) {
                            $this->notifier->toInstitution($finding, $awaitingAnswer ? 'response_overdue' : 'action_overdue');
                            $result['reminded']++;
                        }
                    }
                    $lateDays = (int) Carbon::parse($due)->diffInDays(Carbon::parse($today));
                    if ($finding->escalated_at === null && $lateDays >= $settings->escalation_days) {
                        $changed = HrAuditFinding::query()->whereKey($finding->id)->whereNull('escalated_at')->update(['escalated_at' => now()]);
                        if ($changed === 1) {
                            HrAuditFindingEvent::query()->create([
                                'finding_id' => $finding->id, 'event' => 'escalated', 'from_status' => $finding->status, 'to_status' => $finding->status,
                                'side' => HrAuditStatus::SIDE_AUDITOR, 'actor_id' => null,
                            ]);
                            $this->audit->execute(AuditEventType::HrAuditFindingEscalated, null, $finding, (string) $finding->organization_id, null, [
                                'number' => $finding->number, 'late_days' => $lateDays,
                            ]);
                            $this->notifier->toAuditHeads($finding, 'finding_escalated');
                            $result['escalated']++;
                        }
                    }
                }
            });

        return $result;
    }
}
