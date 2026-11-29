<?php

declare(strict_types=1);

use App\Models\IntelligenceAiRun;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Intelligence\AI\AiProviderCatalog;
use App\Services\Intelligence\AI\AiRequest;
use App\Services\Intelligence\AI\Contracts\LLMGateway;
use App\Services\Intelligence\AI\Providers\OpenAiCompatibleProvider;
use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Several AI providers behind one gateway (ADR 0041): the key, endpoint and
 * model are set in System Settings (key encrypted, never sent to the page),
 * each provider gets its own wire dialect, a key never follows a provider
 * change, plain http is refused for remote endpoints, and the administrator
 * can list models and test the connection end to end.
 */

beforeEach(function (): void {
    config(['cache.default' => 'array']);
    Cache::flush();
    foreach (['openai', 'gemini', 'azure_openai', 'anthropic', 'openai_compatible', 'ollama'] as $provider) {
        config(["intelligence.ai.{$provider}.api_key" => null, "intelligence.ai.{$provider}.base_url" => null, "intelligence.ai.{$provider}.model" => null]);
    }
});

function aiAdmin(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(['system-settings.view', 'system-settings.manageIntelligence']);

    return $user;
}

/** @param  array<string, mixed>  $overrides */
function intelForm(array $overrides = []): array
{
    $form = collect(SystemSettingsRegistry::group(SystemSettingsRegistry::GROUP_INTELLIGENCE))
        ->map(fn (array $definition): mixed => $definition['default'])
        ->all();

    return array_merge($form, ['ai_outbound_data_classes' => ['aggregates', 'structured_signals', 'redacted_logs']], $overrides);
}

function chatReply(string $text): array
{
    return ['choices' => [['message' => ['content' => $text], 'finish_reason' => 'stop']], 'usage' => ['completion_tokens' => 3]];
}

function plainRequest(): AiRequest
{
    return new AiRequest(feature: 'root_cause_assistant', promptKey: 'incident_root_cause', input: 'rule: http_error_rate', dataClasses: ['structured_signals']);
}

test('a Gemini key saved in settings is encrypted, never reaches the page, and is sent as a bearer token to the compatible endpoint', function (): void {
    $admin = aiAdmin();
    $this->actingAs($admin)->patch(route('system-settings.intelligence.update'), intelForm([
        'ai_enabled' => true, 'ai_provider' => 'gemini', 'ai_api_key' => 'gm-secret-123', 'ai_model' => 'gemini-3.8-flash',
    ]))->assertSessionHasNoErrors()->assertSessionHas('flash.type', 'success');

    expect(SystemSetting::query()->where(['group' => 'intelligence', 'key' => 'ai_api_key'])->value('value'))->not->toBe('gm-secret-123')->not->toBeEmpty();

    $page = $this->actingAs($admin)->get(route('system-settings.index'))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('aiInEffect.provider', 'gemini')->where('aiInEffect.key_source', 'settings')
            ->where('aiInEffect.endpoint', 'https://generativelanguage.googleapis.com/v1beta/openai')->where('aiInEffect.endpoint_source', 'default')
            ->where('aiInEffect.model', 'gemini-3.8-flash')->where('aiInEffect.missing', []));
    expect($page->getContent())->not->toContain('gm-secret-123');

    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(chatReply('{"observed_symptom":"x","likely_causes":[],"alternative_explanations":[],"recommended_next_checks":[],"suggested_areas_to_inspect":[],"overall_confidence":"low","caveats":"none"}'))]);
    app(SystemSettingsService::class)->clearCache();
    $result = app(LLMGateway::class)->complete(plainRequest());

    expect($result->ok)->toBeTrue()->and($result->provider)->toBe('gemini')->and($result->model)->toBe('gemini-3.8-flash');
    Http::assertSent(fn (Request $r): bool => $r->url() === 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions'
        && $r->header('Authorization') === ['Bearer gm-secret-123'] && $r['model'] === 'gemini-3.8-flash' && $r['max_tokens'] > 0);
});

