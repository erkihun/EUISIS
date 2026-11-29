<?php

declare(strict_types=1);

namespace App\Services\Intelligence\AI;

use App\Services\Intelligence\AI\Providers\AnthropicProvider;
use App\Services\Intelligence\AI\Providers\OpenAiCompatibleProvider;
use App\Services\Intelligence\AI\Providers\Provider;
use App\Services\Intelligence\IntelligenceSettings;

/**
 * Builds the driver for the chosen provider (ADR 0041). Each of key, endpoint
 * and model comes from System Settings when saved there, else from that
 * provider's environment variables, else (endpoint only) the catalog default.
 * `describe()` tells the settings page where each value came from and what is
 * missing — never the key itself.
 */
final class AiProviderFactory
{
    public function __construct(private readonly IntelligenceSettings $settings) {}

    /** The configured driver, or null when the provider is `none`, incomplete or on a refused endpoint. */
    public function make(): ?Provider
    {
        $resolved = $this->resolve();

        return $resolved['missing'] === [] ? $resolved['driver'] : null;
    }

    /**
     * What is in effect for the saved provider, for the settings page.
     *
     * @return array{provider: string, endpoint: ?string, endpoint_source: string, key_source: string, model: ?string, model_source: string, missing: list<string>}
     */
    public function describe(): array
    {
        $resolved = $this->resolve();
        unset($resolved['driver']);

        return $resolved;
    }

    /** @return array{provider: string, driver: ?Provider, endpoint: ?string, endpoint_source: string, key_source: string, model: ?string, model_source: string, missing: list<string>} */
    private function resolve(): array
    {
        $provider = $this->settings->aiProvider();
        $spec = AiProviderCatalog::get($provider);
        if ($spec === null) {
            return ['provider' => $provider, 'driver' => null, 'endpoint' => null, 'endpoint_source' => 'missing', 'key_source' => 'missing', 'model' => null, 'model_source' => 'missing', 'missing' => ['provider']];
        }
        $env = (array) config('intelligence.ai.'.$provider, []);

        [$key, $keySource] = self::pick($this->settings->aiApiKey(), $env['api_key'] ?? null);
        [$base, $baseSource] = self::pick($this->settings->aiBaseUrl(), $env['base_url'] ?? null);
        if ($base === null && $spec['base_url'] !== null) {
            [$base, $baseSource] = [$spec['base_url'], 'default'];
        }
        [$model, $modelSource] = self::pick($this->settings->aiModel(), $env['model'] ?? null);

        $missing = [];
        if ($key === null && $spec['key_required']) {
            $missing[] = 'key';
        }
        if ($base === null) {
            $missing[] = 'endpoint';
        } elseif (! AiProviderCatalog::endpointAllowed($provider, $base)) {
            $missing[] = 'endpoint_insecure';
        }
        if ($model === null) {
            $missing[] = 'model';
        }

        $endpoint = $base === null ? null : ($spec['protocol'] === 'openai' ? AiProviderCatalog::apiRoot($provider, $base) : rtrim($base, '/'));
        $driver = $spec['protocol'] === 'anthropic'
            ? new AnthropicProvider(['base_url' => $base, 'api_key' => $key, 'model' => $model, 'version' => $env['version'] ?? '2023-06-01', 'workspace_id' => $env['workspace_id'] ?? null])
            : new OpenAiCompatibleProvider(['api_root' => $endpoint, 'api_key' => $key, 'model' => $model, 'auth' => $spec['auth'], 'key_required' => $spec['key_required'], 'token_param' => $spec['token_param'], 'reasoning' => $spec['reasoning']]);

        return [
            'provider' => $provider,
            'driver' => $driver,
            'endpoint' => $endpoint,
            'endpoint_source' => $base === null ? 'missing' : $baseSource,
            'key_source' => $key !== null ? $keySource : ($spec['key_required'] ? 'missing' : 'not_needed'),
            'model' => $model,
            'model_source' => $model === null ? 'missing' : $modelSource,
            'missing' => $missing,
        ];
    }

    /**
     * A driver for the model listing, which needs no model chosen yet.
     */
    public function makeForListing(): ?Provider
    {
        $resolved = $this->resolve();
        $blocking = array_diff($resolved['missing'], ['model']);
        if ($blocking !== [] || $resolved['driver'] === null) {
            return null;
        }

        return $resolved['driver'];
    }

    /** @return array{0: ?string, 1: string} */
    private static function pick(?string $setting, mixed $env): array
    {
        $setting = $setting !== null ? trim($setting) : '';
        if ($setting !== '') {
            return [$setting, 'settings'];
        }
        $env = trim((string) ($env ?? ''));

        return $env !== '' ? [$env, 'environment'] : [null, 'missing'];
    }
}
