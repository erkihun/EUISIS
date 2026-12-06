<?php

use App\Contracts\TelegramBot;
use App\Enums\AuditEventType;
use App\Jobs\SendTelegramNotices;
use App\Models\AuditLog;
use App\Models\TelegramLink;
use App\Models\User;
use App\Services\Branding\BrandingService;
use App\Services\SystemSettings\SystemSettingsService;
use App\Services\Telegram\TelegramBotApi;
use App\Services\Telegram\TelegramLinkService;
use App\Services\Telegram\TelegramResult;
use App\Services\Telegram\TelegramWebhook;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeTelegramBot;

/*
 * Telegram notices (ADR 0060): linking a chat with a one-time code, the
 * webhook's secret, /stop and blocking, and the "N new notices" message that
 * never carries what a notice is about.
 */

function telegramBot(bool $enabled = true): FakeTelegramBot
{
    $bot = new FakeTelegramBot($enabled);
    app()->instance(TelegramBot::class, $bot);

    return $bot;
}

/** @param  array<string, mixed>  $message */
function telegramUpdate(array $message, ?string $secret = null): \Illuminate\Testing\TestResponse
{
    return test()->postJson(route('telegram.webhook'), ['update_id' => random_int(1, 999999), 'message' => $message + [
        'message_id' => 1,
        'date' => time(),
    ]], ['X-Telegram-Bot-Api-Secret-Token' => $secret ?? TelegramWebhook::secret()]);
}

/** @return array<string, mixed> */
function privateChat(int $chatId, string $text): array
{
    return [
        'chat' => ['id' => $chatId, 'type' => 'private'],
        'from' => ['id' => $chatId, 'is_bot' => false, 'first_name' => 'Abebe', 'username' => 'abebe_k'],
        'text' => $text,
    ];
}

function linkCodeFor(User $user): string
{
    $pending = app(TelegramLinkService::class)->start($user);
    parse_str((string) parse_url($pending['url'], PHP_URL_QUERY), $query);

    return (string) $query['start'];
}

function linkTelegram(User $user, int $chatId = 5550001): TelegramLink
{
    app(TelegramLinkService::class)->complete(linkCodeFor($user), (string) $chatId, ['username' => 'abebe_k']);

    return TelegramLink::query()->where('user_id', $user->id)->firstOrFail();
}

final class TelegramTestNotice extends Notification
{
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => 'Disciplinary case DC-77 against you', 'message' => 'Hearing on Monday', 'url' => '/my-portal/requests'];
    }
}

