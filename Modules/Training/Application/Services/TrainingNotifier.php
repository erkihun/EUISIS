<?php

declare(strict_types=1);

namespace Modules\Training\Application\Services;

use App\Models\Organization;
use App\Models\User;
use App\Services\Employees\EmployeeUserResolver;
use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Support\Facades\Log;
use Modules\Training\Application\Notifications\TrainingNotification;
use Modules\Training\Domain\Models\TrainingNeed;
use Modules\Training\Domain\Models\TrainingParticipant;
use Modules\Training\Domain\Models\TrainingRound;
use Modules\Training\Domain\Models\TrainingSession;
use Throwable;

/** Sends the training notices. Channels follow the platform's notification settings; a failed notice never undoes the action. */
class TrainingNotifier
{
    private const BROADCAST_LIMIT = 500;

    public function __construct(
        private readonly SystemSettingsService $settings,
        private readonly EmployeeUserResolver $users,
    ) {}

    /** To every officer who may send needs: the round is open. */
    public function roundOpened(TrainingRound $round, User $actor): void
    {
        $params = ['title' => $round->title, 'date' => $round->closes_on->toDateString()];
        foreach ($this->holders('training.needs.manage', $actor) as $user) {
            $this->send($user, 'round_opened', $params, 'training.needs.index', []);
        }
    }

    /** To the training unit: an institution sent its needs. */
    public function needsSubmitted(TrainingRound $round, Organization $organization, User $actor): void
    {
        $params = ['title' => $round->title, 'institution_en' => (string) $organization->name_en, 'institution_am' => (string) $organization->name_am];
        foreach ($this->holders('training.manage', $actor) as $user) {
            $this->send($user, 'needs_submitted', $params, 'training.rounds.show', [$round->id]);
        }
    }

    /** To the officer who sent it: accepted, returned or declined. */
    public function needDecided(TrainingNeed $need): void
    {
        if ($need->submitted_by === null) {
            return;
        }
        $this->send(User::query()->find($need->submitted_by), 'need_'.$need->status, ['title' => $need->title],
            'training.needs.round', [$need->round_id, 'organization' => $need->organization_id]);
    }

    /** To the employee: confirmed for a session. */
    public function invited(TrainingParticipant $participant): void
    {
        $this->toParticipant($participant, 'invited');
    }

    /** To the employee: the session was cancelled. */
    public function sessionCancelled(TrainingParticipant $participant): void
    {
        $this->toParticipant($participant, 'session_cancelled');
    }

    /** To the employee who finished: the training is on their record; their opinion is asked. */
    public function completed(TrainingParticipant $participant): void
    {
        $this->toParticipant($participant, 'completed');
    }

    private function toParticipant(TrainingParticipant $participant, string $kind): void
    {
        $participant->loadMissing(['employee', 'session.program']);
        $session = $participant->session;
        if ($participant->employee === null || ! $session instanceof TrainingSession) {
            return;
        }
        $this->send($this->users->userFor($participant->employee), $kind, [
            'title' => (string) $session->program?->title,
            'date' => $session->starts_on->toDateString(),
            'venue' => $session->venue,
        ], 'employee.training.index', []);
    }

    /** @return iterable<User> */
    private function holders(string $permission, User $except): iterable
    {
        try {
            return User::permission($permission)->where('status', 'active')->whereKeyNot($except->getKey())->limit(self::BROADCAST_LIMIT)->get();
        } catch (Throwable $exception) {
            Log::warning('Training notification holders lookup failed', ['permission' => $permission, 'exception' => $exception->getMessage()]);

            return [];
        }
    }

    /**
     * @param  array<string, string>  $params
     * @param  array<int|string, string>  $routeParams
     */
    private function send(?User $user, string $kind, array $params, string $routeName, array $routeParams): void
    {
        $channels = $this->channelsFor($user);
        if ($user === null || $channels === []) {
            return;
        }
        try {
            $user->notify(new TrainingNotification($kind, $params, $routeName, $routeParams, $channels));
        } catch (Throwable $exception) {
            Log::warning('Training notification failed', ['kind' => $kind, 'user_id' => $user->getKey(), 'exception' => $exception->getMessage()]);
        }
    }

    /** @return array<int, string> */
    private function channelsFor(?User $user): array
    {
        if ($user === null || $user->status !== 'active') {
            return [];
        }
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
