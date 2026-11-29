<?php

declare(strict_types=1);

namespace App\Services\Intelligence\AI;

use App\Actions\Audit\WriteAuditLogAction;
use App\Enums\AuditEventType;
use App\Models\IntelligenceAiRun;
use App\Services\Intelligence\AI\Contracts\LLMGateway;
use App\Services\Intelligence\AI\Providers\Provider;
use App\Services\Intelligence\IntelligenceSettings;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The gateway (brief §59, §80–82, §116–118): Authorize → Minimize → Redact →
 * Classify → Send → Validate → Record. A provider failure never reaches the
 * caller as an exception; it is an AiResult that says why, and a cache-backed
 * circuit breaker keeps the platform from retrying a dead provider on every
 * page. A daily request cap bounds cost. Every attempt is recorded.
 */
final class AiGateway implements LLMGateway
{
    private const BREAKER_KEY = 'intel:ai:breaker';

    private const FAILURES_KEY = 'intel:ai:failures';

    private const CALLS_KEY = 'intel:ai:calls:';

    public function __construct(
        private readonly IntelligenceSettings $settings,
        private readonly WriteAuditLogAction $audit,
        private readonly AiProviderFactory $factory,
    ) {}

    public function available(): bool
    {
        return $this->settings->aiEnabled() && $this->provider() !== null && ! $this->breakerOpen() && $this->callsToday() < $this->dailyCap();
    }

    public function status(): array
    {
        $provider = $this->provider();

        return [
            'enabled' => $this->settings->aiEnabled(),
            'provider' => $this->settings->aiProvider(),
            'model' => $provider?->model(),
            'configured' => $provider !== null,
            'breaker_open' => $this->breakerOpen(),
            'calls_today' => $this->callsToday(),
            'daily_cap' => $this->dailyCap(),
            'outbound_classes' => $this->settings->outboundDataClasses(),
        ];
    }

    public function complete(AiRequest $request): AiResult
    {
        $template = PromptRegistry::get($request->promptKey);
        $base = ['feature' => $request->feature, 'prompt_key' => $request->promptKey, 'prompt_version' => $template['version'], 'provider' => $this->settings->aiProvider()];

        if (! $this->settings->aiEnabled()) {
            return $this->record($request, $base, AiResult::unavailable(AiResult::UNAVAILABLE, 'ai_disabled'));
        }
        $provider = $this->provider();
        if ($provider === null) {
            return $this->record($request, $base, AiResult::unavailable(AiResult::UNAVAILABLE, 'provider_not_configured'));
        }
        // Classify: a request may only carry data classes the settings allow outbound, and the prompt declares.
        $disallowed = array_diff($request->dataClasses, $this->settings->outboundDataClasses());
        $undeclared = array_diff($request->dataClasses, $template['data_classes']);
        if ($disallowed !== [] || $undeclared !== []) {
            return $this->record($request, $base, AiResult::unavailable(AiResult::REFUSED, 'data_class_not_allowed:'.implode(',', [...$disallowed, ...$undeclared])));
        }
        if ($this->breakerOpen()) {
            return $this->record($request, $base, AiResult::unavailable(AiResult::UNAVAILABLE, 'circuit_open'));
        }
        if ($this->callsToday() >= $this->dailyCap()) {
            return $this->record($request, $base, AiResult::unavailable(AiResult::REFUSED, 'daily_cap_reached'));
        }

        // Minimize + redact.
        $input = Redactor::truncate(Redactor::text($request->input), $this->settings->aiMaxInputChars());
        $user = PromptRegistry::render($request->promptKey, $input, ['locale' => $request->locale ?? 'en', ...$request->variables]);
        $maxTokens = min($template['max_output_tokens'], max(100, (int) config('intelligence.ai.max_output_tokens', 1200)));

        // A page request must outlive the provider's timeout (the setting allows up to 120 s; PHP stops pages at 30 s).
        if (PHP_SAPI !== 'cli') {
            @set_time_limit($this->settings->aiTimeoutSeconds() + 30);
        }
        $started = microtime(true);
        try {
            Cache::increment(self::CALLS_KEY.now()->toDateString());
            $raw = $provider->chat($template['system'], $user, $maxTokens, $this->settings->aiTimeoutSeconds());
            $durationMs = (int) round((microtime(true) - $started) * 1000);
            $this->recordSuccess();
        } catch (Throwable $e) {
            $this->recordFailure();

            return $this->record($request, $base + ['model' => $provider->model()], new AiResult(ok: false, provider: $this->settings->aiProvider(), model: $provider->model(), promptVersion: $template['version'], reason: AiResult::FAILED, error: Redactor::text(mb_substr($e->getMessage(), 0, 500)), inputChars: mb_strlen($input), durationMs: (int) round((microtime(true) - $started) * 1000)));
        }

        // Validate.
        $json = null;
        $text = AiResponseValidator::cleanText($raw['text']);
        if ($request->schema !== null || $template['schema'] !== []) {
            $validated = AiResponseValidator::validate(AiResponseValidator::extractJson($raw['text']), $request->schema ?? $template['schema']);
            if (! $validated['ok']) {
                return $this->record($request, $base + ['model' => $provider->model()], new AiResult(ok: false, provider: $this->settings->aiProvider(), model: $provider->model(), promptVersion: $template['version'], reason: AiResult::INVALID, error: $validated['error'], inputChars: mb_strlen($input), outputTokens: $raw['output_tokens'], durationMs: $durationMs));
            }
            $json = $validated['data'];
        }

        return $this->record($request, $base + ['model' => $provider->model()], new AiResult(
            ok: true, text: $text, json: $json, provider: $this->settings->aiProvider(), model: $provider->model(), promptVersion: $template['version'],
            inputChars: mb_strlen($input), outputTokens: $raw['output_tokens'], durationMs: $durationMs,
        ));
    }

