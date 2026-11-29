<?php

declare(strict_types=1);

namespace App\Services\Intelligence\AI;

/**
 * The providers the AI gateway can talk to (ADR 0041). Two wire protocols
 * cover them all: `openai` (the /chat/completions shape that OpenAI, Gemini,
 * Azure OpenAI, Mistral, DeepSeek, Groq, OpenRouter, Ollama and most local
 * servers speak) and `anthropic` (the Messages API).
 *
 * Model names are deliberately not listed here: they change every few months.
 * The settings page asks the provider for its current list instead.
 *
 * Fields per provider:
 * - protocol      openai | anthropic
 * - base_url      default endpoint (null: the administrator must give one)
 * - auth          bearer | api-key (Azure) | x-api-key (Anthropic) | none
 * - key_required  false for local servers (Ollama, custom)
 * - token_param   max_tokens | max_completion_tokens (OpenAI's current name)
 * - reasoning     reasoning_effort to send, or null; dropped if a model refuses it
 * - local_http    plain http is allowed (a server on this machine or the LAN)
 */
final class AiProviderCatalog
{
    public const NONE = 'none';

    /** @var array<string, array{protocol: string, base_url: ?string, auth: string, key_required: bool, token_param: string, reasoning: ?string, local_http: bool, base_hint: ?string}> */
    private const PROVIDERS = [
        'openai' => ['protocol' => 'openai', 'base_url' => 'https://api.openai.com/v1', 'auth' => 'bearer', 'key_required' => true, 'token_param' => 'max_completion_tokens', 'reasoning' => 'low', 'local_http' => false, 'base_hint' => null],
        'anthropic' => ['protocol' => 'anthropic', 'base_url' => 'https://api.anthropic.com', 'auth' => 'x-api-key', 'key_required' => true, 'token_param' => 'max_tokens', 'reasoning' => null, 'local_http' => false, 'base_hint' => null],
        'gemini' => ['protocol' => 'openai', 'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'auth' => 'bearer', 'key_required' => true, 'token_param' => 'max_tokens', 'reasoning' => null, 'local_http' => false, 'base_hint' => null],
        'azure_openai' => ['protocol' => 'openai', 'base_url' => null, 'auth' => 'api-key', 'key_required' => true, 'token_param' => 'max_completion_tokens', 'reasoning' => 'low', 'local_http' => false, 'base_hint' => 'https://<resource>.openai.azure.com'],
        'mistral' => ['protocol' => 'openai', 'base_url' => 'https://api.mistral.ai/v1', 'auth' => 'bearer', 'key_required' => true, 'token_param' => 'max_tokens', 'reasoning' => null, 'local_http' => false, 'base_hint' => null],
        'deepseek' => ['protocol' => 'openai', 'base_url' => 'https://api.deepseek.com/v1', 'auth' => 'bearer', 'key_required' => true, 'token_param' => 'max_tokens', 'reasoning' => null, 'local_http' => false, 'base_hint' => null],
        'groq' => ['protocol' => 'openai', 'base_url' => 'https://api.groq.com/openai/v1', 'auth' => 'bearer', 'key_required' => true, 'token_param' => 'max_tokens', 'reasoning' => null, 'local_http' => false, 'base_hint' => null],
        'openrouter' => ['protocol' => 'openai', 'base_url' => 'https://openrouter.ai/api/v1', 'auth' => 'bearer', 'key_required' => true, 'token_param' => 'max_tokens', 'reasoning' => null, 'local_http' => false, 'base_hint' => null],
        'ollama' => ['protocol' => 'openai', 'base_url' => 'http://localhost:11434/v1', 'auth' => 'bearer', 'key_required' => false, 'token_param' => 'max_tokens', 'reasoning' => null, 'local_http' => true, 'base_hint' => null],
        'openai_compatible' => ['protocol' => 'openai', 'base_url' => null, 'auth' => 'bearer', 'key_required' => false, 'token_param' => 'max_tokens', 'reasoning' => null, 'local_http' => true, 'base_hint' => 'https://ai.example.org/v1'],
    ];

    /** Every value the provider setting accepts, `none` first. @return list<string> */
    public static function keys(): array
    {
        return [self::NONE, ...array_keys(self::PROVIDERS)];
    }

    public static function has(string $provider): bool
    {
        return isset(self::PROVIDERS[$provider]);
    }

    /** @return array{protocol: string, base_url: ?string, auth: string, key_required: bool, token_param: string, reasoning: ?string, local_http: bool, base_hint: ?string}|null */
    public static function get(string $provider): ?array
    {
        return self::PROVIDERS[$provider] ?? null;
    }

    /** What the settings page needs to describe each provider (no secrets). @return array<string, array<string, mixed>> */
    public static function forUi(): array
    {
        return array_map(fn (array $p): array => [
            'default_base_url' => $p['base_url'],
            'base_hint' => $p['base_hint'],
            'key_required' => $p['key_required'],
            'base_required' => $p['base_url'] === null,
        ], self::PROVIDERS);
    }

    /**
     * The OpenAI-protocol API root for a base URL: kept when it already ends in a
     * version (`/v1`, `/v1beta/openai`, `/openai/v1`…), otherwise `/v1` is added.
     * Azure resource endpoints get `/openai/v1`, the v1 API that needs no api-version.
     */
    public static function apiRoot(string $provider, string $baseUrl): string
    {
        $base = rtrim(trim($baseUrl), '/');
        $path = (string) parse_url($base, PHP_URL_PATH);
        if ($provider === 'azure_openai' && ! str_contains($path, '/openai')) {
            return $base.'/openai/v1';
        }
        if (preg_match('~/(v\d+[a-z0-9]*)(/openai)?$|/openai$~i', $path) === 1) {
            return $base;
        }

        return $base.'/v1';
    }

    /**
     * Whether an endpoint may be used: https always; plain http only for a
     * provider that runs locally and only to this machine or a private network,
     * so a key never crosses the internet unencrypted.
     */
    public static function endpointAllowed(string $provider, string $url): bool
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '' || ! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        if ($scheme === 'https') {
            return true;
        }
        $spec = self::get($provider);
        if ($spec === null || ! $spec['local_http']) {
            return false;
        }
        if (in_array($host, ['localhost', '127.0.0.1', '::1', 'host.docker.internal'], true) || str_ends_with($host, '.local')) {
            return true;
        }

        // A literal private or loopback address (10/8, 172.16/12, 192.168/16, fc00::/7, 127/8),
        // never link-local (169.254/16 holds cloud metadata services) or the unspecified address.
        if (str_starts_with($host, '169.254.') || str_starts_with($host, 'fe80:') || in_array($host, ['0.0.0.0', '::'], true)) {
            return false;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