test('Azure OpenAI uses the api-key header and the v1 path, and a parameter the model refuses is dropped and retried once', function (): void {
    $this->actingAs(aiAdmin())->patch(route('system-settings.intelligence.update'), intelForm([
        'ai_enabled' => true, 'ai_provider' => 'azure_openai', 'ai_api_key' => 'az-key', 'ai_base_url' => 'https://contoso.openai.azure.com', 'ai_model' => 'my-deployment',
    ]))->assertSessionHasNoErrors();

    Http::fake(['contoso.openai.azure.com/*' => Http::sequence()
        ->push(['error' => ['message' => "Unsupported parameter: 'reasoning_effort' is not supported with this model."]], 400)
        ->push(chatReply('{"observed_symptom":"x","likely_causes":[],"alternative_explanations":[],"recommended_next_checks":[],"suggested_areas_to_inspect":[],"overall_confidence":"low","caveats":"none"}'))]);
    app(SystemSettingsService::class)->clearCache();

    expect(app(LLMGateway::class)->complete(plainRequest())->ok)->toBeTrue();
    $sent = Http::recorded()->map(fn (array $pair) => $pair[0]);
    expect($sent)->toHaveCount(2)
        ->and($sent[0]->url())->toBe('https://contoso.openai.azure.com/openai/v1/chat/completions')
        ->and($sent[0]->header('api-key'))->toBe(['az-key'])->and($sent[0]->hasHeader('Authorization'))->toBeFalse()
        ->and($sent[0]['reasoning_effort'])->toBe('low')->and(isset($sent[0]['max_completion_tokens']))->toBeTrue()
        ->and(isset($sent[1]['reasoning_effort']))->toBeFalse();
});

test('changing provider removes the saved key so it is never sent to the next provider', function (): void {
    $admin = aiAdmin();
    $this->actingAs($admin)->patch(route('system-settings.intelligence.update'), intelForm(['ai_provider' => 'openai', 'ai_api_key' => 'sk-openai', 'ai_model' => 'gpt-5.6-terra']))->assertSessionHasNoErrors();
    expect(SystemSetting::query()->where(['group' => 'intelligence', 'key' => 'ai_api_key'])->value('value'))->not->toBeEmpty();

    $this->actingAs($admin)->patch(route('system-settings.intelligence.update'), intelForm(['ai_provider' => 'anthropic', 'ai_model' => 'claude-haiku-5-5']))
        ->assertSessionHas('flash.message', __('settings.messages.intelligence_updated_key_removed'));
    expect(SystemSetting::query()->where(['group' => 'intelligence', 'key' => 'ai_api_key'])->value('value'))->toBeEmpty();

    // Saving the same provider again keeps a key that was typed for it.
    $this->actingAs($admin)->patch(route('system-settings.intelligence.update'), intelForm(['ai_provider' => 'anthropic', 'ai_api_key' => 'sk-ant', 'ai_model' => 'claude-haiku-5-5']));
    $this->actingAs($admin)->patch(route('system-settings.intelligence.update'), intelForm(['ai_provider' => 'anthropic', 'ai_model' => 'claude-sonnet-5-5']))
        ->assertSessionHas('flash.message', __('settings.messages.intelligence_updated'));
    expect(SystemSetting::query()->where(['group' => 'intelligence', 'key' => 'ai_api_key'])->value('value'))->not->toBeEmpty();
});

test('a remote endpoint must be https; plain http only reaches this machine or the local network for a local provider', function (): void {
    $admin = aiAdmin();
    $this->actingAs($admin)->patch(route('system-settings.intelligence.update'), intelForm(['ai_provider' => 'openai_compatible', 'ai_base_url' => 'http://ai.example.org']))
        ->assertSessionHasErrors('ai_base_url');
    $this->actingAs($admin)->patch(route('system-settings.intelligence.update'), intelForm(['ai_provider' => 'openai', 'ai_base_url' => 'http://127.0.0.1:8080']))
        ->assertSessionHasErrors('ai_base_url');
    $this->actingAs($admin)->patch(route('system-settings.intelligence.update'), intelForm(['ai_provider' => 'ollama', 'ai_base_url' => 'http://192.168.1.20:11434']))
        ->assertSessionHasNoErrors();

    expect(AiProviderCatalog::endpointAllowed('ollama', 'http://169.254.169.254/v1'))->toBeFalse()
        ->and(AiProviderCatalog::endpointAllowed('ollama', 'http://localhost:11434/v1'))->toBeTrue()
        ->and(AiProviderCatalog::endpointAllowed('openai', 'https://api.openai.com/v1'))->toBeTrue()
        ->and(AiProviderCatalog::apiRoot('openai_compatible', 'https://ai.example.test'))->toBe('https://ai.example.test/v1')
        ->and(AiProviderCatalog::apiRoot('groq', 'https://api.groq.com/openai/v1/'))->toBe('https://api.groq.com/openai/v1');
});

