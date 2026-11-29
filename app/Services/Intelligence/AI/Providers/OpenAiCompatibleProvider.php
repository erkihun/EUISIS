<?php

declare(strict_types=1);

namespace App\Services\Intelligence\AI\Providers;

use RuntimeException;

/**
 * Every provider that speaks the OpenAI `/chat/completions` shape: OpenAI,
 * Google Gemini, Azure OpenAI, Mistral, DeepSeek, Groq, OpenRouter, Ollama
 * and any compatible server. AiProviderFactory resolves the endpoint, key,
 * model and dialect (auth header, token parameter) from the catalog, the
 * settings and the environment.
 *
 * Models differ in which parameters they accept (newer OpenAI models refuse
 * `max_tokens` and a custom `temperature`; older ones refuse
 * `reasoning_effort`). When the provider answers 400 naming one of those, the
 * request is sent again once with that parameter adjusted.
 */
final class OpenAiCompatibleProvider implements Provider
{
    use SendsProviderRequests;

    /**
     * @param  array{api_root?: ?string, api_key?: ?string, model?: ?string, auth?: string, key_required?: bool, token_param?: string, reasoning?: ?string}  $config
     */
    public function __construct(private readonly array $config) {}

    public function configured(): bool
    {
        $keyOk = ! ($this->config['key_required'] ?? true) || ! empty($this->config['api_key']);

        return ! empty($this->config['api_root']) && $keyOk && $this->model() !== null;
    }

    public function model(): ?string
    {
        $model = trim((string) ($this->config['model'] ?? ''));

        return $model !== '' ? $model : null;
    }

    public function chat(string $system, string $user, int $maxOutputTokens, int $timeoutSeconds): array
    {
        $payload = array_filter([
            'model' => $this->model(),
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
            ($this->config['token_param'] ?? 'max_tokens') => $maxOutputTokens,
            'temperature' => 0.2,
            'reasoning_effort' => $this->config['reasoning'] ?? null,
        ], fn ($value): bool => $value !== null);

        $response = null;
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $response = $this->client($this->headers(), $timeoutSeconds)->post($this->url('/chat/completions'), $payload);
            $adjusted = $response->status() === 400 ? self::adjust($payload, self::errorText($response)) : null;
            if ($adjusted === null) {
                break;
            }
            $payload = $adjusted;
        }

        if (! $response->successful()) {
            throw $this->fail($response, $this->config['api_key'] ?? null);
        }
        $content = data_get($response->json(), 'choices.0.message.content', '');
        // A few servers return content as parts: [{type: text, text: …}].
        $text = is_array($content) ? implode('', array_map(fn ($part): string => (string) ($part['text'] ?? ''), $content)) : (string) $content;
        if (trim($text) === '') {
            $finish = (string) data_get($response->json(), 'choices.0.finish_reason', '');
            throw new RuntimeException('provider_empty_response'.($finish !== '' ? ': finish_reason '.$finish : ''));
        }

        return ['text' => $text, 'output_tokens' => data_get($response->json(), 'usage.completion_tokens')];
    }

    public function listModels(int $timeoutSeconds): array
    {
        $response = $this->client($this->headers(), $timeoutSeconds)->get($this->url('/models'));
        if (! $response->successful()) {
            throw $this->fail($response, $this->config['api_key'] ?? null);
        }
        $ids = [];
        foreach ((array) data_get($response->json(), 'data', data_get($response->json(), 'models', [])) as $entry) {
            // Gemini's compatible list prefixes ids with "models/"; the chat endpoint accepts them bare.
            $id = is_array($entry) ? (string) ($entry['id'] ?? $entry['name'] ?? '') : (string) $entry;
            $id = preg_replace('~^models/~', '', $id) ?? $id;
            if ($id !== '') {
                $ids[$id] = true;
            }
        }
        $ids = array_keys($ids);
        sort($ids, SORT_NATURAL | SORT_FLAG_CASE);

        return $ids;
    }

    /**
     * One parameter fix for a 400 that names it, or null when nothing applies.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    public static function adjust(array $payload, string $error): ?array
    {
        $error = strtolower($error);
        if (isset($payload['reasoning_effort']) && str_contains($error, 'reasoning')) {
            unset($payload['reasoning_effort']);

            return $payload;
        }
        if (isset($payload['temperature']) && str_contains($error, 'temperature')) {
            unset($payload['temperature']);

            return $payload;
        }
        if (isset($payload['max_tokens']) && str_contains($error, 'max_tokens')) {
            $payload['max_completion_tokens'] = $payload['max_tokens'];
            unset($payload['max_tokens']);

            return $payload;
        }
        if (isset($payload['max_completion_tokens']) && str_contains($error, 'max_completion_tokens')) {
            $payload['max_tokens'] = $payload['max_completion_tokens'];
            unset($payload['max_completion_tokens']);

            return $payload;
        }

        return null;
    }

    private function url(string $path): string
    {
        return rtrim((string) $this->config['api_root'], '/').$path;
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        $key = (string) ($this->config['api_key'] ?? '');
        if ($key === '') {
            return [];
        }

        return match ($this->config['auth'] ?? 'bearer') {
            'api-key' => ['api-key' => $key],
            default => ['Authorization' => 'Bearer '.$key],
        };
    }
}