test('the profile page shows nothing about Telegram while it is off', function () {
    telegramBot(enabled: false);
    $user = User::factory()->create();

    $this->actingAs($user)->get('/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('telegram', null));
});

test('a person gets a one-time link and the bot links the chat when they press Start', function () {
    $bot = telegramBot();
    $user = User::factory()->create(['name' => 'Abebe Kebede']);

    $this->actingAs($user)->post(route('profile.telegram.link'))->assertSessionHasNoErrors();

    $state = app(TelegramLinkService::class)->state($user);
    expect($state['linked'])->toBeFalse()
        ->and($state['pending']['url'])->toStartWith('https://t.me/agelgay_test_bot?start=');

    parse_str((string) parse_url($state['pending']['url'], PHP_URL_QUERY), $query);
    telegramUpdate(privateChat(5550001, '/start '.$query['start']))->assertOk();

    $link = TelegramLink::query()->where('user_id', $user->id)->firstOrFail();
    expect($link->chat_id)->toBe('5550001')
        ->and($link->telegram_username)->toBe('abebe_k')
        ->and($link->notices_enabled)->toBeTrue()
        ->and($bot->sent)->toHaveCount(1)
        ->and($bot->sent[0]['text'])->toContain('Abebe Kebede')
        ->and(AuditLog::query()->where('event_type', AuditEventType::TelegramLinked->value)->count())->toBe(1);

    // The chat id is stored encrypted.
    expect(\DB::table('telegram_links')->value('chat_id'))->not->toContain('5550001');

    $this->actingAs($user)->get('/profile')
        ->assertInertia(fn (Assert $page) => $page->where('telegram.linked', true)->where('telegram.username', 'abebe_k')->where('telegram.pending', null));
});

test('a link code works once only', function () {
    telegramBot();
    $user = User::factory()->create();
    $code = linkCodeFor($user);

    telegramUpdate(privateChat(5550001, '/start '.$code))->assertOk();
    telegramUpdate(privateChat(5550002, '/start '.$code))->assertOk();

    expect(TelegramLink::query()->count())->toBe(1)
        ->and(TelegramLink::query()->first()->chat_id)->toBe('5550001');
});

test('a new link makes the older code useless', function () {
    telegramBot();
    $user = User::factory()->create();
    $old = linkCodeFor($user);
    linkCodeFor($user);

    telegramUpdate(privateChat(5550001, '/start '.$old))->assertOk();

    expect(TelegramLink::query()->count())->toBe(0);
});

test('an inactive account cannot be linked', function () {
    telegramBot();
    $user = User::factory()->create();
    $code = linkCodeFor($user);
    $user->forceFill(['status' => 'inactive'])->save();

    telegramUpdate(privateChat(5550001, '/start '.$code))->assertOk();

    expect(TelegramLink::query()->count())->toBe(0);
});

test('the webhook refuses a caller without the secret', function () {
    telegramBot();
    $user = User::factory()->create();

    telegramUpdate(privateChat(5550001, '/start '.linkCodeFor($user)), 'wrong-secret')->assertForbidden();

    expect(TelegramLink::query()->count())->toBe(0);
});

test('a code sent from a group is refused', function () {
    $bot = telegramBot();
    $user = User::factory()->create();

    telegramUpdate([
        'chat' => ['id' => -100200300, 'type' => 'group'],
        'from' => ['id' => 5550001, 'first_name' => 'Abebe'],
        'text' => '/start '.linkCodeFor($user),
    ])->assertOk();

    expect(TelegramLink::query()->count())->toBe(0)
        ->and($bot->sent[0]['text'])->toContain('private chat');
});

test('one chat belongs to one account: linking it again moves it', function () {
    telegramBot();
    $first = User::factory()->create();
    $second = User::factory()->create();
    linkTelegram($first);
    linkTelegram($second);

    expect(TelegramLink::query()->pluck('user_id')->all())->toBe([$second->id]);
});

test('/stop and blocking the bot end the link', function () {
    $bot = telegramBot();
    $user = User::factory()->create();
    linkTelegram($user);

    telegramUpdate(privateChat(5550001, '/stop'))->assertOk();
    expect(TelegramLink::query()->count())->toBe(0)
        ->and(end($bot->sent)['text'])->toContain('no longer connected');

    linkTelegram($user);
    $this->postJson(route('telegram.webhook'), ['update_id' => 9, 'my_chat_member' => [
        'chat' => ['id' => 5550001, 'type' => 'private'],
        'new_chat_member' => ['status' => 'kicked'],
    ]], ['X-Telegram-Bot-Api-Secret-Token' => TelegramWebhook::secret()])->assertOk();

    expect(TelegramLink::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('event_type', AuditEventType::TelegramUnlinked->value)->count())->toBe(2);
});

test('a new in-app notice queues one Telegram message for a linked person', function () {
    Queue::fake();
    telegramBot();
    $linked = User::factory()->create();
    $other = User::factory()->create();
    linkTelegram($linked);

    $linked->notify(new TelegramTestNotice);
    $other->notify(new TelegramTestNotice);

    Queue::assertPushed(SendTelegramNotices::class, 1);
    Queue::assertPushed(SendTelegramNotices::class, fn (SendTelegramNotices $job) => $job->userId === $linked->id);
});

test('nothing is queued when the person paused notices or Telegram is off', function () {
    Queue::fake();
    $bot = telegramBot();
    $user = User::factory()->create();
    linkTelegram($user);

    $this->actingAs($user)->patch(route('profile.telegram.update'), ['notices_enabled' => false])->assertSessionHasNoErrors();
    $user->notify(new TelegramTestNotice);
    Queue::assertNothingPushed();

    $this->actingAs($user)->patch(route('profile.telegram.update'), ['notices_enabled' => true]);
    $bot->enabled = false;
    $user->notify(new TelegramTestNotice);
    Queue::assertNothingPushed();
});

test('the message counts new notices and says nothing about them', function () {
    Queue::fake();
    $bot = telegramBot();
    $user = User::factory()->create();
    $link = linkTelegram($user);
    $bot->sent = [];

    $this->travel(5)->seconds();
    $user->notify(new TelegramTestNotice);
    $user->notify(new TelegramTestNotice);
    $this->travel(5)->seconds();

    app()->call([new SendTelegramNotices($user->id), 'handle']);

    expect($bot->sent)->toHaveCount(1)
        ->and($bot->sent[0]['chat_id'])->toBe('5550001')
        ->and($bot->sent[0]['text'])->toContain('2 new notices')
        ->and($bot->sent[0]['text'])->not->toContain('DC-77')
        ->and($bot->sent[0]['text'])->not->toContain('Hearing')
        ->and($bot->sent[0]['button']['url'])->toStartWith(url('/'));

    // Already told: a second run sends nothing.
    app()->call([new SendTelegramNotices($user->id), 'handle']);
    expect($bot->sent)->toHaveCount(1)
        ->and($link->fresh()->last_notified_at)->not->toBeNull();
});

test('one new notice links straight to it', function () {
    Queue::fake();
    $bot = telegramBot();
    $user = User::factory()->create();
    linkTelegram($user);
    $bot->sent = [];

    $this->travel(5)->seconds();
    $user->notify(new TelegramTestNotice);
    $this->travel(5)->seconds();
    app()->call([new SendTelegramNotices($user->id), 'handle']);

    expect($bot->sent[0]['text'])->toContain('a new notice')
        ->and($bot->sent[0]['button']['url'])->toBe(url('/my-portal/requests'));
});

test('a blocked bot ends the link instead of retrying', function () {
    Queue::fake();
    $bot = telegramBot();
    $user = User::factory()->create();
    linkTelegram($user);
    $bot->sendResults = [new TelegramResult(false, null, 403, 'Forbidden: bot was blocked by the user')];

    $this->travel(5)->seconds();
    $user->notify(new TelegramTestNotice);
    $this->travel(5)->seconds();
    app()->call([new SendTelegramNotices($user->id), 'handle']);

    expect(TelegramLink::query()->count())->toBe(0);
});

test('a person can disconnect from the profile page', function () {
    telegramBot();
    $user = User::factory()->create();
    linkTelegram($user);

    $this->actingAs($user)->delete(route('profile.telegram.destroy'))->assertSessionHasNoErrors();

    expect(TelegramLink::query()->count())->toBe(0);
});

test('the Bot API client sends JSON, needs the switch, and keeps the token out of the log', function () {
    $settings = Mockery::mock(SystemSettingsService::class);
    $switch = true;
    $settings->shouldReceive('get')->andReturnUsing(function (string $group, string $key, $default = null) use (&$switch) {
        return match ($key) {
            'telegram_bot_token' => '123456:SECRET-TOKEN',
            'telegram_notifications_enabled' => $switch,
            'telegram_timeout_seconds' => 5,
            default => $default,
        };
    });
    $api = new TelegramBotApi($settings);

    Http::fake([
        'api.telegram.org/bot123456:SECRET-TOKEN/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        'api.telegram.org/bot123456:SECRET-TOKEN/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'agelgay_bot']]),
        'api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was blocked by the user'], 403),
    ]);

    $result = $api->sendMessage('42', 'ሰላም', ['label' => 'ክፈት', 'url' => 'https://example.test/x']);
    expect($result->ok)->toBeTrue()
        ->and($api->isEnabled())->toBeTrue()
        ->and($api->username())->toBe('agelgay_bot');

    Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/sendMessage')
        && $request['chat_id'] === '42'
        && $request['reply_markup']['inline_keyboard'][0][0]['url'] === 'https://example.test/x');

    $blocked = $api->deleteWebhook();
    expect($blocked->chatIsGone())->toBeTrue();

    $switch = false;
    expect($api->isEnabled())->toBeFalse();

    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error for https://api.telegram.org/bot123456:SECRET-TOKEN/sendMessage'));
    Log::spy();
    $failed = $api->sendMessage('42', 'x');
    expect($failed->ok)->toBeFalse()->and($failed->description)->not->toContain('SECRET-TOKEN');
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => ! str_contains(json_encode($context), 'SECRET-TOKEN'));
});

test('the admin test button really sends', function () {
    $bot = telegramBot();
    $admin = User::factory()->create();
    $admin->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('system-settings.testNotificationChannels', 'web'));
    \Illuminate\Support\Facades\Gate::before(fn ($user) => $user->is($admin) ? true : null);

    $this->actingAs($admin)->post(route('system-settings.test-telegram'), ['chat_id' => '777'])->assertRedirect();

    expect($bot->chats())->toBe(['777']);
});
