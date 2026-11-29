<?php

declare(strict_types=1);

namespace Modules\Grievance\Application\Services;

use App\Contracts\SmsGateway;
use App\Models\Employee;
use App\Models\User;
use App\Services\Branding\BrandingService;
use App\Services\Employees\EmployeeUserResolver;
use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Grievance\Application\Notifications\CommitteeMembershipNotification;
use Modules\Grievance\Domain\Models\GrievanceCommittee;
use Modules\Grievance\Domain\Models\GrievanceCommitteeMember;
use Throwable;

/**
 * Tells members about their own seat (ADR 0043), through the platform's
 * notification switches: in the system (bell and My Notifications), by email
 * when email notifications are on and the account has an address, and by a
 * short SMS when SMS notifications are on, a gateway is configured and the
 * employee has a phone. Sent after the surrounding transaction commits, so a
 * refused change tells nobody.
 */
final class CommitteeMembershipNotifier
{
    public function __construct(
        private readonly SystemSettingsService $settings,
        private readonly EmployeeUserResolver $accounts,
        private readonly SmsGateway $sms,
    ) {}

    /** A member was registered: appointed if the committee already works, otherwise named and awaiting approval. */
    public function memberAdded(GrievanceCommittee $committee, GrievanceCommitteeMember $member): void
    {
        $this->notify($committee, $member, $committee->status === 'active' ? 'appointed' : 'named_pending');
    }

    /** The committee was approved: every member serving today is told it now works. */
    public function committeeApproved(GrievanceCommittee $committee): void
    {
        foreach ($committee->members()->servingOn(now())->with('employee')->get() as $member) {
            $this->notify($committee, $member, 'committee_approved');
        }
    }

    public function memberEnded(GrievanceCommittee $committee, GrievanceCommitteeMember $member): void
    {
        $this->notify($committee, $member, 'term_ended');
    }

    private function notify(GrievanceCommittee $committee, GrievanceCommitteeMember $member, string $kind): void
    {
        $employee = $member->relationLoaded('employee') ? $member->employee : $member->employee()->first();
        if (! $employee instanceof Employee) {
            return;
        }
        $nameEn = (string) $committee->name_en;
        $nameAm = $committee->name_am;
        $role = $member->roleEnum()->value;

        DB::afterCommit(function () use ($employee, $kind, $nameEn, $nameAm, $role): void {
            try {
                $user = $this->accounts->userFor($employee);
                $channels = $user instanceof User ? $this->channels($user) : [];
                if ($user instanceof User && $channels !== []) {
                    $user->notify(new CommitteeMembershipNotification($kind, $nameEn, $nameAm, $role, $channels));
                }
                $phone = trim((string) $employee->phone);
                if ($phone !== '' && $this->enabled('sms_notifications_enabled') && $this->sms->isConfigured()) {
                    $locale = (string) config('app.locale', 'am');
                    $text = CommitteeMembershipNotification::render(['kind' => $kind, 'committee_name_en' => $nameEn, 'committee_name_am' => $nameAm, 'role' => $role], $locale);
                    $this->sms->send($phone, app(BrandingService::class)->brandName().': '.$text['message']);
                }
            } catch (Throwable $exception) {
                Log::warning('Committee membership notification failed', ['kind' => $kind, 'exception' => $exception->getMessage()]);
            }
        });
    }

    /** @return list<string> */
    private function channels(User $user): array
    {
        $channels = [];
        if ($this->enabled('database_notifications_enabled', true)) {
            $channels[] = 'database';
        }
        if ($this->enabled('email_notifications_enabled') && $user->email) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    private function enabled(string $key, bool $default = false): bool
    {
        return filter_var($this->settings->get(SystemSettingsRegistry::GROUP_NOTIFICATIONS, $key, $default), FILTER_VALIDATE_BOOLEAN);
    }
}
