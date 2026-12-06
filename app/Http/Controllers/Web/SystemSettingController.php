<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Actions\Audit\WriteAuditLogAction;
use App\Actions\Settings\UpdateSystemSettingAction;
use App\Actions\SystemSettings\UpdateSystemSettingsGroupAction;
use App\Actions\SystemSettings\UploadSystemAssetAction;
use App\Contracts\SmsGateway;
use App\Enums\AuditEventType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\TestNotificationChannelRequest;
use App\Http\Requests\Settings\UpdateAppearanceSettingsRequest;
use App\Http\Requests\Settings\UpdateAssistantSettingsRequest;
use App\Http\Requests\Settings\UpdateEmailSettingsRequest;
use App\Http\Requests\Settings\UpdateFaydaSettingsRequest;
use App\Http\Requests\Settings\UpdateFieldWorkGpsSettingsRequest;
use App\Http\Requests\Settings\UpdateGeneralSettingsRequest;
use App\Http\Requests\Settings\UpdateIntelligenceSettingsRequest;
use App\Http\Requests\Settings\UpdateLocalizationSettingsRequest;
use App\Http\Requests\Settings\UpdateNotificationSettingsRequest;
use App\Http\Requests\Settings\UpdateSecuritySettingsRequest;
use App\Http\Requests\Settings\UpdateSituationRoomSettingsRequest;
use App\Http\Requests\Settings\UpdateSmsSettingsRequest;
use App\Http\Requests\Settings\UpdateTelegramSettingsRequest;
use App\Models\SystemSetting;
use App\Services\Identity\FaydaConnectionCheck;
use App\Services\Identity\FaydaKeyStore;
use App\Services\Identity\FaydaSettings;
use App\Services\Intelligence\AI\AiGateway;
use App\Services\Intelligence\AI\AiProviderCatalog;
use App\Services\Intelligence\AI\AiProviderFactory;
use App\Services\Intelligence\IntelligenceSettings;
use App\Services\SystemSettings\SystemSettingsPageNav;
use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;
use Throwable;

class SystemSettingController extends Controller
{
    public function __construct(
        private readonly SystemSettingsService $settingsService,
        private readonly UpdateSystemSettingsGroupAction $updateGroupAction,
        private readonly UploadSystemAssetAction $uploadSystemAssetAction,
        private readonly WriteAuditLogAction $writeAuditLogAction,
    ) {}