    /**
     * The administrator's "Test connection": asks the provider for its models
     * and, when a model is chosen, for a one-word reply. It works while AI is
     * still switched off (so the provider can be checked before features use
     * it), sends no platform data, ignores and on success closes the circuit
     * breaker, and is recorded like any other run.
     *
     * @return array{ok: bool, provider: string, model: ?string, models: ?int, model_listed: ?bool, reply: ?string, error: ?string, missing: list<string>, duration_ms: int}
     */
    public function testConnection(): array
    {
        $described = $this->factory->describe();
        $provider = $this->factory->makeForListing();
        $out = ['ok' => false, 'provider' => $described['provider'], 'model' => $described['model'], 'models' => null, 'model_listed' => null, 'reply' => null, 'error' => null, 'missing' => $described['missing'], 'duration_ms' => 0];
        if ($provider === null) {
            $out['error'] = $described['provider'] === AiProviderCatalog::NONE ? 'no_provider' : 'not_configured';

            return $out;
        }

        $started = microtime(true);
        $timeout = $this->settings->aiTimeoutSeconds();
        try {
            // Not every compatible server lists its models; the chat below is the real test.
            try {
                $models = $provider->listModels($timeout);
                $out['models'] = count($models);
                $out['model_listed'] = $described['model'] !== null && $models !== [] ? in_array($described['model'], $models, true) : null;
            } catch (Throwable $e) {
                if ($described['model'] === null) {
                    throw $e;
                }
            }
            if ($described['model'] !== null) {
                $raw = $provider->chat('You are a connection check. Answer with exactly one word.', 'Reply with the single word OK.', 512, $timeout);
                $out['reply'] = mb_substr(trim(AiResponseValidator::cleanText($raw['text'])), 0, 60);
            }
            $out['ok'] = $described['model'] !== null;
            if (! $out['ok']) {
                $out['error'] = 'model_missing';
            }
        } catch (Throwable $e) {
            $out['error'] = Redactor::text(mb_substr($e->getMessage(), 0, 400));
        }
        $out['duration_ms'] = (int) round((microtime(true) - $started) * 1000);

        if ($out['ok']) {
            Cache::forget(self::BREAKER_KEY);
            $this->recordSuccess();
        }
        try {
            IntelligenceAiRun::query()->create([
                'feature' => 'connection_test', 'prompt_key' => 'connection_test', 'prompt_version' => 'v1',
                'provider' => $out['provider'], 'model' => $out['model'], 'status' => $out['ok'] ? 'ok' : 'failed',
                'triggered_by_user_id' => auth()->id(),
                'input_summary' => ['data_classes' => [], 'chars' => 0],
                'output' => $out['ok'] ? ['text' => $out['reply']] : null,
                'error' => $out['ok'] ? null : $out['error'], 'input_chars' => 0, 'duration_ms' => $out['duration_ms'], 'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }

        return $out;
    }

    /**
     * The model ids the saved provider offers, for the settings page's picker.
     *
     * @return array{ok: bool, models: list<string>, error: ?string}
     */
    public function listModels(): array
    {
        $provider = $this->factory->makeForListing();
        if ($provider === null) {
            return ['ok' => false, 'models' => [], 'error' => 'not_configured'];
        }
        try {
            return ['ok' => true, 'models' => $provider->listModels($this->settings->aiTimeoutSeconds()), 'error' => null];
        } catch (Throwable $e) {
            return ['ok' => false, 'models' => [], 'error' => Redactor::text(mb_substr($e->getMessage(), 0, 400))];
        }
    }

    private function provider(): ?Provider
    {
        return $this->factory->make();
    }

    private function breakerOpen(): bool
    {
        return (bool) Cache::get(self::BREAKER_KEY, false);
    }

    private function recordFailure(): void
    {
        $failures = (int) Cache::increment(self::FAILURES_KEY);
        if ($failures >= max(1, (int) config('intelligence.ai.breaker_failures', 3))) {
            Cache::put(self::BREAKER_KEY, true, now()->addSeconds(max(30, (int) config('intelligence.ai.breaker_open_seconds', 300))));
            Cache::forget(self::FAILURES_KEY);
        }
    }

    private function recordSuccess(): void
    {
        Cache::forget(self::FAILURES_KEY);
    }

    private function callsToday(): int
    {
        return (int) Cache::get(self::CALLS_KEY.now()->toDateString(), 0);
    }

    private function dailyCap(): int
    {
        return max(1, (int) config('intelligence.ai.daily_request_cap', 500));
    }

    /** @param  array<string, mixed>  $base */
    private function record(AiRequest $request, array $base, AiResult $result): AiResult
    {
        try {
            $run = IntelligenceAiRun::query()->create([
                ...$base,
                'model' => $base['model'] ?? null,
                'status' => $result->ok ? 'ok' : ($result->reason ?? 'failed'),
                'triggered_by_user_id' => $request->triggeredByUserId,
                'subject_type' => $request->subjectType,
                'subject_id' => $request->subjectId,
                'input_summary' => ['data_classes' => $request->dataClasses, 'chars' => $result->inputChars ?: mb_strlen($request->input), 'variables' => array_keys($request->variables), 'locale' => $request->locale],
                'output' => $result->ok ? ($result->json ?? ['text' => $result->text]) : null,
                'error' => $result->error,
                'input_chars' => $result->inputChars ?: mb_strlen($request->input),
                'output_tokens' => $result->outputTokens,
                'duration_ms' => $result->durationMs,
                'created_at' => now(),
            ]);
            if ($result->ok) {
                $this->audit->execute(AuditEventType::IntelligenceAiRunRecorded, null, $run, newValues: ['feature' => $request->feature, 'prompt' => $request->promptKey.'@'.$base['prompt_version'], 'provider' => $base['provider']]);
            }

            return new AiResult(
                ok: $result->ok, text: $result->text, json: $result->json, provider: $result->provider ?? $base['provider'], model: $result->model ?? ($base['model'] ?? null),
                promptVersion: $base['prompt_version'], runId: $run->id, reason: $result->reason, error: $result->error, inputChars: $result->inputChars, outputTokens: $result->outputTokens, durationMs: $result->durationMs,
            );
        } catch (Throwable $e) {
            report($e);

            return $result;
        }
    }
}
