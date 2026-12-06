<?php

declare(strict_types=1);

namespace App\Services\Identity;

use Throwable;

/**
 * The checks behind System Settings → Fayda "Check connection" and
 * `php artisan fayda:check` (ADR 0058): every value present, Fayda's
 * addresses and public keys reachable, our key able to sign. Sends no
 * personal data.
 */
final class FaydaConnectionCheck
{
    public function __construct(
        private readonly FaydaSettings $settings,
        private readonly FaydaKeyStore $keys,
        private readonly FaydaEsignetProvider $provider,
    ) {}

    /** @return list<array{check: string, ok: bool, detail: string}> */
    public function run(): array
    {
        $results = [];
        $check = function (string $name, callable $test) use (&$results): void {
            try {
                $results[] = ['check' => $name, 'ok' => true, 'detail' => (string) ($test() ?? '')];
            } catch (Throwable $e) {
                $results[] = ['check' => $name, 'ok' => false, 'detail' => $e->getMessage()];
            }
        };
        $required = fn (?string $value): string => $value ?? throw new \RuntimeException('missing');

        $check('enabled', fn () => $this->settings->enabled() ? 'on' : throw new \RuntimeException('off'));
        $check('client_id', fn () => $required($this->settings->string('client_id')));
        $check('redirect_uri', fn () => $this->settings->redirectUri());
        foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri'] as $name) {
            $check($name, fn () => $this->provider->endpoint($name));
        }
        $check('fayda_keys', fn () => count($this->provider->jwks(true)['keys'] ?? []).' key(s)');
        $check('signing_key', function (): string {
            $this->provider->clientAssertion('https://example.invalid/token');

            return (string) $this->keys->keyId();
        });

        return $results;
    }
}