    public function index(): Response|RedirectResponse
    {
        $user = Auth::user();
        $nav = app(SystemSettingsPageNav::class);
        $canViewSettings = $nav->canViewSettings($user);
        abort_unless($canViewSettings || $nav->canViewWorkingDays($user), 403);

        // Working Days (ADR 0048): its tabs are pages of their own, drawn inside this page's frame.
        $tab = (string) request()->query('tab', '');
        if (isset(SystemSettingsPageNav::WORKING_DAYS_TABS[$tab])) {
            return to_route(SystemSettingsPageNav::WORKING_DAYS_TABS[$tab]);
        }
        // ID card settings are a page of the ID Cards module (ADR 0056); old links still arrive here.
        if ($tab === SystemSettingsRegistry::GROUP_ID_CARDS) {
            return to_route('id-cards.settings');
        }
        // Someone who keeps the work weeks or the holidays, but not the settings, has those tabs only.
        if (! $canViewSettings) {
            return to_route('working-days.calendar');
        }

        $groups = [];
        foreach ($nav->sectionsFor($user) as $group) {
            $fields = $this->settingsService->getGroupForAdmin($group);

            if ($group === SystemSettingsRegistry::GROUP_SECURITY) {
                // The legacy admin-only flag is enforced via backward-compat
                // mapping but is no longer editable — the role checklist below
                // replaces it.
                // The legacy shared default password is likewise read-only.
                $hidden = ['require_mfa_for_admins', 'default_password_enabled', 'default_password_hash'];
                $fields = array_values(array_filter(
                    $fields,
                    fn (array $field): bool => ! in_array($field['key'], $hidden, true),
                ));
            }

            $groups[$group] = [
                'fields' => $fields,
                // e.g. email → system-settings.manageEmail (the permission its update request checks).
                'can_manage' => $user?->can('system-settings.manage'.Str::studly($group)) ?? false,
            ];
        }

        return Inertia::render('SystemSettings/Index', [
            'settingGroups' => $groups,
            'emailInEffect' => isset($groups[SystemSettingsRegistry::GROUP_EMAIL]) ? $this->emailInEffect() : null,
            // Where the AI key, endpoint and model come from (never the key), and each provider's defaults.
            'aiInEffect' => isset($groups[SystemSettingsRegistry::GROUP_INTELLIGENCE])
                ? [...app(AiProviderFactory::class)->describe(), 'providers' => AiProviderCatalog::forUi()]
                : null,
            // Fayda (ADR 0058): what to register with the National ID Program, never the private key.
            'faydaInEffect' => isset($groups[SystemSettingsRegistry::GROUP_FAYDA]) ? $this->faydaInEffect() : null,
            'roles' => Role::query()
                ->withCount('users')
                ->orderBy('name')
                ->get(['id', 'name', 'guard_name'])
                ->map(fn (Role $role): array => [
                    'id' => (string) $role->id,
                    'name' => $role->name,
                    'guard_name' => $role->guard_name,
                    'users_count' => (int) $role->users_count,
                ])
                ->all(),
            'can' => [
                'view' => $user?->can('system-settings.view') ?? false,
                'update' => $user?->can('system-settings.update') ?? false,
                'manageGeneral' => $user?->can('system-settings.manageGeneral') ?? false,
                'manageLocalization' => $user?->can('system-settings.manageLocalization') ?? false,
                'manageNotifications' => $user?->can('system-settings.manageNotifications') ?? false,
                'manageEmail' => $user?->can('system-settings.manageEmail') ?? false,
                'manageSms' => $user?->can('system-settings.manageSms') ?? false,
                'manageTelegram' => $user?->can('system-settings.manageTelegram') ?? false,
                'manageFayda' => $user?->can('system-settings.manageFayda') ?? false,
                'manageSecurity' => $user?->can('system-settings.manageSecurity') ?? false,
                'manageAppearance' => $user?->can('system-settings.manageAppearance') ?? false,
                'manageFieldWorkGps' => $user?->can('system-settings.manageFieldWorkGps') ?? false,
                'manageSituationRoom' => $user?->can('system-settings.manageSituationRoom') ?? false,
                'manageIntelligence' => $user?->can('system-settings.manageIntelligence') ?? false,
                'clearCache' => $user?->can('system-settings.clearCache') ?? false,
                'testChannels' => $user?->can('system-settings.testNotificationChannels') ?? false,
                // Drives the API Management tab beside Security.
                'apiManagement' => $user?->can('api_management.view') ?? false,
                'integrations' => $user?->can('integrations.view') ?? false,
                // Drive the Working Days group (ADR 0048): pages of their own, linked from this page.
                'workWeeks' => $user?->can('work_weeks.view') ?? false,
                'publicHolidays' => $user?->can('public_holidays.viewAny') ?? false,
            ],
        ]);
    }

    public function updateGeneral(UpdateGeneralSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $assetKeys = ['identity_system_logo', 'favicon', 'seal', ...SystemSettingsRegistry::LOGIN_CARD_PHOTO_KEYS];
        $assets = collect($assetKeys)->mapWithKeys(fn (string $key): array => [$key => $request->file($key)])->all();
        $remove = array_values(array_unique($validated['remove_assets'] ?? []));

        foreach ([...$assetKeys, 'remove_assets'] as $key) {
            unset($validated[$key]);
        }

        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_GENERAL,
            $validated,
            $request->user(),
        );

        foreach ($assets as $key => $file) {
            if ($file !== null) {
                $this->uploadSystemAssetAction->execute($key, $file, $request->user());
            }
        }

        // A removed photo goes at once (consent can be withdrawn); a new upload in the same save wins.
        foreach ($remove as $key) {
            if ($assets[$key] === null) {
                $this->uploadSystemAssetAction->remove($key, $request->user());
            }
        }

