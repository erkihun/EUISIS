<?php

namespace Modules\IdCards\Application\Services;

use App\Models\User;
use App\Notifications\EmployeePortalNotification;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Modules\IdCards\Domain\Models\IdCard;

class EmployeePortalNotifier
{
    /** Permissions that let an officer reprint a card (IdCardPolicy::reprint). */
    private const REPRINT_PERMISSIONS = ['id-cards.print', 'cards.manage'];

    /**
     * Tell the card owner and the officers who may reprint it. Candidates are
     * the owner plus accounts that can reprint at all — never every active
     * user — walked in chunks, each still passing the scoped policy check;
     * delivery is queued (EmployeePortalNotification is ShouldQueue).
     */
    public function reprint(IdCard $card): void
    {
        $settings = app(SystemSettingsService::class);
        $card->loadMissing('employee');

        $candidates = User::query()
            ->where('status', 'active')
            ->where(fn (Builder $query) => $query
                ->where('employee_id', $card->employee_id)
                ->orWhere(fn (Builder $fallback) => $fallback
                    ->whereNull('employee_id')
                    ->where('employee_link_locked', false)
                    ->where('email', $card->employee?->email))
                ->orWhereHas('permissions', fn (Builder $p) => $p->whereIn('name', self::REPRINT_PERMISSIONS))
                ->orWhereHas('roles', fn (Builder $r) => $r
                    ->where('name', 'Super Admin')
                    ->orWhereHas('permissions', fn (Builder $p) => $p->whereIn('name', self::REPRINT_PERMISSIONS))));

        $candidates->chunkById(200, function ($users) use ($card, $settings): void {
            foreach ($users as $user) {
                $this->notify($user, $card, $settings);
            }
        });
    }

    /** Tell the holder that the card ends soon (ADR 0074, `id-cards:expire`). */
    public function cardExpiring(IdCard $card): void
    {
        $this->notifyHolder($card, 'card_expiring');
    }

    /** Tell the holder that the card has expired and a renewal can be asked for. */
    public function cardExpired(IdCard $card): void
    {
        $this->notifyHolder($card, 'card_expired');
    }

    /** The holder's own account only: officers see ending cards in their lists. */
    private function notifyHolder(IdCard $card, string $kind): void
    {
        $settings = app(SystemSettingsService::class);
        $card->loadMissing('employee');
        $params = ['date' => $card->expires_at?->toDateString()];

        User::query()
            ->where('status', 'active')
            ->where(fn (Builder $query) => $query
                ->where('employee_id', $card->employee_id)
                ->orWhere(fn (Builder $fallback) => $fallback
                    ->whereNull('employee_id')
                    ->where('employee_link_locked', false)
                    ->whereNotNull('email')
                    ->where('email', $card->employee?->email)))
            ->chunkById(200, function ($users) use ($card, $settings, $kind, $params): void {
                foreach ($users as $user) {
                    $this->notify($user, $card, $settings, $kind, $params);
                }
            });
    }

    /**
     * @param  string|null  $kind  A notice for the holder alone; null is the reprint notice, worded by who reads it.
     * @param  array<string, mixed>  $params
     */
    private function notify(User $user, IdCard $card, SystemSettingsService $settings, ?string $kind = null, array $params = []): void
    {
        $owner = $user->employee_id === $card->employee_id
            || ($user->employee_id === null && ! $user->employee_link_locked && $card->employee?->email !== null && $user->email === $card->employee->email);
        if (! $owner && ($kind !== null || ! $user->can('reprint', $card))) {
            return;
        }

        $channels = [];
        $preferences = $owner ? ($card->employee->notification_preferences ?? []) : [];
        if ($settings->get('notifications', 'database_notifications_enabled', true)) {
            $channels[] = 'database';
        }
        if ($settings->get('notifications', 'email_notifications_enabled', false) && ($preferences['email'] ?? true)) {
            $channels[] = 'mail';
        }

        foreach ($channels as $channel) {
            try {
                $user->notify((new EmployeePortalNotification($kind ?? ($owner ? 'employee_notice' : 'officer_notice'), [$channel], $params))
                    ->locale($owner ? $card->employee->preferred_language : app()->getLocale()));
            } catch (\Throwable) {
                Log::warning('Employee portal notification delivery failed', ['user_id' => $user->id, 'channel' => $channel]);
            }
        }
    }
}
