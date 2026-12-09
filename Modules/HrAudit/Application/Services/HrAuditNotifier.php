<?php

declare(strict_types=1);

namespace Modules\HrAudit\Application\Services;

use App\Backbone\Contracts\AccessScopeReader;
use App\Models\User;
use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Support\Facades\Log;
use Modules\HrAudit\Application\Notifications\HrAuditNotification;
use Modules\HrAudit\Domain\Models\HrAuditEngagement;
use Modules\HrAudit\Domain\Models\HrAuditEngagementMember;
use Modules\HrAudit\Domain\Models\HrAuditFinding;
use Throwable;

/**
 * Sends the audit notices (ADR 0070). Channels follow the platform's
 * notification settings. Called after the step is committed; a notice that
 * cannot be delivered never undoes the step.
 */
class HrAuditNotifier
{
    /** The most people one notice goes to on the institution's side. */
    private const HOLDERS = 25;

    public function __construct(
        private readonly SystemSettingsService $settings,
        private readonly AccessScopeReader $holders,
        private readonly HrAuditAccess $access,
    ) {}

    /** The audit was reported: tell those who answer for the institution how many findings wait. */
    public function reported(HrAuditEngagement $engagement, int $findings): void
    {
        if ($findings < 1) {
            return;
        }
        foreach ($this->institutionUsers((string) $engagement->organization_id) as $user) {
            $this->send($user, 'audit_reported', 'engagement', (string) $engagement->id, $engagement->number, $findings);
        }
    }

    /** To those who answer for the institution, except the employee the finding is about. */
    public function toInstitution(HrAuditFinding $finding, string $kind): void
    {
        foreach ($this->institutionUsers((string) $finding->organization_id) as $user) {
            if ($finding->employee_id !== null && (string) $user->employee_id === (string) $finding->employee_id) {
                continue;
            }
            $this->send($user, $kind, 'finding', (string) $finding->id, $finding->number, 1);
        }
    }

    /** To the auditors on the team of the finding's audit. */
    public function toAuditTeam(HrAuditFinding $finding, string $kind): void
    {
        $ids = HrAuditEngagementMember::query()->where('engagement_id', $finding->engagement_id)->pluck('user_id');
        foreach (User::query()->whereIn('id', $ids)->where('status', 'active')->get() as $user) {
            $this->send($user, $kind, 'finding', (string) $finding->id, $finding->number, 1);
        }
    }

    /** To the staff of the audit unit who lead it: a finding has waited past the escalation limit. */
    public function toAuditHeads(HrAuditFinding $finding, string $kind): void
    {
        foreach ($this->access->auditStaffUsers()->limit(200)->get() as $user) {
            if ($user->can('hr_audit.manage')) {
                $this->send($user, $kind, 'finding', (string) $finding->id, $finding->number, 1);
            }
        }
    }

    /** @return iterable<int, User> */
    private function institutionUsers(string $organizationId): iterable
    {
        $ids = array_map(static fn ($holder): int => $holder->userId, $this->holders->holdersFor('hr_audit.findings.respond', $organizationId, self::HOLDERS));

        return $ids === [] ? [] : User::query()->whereIn('id', $ids)->where('status', 'active')->get();
    }

    private function send(User $user, string $kind, string $subjectType, string $subjectId, string $reference, int $count): void
    {
        $channels = $this->channelsFor($user);
        if ($channels === []) {
            return;
        }
        try {
            $user->notify(new HrAuditNotification($kind, $subjectType, $subjectId, $reference, $count, $channels));
        } catch (Throwable $exception) {
            Log::warning('Human resource audit notification failed', ['subject' => $subjectId, 'kind' => $kind, 'exception' => $exception->getMessage()]);
        }
    }

    /** @return array<int, string> */
    private function channelsFor(User $user): array
    {
        $group = SystemSettingsRegistry::GROUP_NOTIFICATIONS;
        $channels = [];
        if (filter_var($this->settings->get($group, 'database_notifications_enabled', true), FILTER_VALIDATE_BOOLEAN)) {
            $channels[] = 'database';
        }
        if (filter_var($this->settings->get($group, 'email_notifications_enabled', false), FILTER_VALIDATE_BOOLEAN) && $user->email) {
            $channels[] = 'mail';
        }

        return $channels;
    }
}