        return back()->with('flash', ['message' => __('settings.messages.general_updated'), 'type' => 'success']);
    }

    public function updateLocalization(UpdateLocalizationSettingsRequest $request): RedirectResponse
    {
        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_LOCALIZATION,
            $request->validated(),
            $request->user(),
        );

        return back()->with('flash', ['message' => __('settings.messages.localization_updated'), 'type' => 'success']);
    }

    public function updateNotifications(UpdateNotificationSettingsRequest $request): RedirectResponse
    {
        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_NOTIFICATIONS,
            $request->validated(),
            $request->user(),
        );

        return back()->with('flash', ['message' => __('settings.messages.notifications_updated'), 'type' => 'success']);
    }

    public function updateEmail(UpdateEmailSettingsRequest $request): RedirectResponse
    {
        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_EMAIL,
            $request->safe()->except('clear'),
            $request->user(),
            $request->validated('clear') ?? [],
        );

        return back()->with('flash', ['message' => __('settings.messages.email_updated'), 'type' => 'success']);
    }

    public function updateSms(UpdateSmsSettingsRequest $request): RedirectResponse
    {
        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_SMS,
            $request->validated(),
            $request->user(),
        );

        return back()->with('flash', ['message' => __('settings.messages.sms_updated'), 'type' => 'success']);
    }

    public function updateTelegram(UpdateTelegramSettingsRequest $request): RedirectResponse
    {
        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_TELEGRAM,
            $request->validated(),
            $request->user(),
        );

        return back()->with('flash', ['message' => __('settings.messages.telegram_updated'), 'type' => 'success']);
    }

    public function updateFayda(UpdateFaydaSettingsRequest $request): RedirectResponse
    {
        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_FAYDA,
            $request->validated(),
            $request->user(),
        );

        return back()->with('flash', ['message' => __('settings.messages.fayda_updated'), 'type' => 'success']);
    }

    /** Create (or replace) this system's Fayda signing key; only the public half is ever shown. */
    public function generateFaydaKey(Request $request, FaydaKeyStore $keys): RedirectResponse
    {
        abort_unless($request->user()?->can('system-settings.manageFayda'), 403);

        $replaced = $keys->exists();
        $keys->generate();
        $this->writeAuditLogAction->execute(AuditEventType::SettingUpdated, $request->user(), null, null,
            newValues: ['group' => SystemSettingsRegistry::GROUP_FAYDA, 'signing_key' => $replaced ? 'replaced' : 'created', 'kid' => $keys->keyId()],
            request: $request);

        return back()->with('flash', ['message' => __($replaced ? 'settings.messages.fayda_key_replaced' : 'settings.messages.fayda_key_created'), 'type' => 'success']);
    }

    /** Run the Fayda connection checks; the results come back with the page. */
    public function checkFayda(Request $request, FaydaConnectionCheck $check): RedirectResponse
    {
        abort_unless($request->user()?->can('system-settings.manageFayda'), 403);

        $results = $check->run();
        $failed = collect($results)->where('ok', false)->count();

        return back()
            ->with('faydaCheck', $results)
            ->with('flash', [
                'message' => $failed === 0 ? __('settings.messages.fayda_check_passed') : __('settings.messages.fayda_check_failed', ['count' => $failed]),
                'type' => $failed === 0 ? 'success' : 'error',
            ]);
    }

    /** @return array<string, mixed> */
    private function faydaInEffect(): array
    {
        $settings = app(FaydaSettings::class);
        $keys = app(FaydaKeyStore::class);

        return [
            'enabled' => $settings->enabled(),
            'callback_url' => $settings->redirectUri(),
            'public_jwk' => $keys->publicJwk(),
            'check' => session('faydaCheck'),
        ];
    }

    public function updateSecurity(UpdateSecuritySettingsRequest $request): RedirectResponse
    {
        /*
         * The shared default password can no longer be configured: new and
         * reset accounts get unique generated one-time passwords. A hash that
         * was saved earlier stays only so accounts still on it are forced to
         * change at sign-in and cannot choose it again
         * (docs/password-security-policy.md, "Migration").
         */
        $validated = $request->validated();

        // Store role ids as strings so json round-trips are type-stable.
        $validated['mfa_required_role_ids'] = array_map(
            strval(...),
            array_values($validated['mfa_required_role_ids'] ?? []),
        );

        // Saving the new role-based MFA settings retires the legacy
        // admin-only flag (its backward-compat mapping stops applying).
        if (! array_key_exists('require_mfa_for_admins', $validated)) {
            $validated['require_mfa_for_admins'] = false;
        }

        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_SECURITY,
            $validated,
            $request->user(),
        );

        return back()->with('flash', ['message' => __('settings.messages.security_updated'), 'type' => 'success']);
    }

    public function updateAppearance(UpdateAppearanceSettingsRequest $request): RedirectResponse
    {
        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_APPEARANCE,
            $request->validated(),
            $request->user(),
        );

        return back()->with('flash', ['message' => __('settings.messages.appearance_updated'), 'type' => 'success']);
    }

    public function updateFieldWorkGps(UpdateFieldWorkGpsSettingsRequest $request): RedirectResponse
    {
        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_FIELD_WORK_GPS,
            $request->validated(),
            $request->user(),
        );

        return back()->with('flash', ['message' => __('settings.messages.field_work_gps_updated'), 'type' => 'success']);
    }

    public function updateSituationRoom(UpdateSituationRoomSettingsRequest $request): RedirectResponse
    {
        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_SITUATION_ROOM,
            $request->validated(),
            $request->user(),
        );

        return back()->with('flash', ['message' => __('settings.messages.situation_room_updated'), 'type' => 'success']);
    }

    public function updateAssistant(UpdateAssistantSettingsRequest $request): RedirectResponse
    {
        $this->updateGroupAction->execute(
            SystemSettingsRegistry::GROUP_ASSISTANT,
            $request->validated(),
            $request->user(),
        );

        return back()->with('flash', ['message' => __('settings.messages.assistant_updated'), 'type' => 'success']);
    }

    public function updateIntelligence(UpdateIntelligenceSettingsRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('clear');
        $clear = $request->validated('clear') ?? [];
        $message = 'intelligence_updated';

        // A key belongs to one provider: switching provider without typing a new key
        // removes the saved one, so it is never sent to the next provider (ADR 0041).
        $previous = (string) $this->settingsService->get(SystemSettingsRegistry::GROUP_INTELLIGENCE, 'ai_provider', 'none');
        $next = (string) ($data['ai_provider'] ?? $previous);
        if ($next !== $previous && trim((string) ($data['ai_api_key'] ?? '')) === '' && ! in_array('ai_api_key', $clear, true)
            && trim((string) $this->settingsService->get(SystemSettingsRegistry::GROUP_INTELLIGENCE, 'ai_api_key', '')) !== '') {
            $clear[] = 'ai_api_key';
            $message = 'intelligence_updated_key_removed';
        }

        $this->updateGroupAction->execute(SystemSettingsRegistry::GROUP_INTELLIGENCE, $data, $request->user(), $clear);

        return back()->with('flash', ['message' => __('settings.messages.'.$message), 'type' => 'success']);
    }

    /** "Test connection" for the saved AI provider: lists its models and asks for a one-word reply. */
    public function testAi(Request $request, AiGateway $gateway): RedirectResponse
    {
        abort_unless($request->user()?->can('system-settings.manageIntelligence'), 403);

        // Two provider calls (models, then a reply), each up to the AI timeout: room for both.
        $timeout = app(IntelligenceSettings::class)->aiTimeoutSeconds();
        @set_time_limit(max(60, $timeout * 2 + 30));

        $result = $gateway->testConnection();
        $this->writeAuditLogAction->execute(AuditEventType::NotificationChannelTested, $request->user(), null, null, newValues: [
            'channel' => 'ai_provider', 'provider' => $result['provider'], 'model' => $result['model'], 'delivered' => $result['ok'],
        ]);

        if ($result['ok']) {
            $message = __('settings.messages.ai_test_ok', ['model' => (string) $result['model'], 'ms' => $result['duration_ms'], 'reply' => (string) $result['reply']]);
            if ($result['model_listed'] === false) {
                $message .= ' '.__('settings.messages.ai_test_model_unlisted');
            }

            return back()->with('flash', ['message' => $message, 'type' => 'success']);
        }

        $reason = match ($result['error']) {
            'no_provider' => __('settings.messages.ai_test_no_provider'),
            'not_configured' => __('settings.messages.ai_test_not_configured', ['missing' => implode(', ', array_map(fn (string $m): string => __('settings.messages.ai_missing.'.$m), $result['missing']))]),
            'model_missing' => __('settings.messages.ai_test_model_missing', ['count' => (int) $result['models']]),
            default => __('settings.messages.ai_test_failed', ['error' => (string) $result['error']]),
        };

        return back()->with('flash', ['message' => $reason, 'type' => 'error']);
    }

    /** The saved provider's current model ids, for the settings page's model picker. */
    public function aiModels(Request $request, AiGateway $gateway): JsonResponse
    {
        abort_unless($request->user()?->can('system-settings.manageIntelligence'), 403);
        @set_time_limit(max(60, app(IntelligenceSettings::class)->aiTimeoutSeconds() + 30));

        return response()->json($gateway->listModels());
    }

    public function clearCache(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->can('system-settings.clearCache'), 403);
        $this->settingsService->clearCache();

        $this->writeAuditLogAction->execute(
            AuditEventType::SettingsCacheCleared,
            $request->user(),
            null,
            null,
            newValues: ['scope' => 'system_settings'],
        );

        return back()->with('flash', ['message' => __('settings.messages.cache_cleared'), 'type' => 'success']);
    }

    public function testEmail(TestNotificationChannelRequest $request): RedirectResponse
    {
        // The admin pressing the button is a sensible default recipient.
        $recipient = $request->validated('recipient')
            ?: $this->settingsService->get('email', 'email_test_recipient')
            ?: $request->user()?->email;

        // "log" accepts every message and delivers none.
        $mailer = (string) config('mail.default');

        return $this->handleTestChannelResult(
            $request,
            channel: 'email',
            target: is_string($recipient) ? $recipient : null,
            send: function (string $to): ?string {
                Mail::raw(__('settings.messages.test_email_body', ['app' => config('app.name')]), function ($message) use ($to): void {
                    $message->to($to)->subject(__('settings.messages.test_email_subject', ['app' => config('app.name')]));
                });

                return null;
            },
            notSent: $mailer === 'log' ? __('settings.messages.test_email_not_sent', ['mailer' => $mailer]) : null,
        );
    }

    public function testSms(TestNotificationChannelRequest $request): RedirectResponse
    {
        $phone = $request->validated('phone') ?: $this->settingsService->get('sms', 'sms_test_phone');

        return $this->handleTestChannelResult(
            $request,
            channel: 'sms',
            target: is_string($phone) ? $phone : null,
            send: fn (string $to): ?string => app(SmsGateway::class)->send($to, __('settings.messages.test_sms_body', ['app' => config('app.name')]))
                ? null
                : __('settings.messages.test_sms_refused'),
        );
    }

    public function testTelegram(TestNotificationChannelRequest $request): RedirectResponse
    {
        $chatId = $request->validated('chat_id') ?: $this->settingsService->get('telegram', 'telegram_test_chat_id');

        return $this->handleTestChannelResult(
            $request,
            channel: 'telegram',
            target: is_string($chatId) ? $chatId : null,
            send: function (string $to): ?string {
                $bot = app(\App\Contracts\TelegramBot::class);
                if (! $bot->isConfigured()) {
                    return __('telegram.not_configured');
                }

                $result = $bot->sendMessage($to, \App\Services\Telegram\TelegramUpdateHandler::bilingual(app(\App\Services\Branding\BrandingService::class), 'test_message'));

                return $result->ok ? null : Str::limit($result->description, 300);
            },
        );
    }

    /**
     * Legacy per-row update preserved for backward compat.
     */
    public function update(
        Request $request,
        SystemSetting $setting,
        UpdateSystemSettingAction $action,
    ): RedirectResponse {
        $this->authorize('update', $setting);

        $request->validate(['value' => ['nullable', 'string', 'max:2000']]);

        $action->execute($setting, (string) $request->input('value', ''), $request->user());

        $this->settingsService->clearCache();

        return back()->with('flash', ['message' => __('settings.messages.setting_updated'), 'type' => 'success']);
    }

    /**
     * The mail settings this server actually uses, and where each comes from.
     * A blank field on the page falls back to the server's .env, so the form
     * alone cannot tell an administrator what the mailer will do. No secrets:
     * only whether a username and password are set.
     *
     * @return array<string, mixed>
     */
    private function emailInEffect(): array
    {
        $stored = SystemSetting::query()
            ->where('group', SystemSettingsRegistry::GROUP_EMAIL)
            ->whereNotNull('value')
            ->where('value', '!=', '')
            ->pluck('key')
            ->all();
        $source = fn (string $key): string => in_array($key, $stored, true) ? 'settings' : 'server';
        $smtp = (array) config('mail.mailers.smtp');
        $scheme = (string) ($smtp['scheme'] ?? 'smtp');

        return [
            'mailer' => ['value' => (string) config('mail.default'), 'source' => $source('mail_mailer')],
            'host' => ['value' => (string) ($smtp['host'] ?? ''), 'source' => $source('mail_host')],
            'port' => ['value' => (string) ($smtp['port'] ?? ''), 'source' => $source('mail_port')],
            'connection' => ['value' => $scheme === 'smtps' ? 'ssl' : (($smtp['auto_tls'] ?? true) ? 'starttls' : 'plain'), 'source' => $source('mail_encryption')],
            'username' => ['value' => filled($smtp['username'] ?? null) ? 'set' : 'not_set', 'source' => $source('mail_username')],
            'password' => ['value' => filled($smtp['password'] ?? null) ? 'set' : 'not_set', 'source' => $source('mail_password')],
            'from' => ['value' => (string) config('mail.from.address'), 'source' => $source('mail_from_address')],
            'timeout' => ['value' => (string) ($smtp['timeout'] ?? ''), 'source' => 'server'],
        ];
    }

    /**
     * @param  (callable(string): ?string)|null  $send  Delivers a test message;
     *                                                  returns an error, or null when delivered.
     * @param  string|null  $notSent  Shown instead of "delivered" when the transport
     *                                accepts the message but sends nothing.
     */
    private function handleTestChannelResult(
        Request $request,
        string $channel,
        ?string $target,
        ?callable $send = null,
        ?string $notSent = null,
    ): RedirectResponse {
        $configured = $target !== null && $target !== '';
        $error = null;

        // Really send, and wait for the answer: an administrator checking the
        // mail settings needs the server's reply, not a promise.
        if ($configured && $send !== null) {
            try {
                $error = $send($target);
            } catch (Throwable $exception) {
                $error = Str::limit($exception->getMessage(), 300);
                Log::warning('Notification channel test failed.', ['channel' => $channel, 'error' => $exception->getMessage()]);
            }
        }

        $this->writeAuditLogAction->execute(
            AuditEventType::NotificationChannelTested,
            $request->user(),
            null,
            null,
            newValues: [
                'channel' => $channel,
                'configured' => $configured,
                'target' => $configured ? 'configured' : 'not_configured',
                'delivered' => $configured && $send !== null ? $error === null && $notSent === null : null,
            ],
            reason: 'system_settings_test_channel',
        );

        if (! $configured) {
            return back()->with('flash', [
                'message' => __('settings.messages.test_channel_missing', ['channel' => ucfirst($channel)]),
                'type' => 'warning',
            ]);
        }

        if ($send === null) {
            return back()->with('flash', [
                'message' => __('settings.messages.test_channel_queued', ['channel' => ucfirst($channel)]),
                'type' => 'success',
            ]);
        }

        if ($error !== null) {
            return back()->with('flash', ['message' => __('settings.messages.test_channel_failed', ['channel' => ucfirst($channel), 'error' => $error]), 'type' => 'error']);
        }

        return back()->with('flash', $notSent !== null
            ? ['message' => $notSent, 'type' => 'warning']
            : ['message' => __('settings.messages.test_channel_sent', ['channel' => ucfirst($channel), 'target' => $target]), 'type' => 'success']);
    }
}