test('Test connection lists the models and gets a reply, records the run, and works while AI is still off', function (): void {
    $admin = aiAdmin();
    $this->actingAs($admin)->patch(route('system-settings.intelligence.update'), intelForm(['ai_enabled' => false, 'ai_provider' => 'openai', 'ai_api_key' => 'sk-test-key', 'ai_model' => 'gpt-5.6-terra']));
    Http::fake([
        'api.openai.com/v1/models' => Http::response(['data' => [['id' => 'gpt-5.6-terra'], ['id' => 'gpt-6-astra']]]),
        'api.openai.com/v1/chat/completions' => Http::response(chatReply('OK')),
    ]);

    $this->actingAs($admin)->post(route('system-settings.test-ai'))
        ->assertSessionHas('flash.type', 'success')
        ->assertSessionHas('flash.message', fn (string $m): bool => str_contains($m, 'gpt-5.6-terra') && str_contains($m, 'OK'));
    expect(IntelligenceAiRun::query()->where(['feature' => 'connection_test', 'status' => 'ok', 'provider' => 'openai'])->count())->toBe(1);
    Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/chat/completions') && $r->header('Authorization') === ['Bearer sk-test-key'] && isset($r['max_completion_tokens']));

    // The model picker gets the same list as JSON; others may not ask for it.
    $this->actingAs($admin)->getJson(route('system-settings.ai-models'))->assertOk()->assertJson(['ok' => true, 'models' => ['gpt-5.6-terra', 'gpt-6-astra']]);
    $this->actingAs(User::factory()->create())->getJson(route('system-settings.ai-models'))->assertForbidden();
    $this->actingAs(User::factory()->create())->post(route('system-settings.test-ai'))->assertForbidden();
});

test('a refused key is reported with the provider\'s reason and without the key', function (): void {
    $admin = aiAdmin();
    $this->actingAs($admin)->patch(route('system-settings.intelligence.update'), intelForm(['ai_provider' => 'openai', 'ai_api_key' => 'sk-wrong-key-999', 'ai_model' => 'gpt-5.6-terra']));
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Incorrect API key provided: sk-wrong-key-999.']], 401)]);

    $this->actingAs($admin)->post(route('system-settings.test-ai'))
        ->assertSessionHas('flash.type', 'error')
        ->assertSessionHas('flash.message', fn (string $m): bool => str_contains($m, 'provider_http_401') && str_contains($m, 'Incorrect API key') && ! str_contains($m, 'sk-wrong-key-999'));
});

test('without a model the test says the key works and how many models there are', function (): void {
    $admin = aiAdmin();
    $this->actingAs($admin)->patch(route('system-settings.intelligence.update'), intelForm(['ai_provider' => 'openai', 'ai_api_key' => 'sk-ok', 'ai_model' => null]));
    Http::fake(['api.openai.com/v1/models' => Http::response(['data' => [['id' => 'a'], ['id' => 'b'], ['id' => 'c']]])]);
    $this->actingAs($admin)->post(route('system-settings.test-ai'))
        ->assertSessionHas('flash.type', 'error')
        ->assertSessionHas('flash.message', __('settings.messages.ai_test_model_missing', ['count' => 3]));
});

test('Gemini model ids lose their models/ prefix, and parameter fixes cover the token and temperature names', function (): void {
    expect(OpenAiCompatibleProvider::adjust(['max_tokens' => 10, 'temperature' => 0.2], "Unsupported parameter: 'max_tokens'. Use 'max_completion_tokens' instead."))->toBe(['temperature' => 0.2, 'max_completion_tokens' => 10])
        ->and(OpenAiCompatibleProvider::adjust(['max_completion_tokens' => 10, 'temperature' => 0.2], "Unsupported value: 'temperature' does not support 0.2"))->toBe(['max_completion_tokens' => 10])
        ->and(OpenAiCompatibleProvider::adjust(['max_tokens' => 10], 'model not found'))->toBeNull();

    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['object' => 'list', 'data' => [['id' => 'models/gemini-3.8-flash'], ['id' => 'models/gemini-3.8-pro']]])]);
    $provider = new OpenAiCompatibleProvider(['api_root' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'api_key' => 'k', 'auth' => 'bearer']);
    expect($provider->listModels(10))->toBe(['gemini-3.8-flash', 'gemini-3.8-pro']);
});
