<?php

declare(strict_types=1);

namespace App\Services\Intelligence\AI\Providers;

use RuntimeException;

/** The Anthropic Messages API. Key, endpoint and model resolved by AiProviderFactory (settings first, then INTELLIGENCE_ANTHROPIC_*). */
final class AnthropicProvider implements Provider
{
    use SendsProviderRequests;

    /** @param  array{base_url?: ?string, api_key?: ?string, model?: ?string, version?: ?string, workspace_id?: ?string}  $config */
    public function __construct(private readonly array $config) {}

    public function configured(): bool
    {
        return ! empty($this->config['api_key']) && $this->model() !== null;
    }

    public function model(): ?string
    {
        $model = trim((string) ($this->config['model'] ?? ''));

        return $model !== '' ? $model : null;
    }

    public function chat(string $system, string $user, int $maxOutputTokens, int $timeoutSeconds): array
    {
        $response = $this->client($this->headers(), $timeoutSeconds)->post($this->url('/v1/messages'), [
            'model' => $this->model(),
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $user]],
            'max_tokens' => $maxOutputTokens,
            'temperature' => 0.2,
        ]);

        if (! $response->successful()) {
            throw $this->fail($response, $this->config['api_key'] ?? null);
        }
        $blocks = (array) data_get($response->json(), 'content', []);
        $text = implode('', array_map(fn ($b): string => (string) ($b['text'] ?? ''), array_filter($blocks, fn ($b): bool => ($b['type'] ?? '') === 'text')));
        if ($text === '') {
            throw new RuntimeException('provider_empty_response');
        }

        return ['text' => $text, 'output_tokens' => data_get($response->json(), 'usage.output_tokens')];
    }

    public function listModels(int $timeoutSeconds): array
    {
        $response = $this->client($this->headers(), $timeoutSeconds)->get($this->url('/v1/models'), ['limit' => 100]);
        if (! $response->successful()) {
            throw $this->fail($response, $this->config['api_key'] ?? null);
        }
        $ids = array_values(array_filter(array_map(fn ($m): string => (string) ($m['id'] ?? ''), (array) data_get($response->json(), 'data', []))));
        sort($ids, SORT_NATURAL | SORT_FLAG_CASE);

        return $ids;
    }

    private function url(string $path): string
    {
        return rtrim((string) ($this->config['base_url'] ?? 'https://api.anthropic.com'), '/').$path;
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return array_filter([
            'x-api-key' => (string) ($this->config['api_key'] ?? ''),
            'anthropic-version' => (string) ($this->config['version'] ?? '2023-06-01'),
            // Required when the key is an organization-level key rather than a workspace-scoped one.
            'anthropic-workspace-id' => (string) ($this->config['workspace_id'] ?? ''),
        ], fn (string $v): bool => $v !== '');
    }
}
