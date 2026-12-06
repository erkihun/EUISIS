<?php

declare(strict_types=1);

namespace App\Services\Identity;

use App\Contracts\Identity\NationalIdentityException;
use App\Contracts\Identity\NationalIdentityProvider;
use App\Contracts\Identity\VerifiedIdentity;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use stdClass;
use Throwable;

/**
 * Fayda through VeriFayda 2.0 (eSignet): OpenID Connect with PKCE and
 * private_key_jwt client authentication (ADR 0058).
 *
 * Every address, key and claim comes from config/fayda.php. The ID token and
 * the userinfo answer (a signed JWT) are both checked against Fayda's
 * published keys; the subject of the two must agree.
 */
final class FaydaEsignetProvider implements NationalIdentityProvider
{
    public function __construct(
        private readonly FaydaSettings $settings,
        private readonly FaydaKeyStore $keys,
    ) {}

    public function isEnabled(): bool
    {
        return $this->settings->enabled()
            && $this->settings->string('client_id') !== null
            && ($this->settings->string('discovery_url') !== null || $this->settings->string('authorization_endpoint') !== null);
    }

    public function authorizationUrl(string $state, string $nonce, string $codeVerifier): string
    {
        $this->ensureEnabled();

        $userinfo = [];
        foreach ($this->settings->list('claims') as $claim) {
            $userinfo[$claim] = ['essential' => true];
        }

        $query = array_filter([
            'response_type' => 'code',
            'client_id' => $this->settings->string('client_id'),
            'redirect_uri' => $this->settings->redirectUri(),
            'scope' => implode(' ', $this->settings->list('scopes', ' ')),
            'state' => $state,
            'nonce' => $nonce,
            'acr_values' => $this->settings->string('acr_values'),
            'claims' => json_encode(['userinfo' => $userinfo, 'id_token' => new stdClass], JSON_UNESCAPED_SLASHES),
            'code_challenge' => self::challenge($codeVerifier),
            'code_challenge_method' => 'S256',
            'ui_locales' => $this->settings->string('ui_locales'),
            'claims_locales' => $this->settings->string('claims_locales'),
        ], static fn ($value) => $value !== null && $value !== '');

        $endpoint = $this->endpoint('authorization_endpoint');

        return $endpoint.(str_contains($endpoint, '?') ? '&' : '?').http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function complete(string $code, string $nonce, string $codeVerifier): VerifiedIdentity
    {
        $this->ensureEnabled();
        $tokenEndpoint = $this->endpoint('token_endpoint');

        try {
            $response = Http::asForm()->acceptJson()->timeout((int) config('fayda.timeout', 15))->post($tokenEndpoint, [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->settings->redirectUri(),
                'client_id' => $this->settings->string('client_id'),
                'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
                'client_assertion' => $this->clientAssertion($tokenEndpoint),
                'code_verifier' => $codeVerifier,
            ]);
        } catch (Throwable $e) {
            throw new NationalIdentityException('Fayda could not be reached.', previous: $e);
        }

        if (! $response->successful() || ! is_string($response->json('access_token')) || ! is_string($response->json('id_token'))) {
            throw new NationalIdentityException('Fayda refused the code (HTTP '.$response->status().').');
        }

        $idToken = $this->decode($response->json('id_token'));
        $this->checkIdToken($idToken, $nonce);

        try {
            $userinfo = Http::withToken($response->json('access_token'))->timeout((int) config('fayda.timeout', 15))
                ->get($this->endpoint('userinfo_endpoint'));
        } catch (Throwable $e) {
            throw new NationalIdentityException('Fayda userinfo could not be reached.', previous: $e);
        }
        if (! $userinfo->successful()) {
            throw new NationalIdentityException('Fayda refused the userinfo request (HTTP '.$userinfo->status().').');
        }

        $body = trim($userinfo->body());
        $claims = str_starts_with($body, '{') ? (array) $userinfo->json() : $this->decode($body);

        if (($claims['sub'] ?? null) !== ($idToken['sub'] ?? null)) {
            throw new NationalIdentityException('The userinfo answer is for another person.');
        }

        return VerifiedIdentity::fromClaims($claims, self::method((string) ($idToken['acr'] ?? '')));
    }

    /** The PKCE S256 challenge for a verifier. */
    public static function challenge(string $codeVerifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
    }

    /** 'fayda_biometric', 'fayda_otp' or 'fayda', from the acr Fayda reports. */
    public static function method(string $acr): string
    {
        return match (true) {
            str_contains($acr, 'biometric') => 'fayda_biometric',
            str_contains($acr, 'generated-code'), str_contains($acr, 'otp') => 'fayda_otp',
            default => 'fayda',
        };
    }

    /**
     * The endpoint from config, or else from the discovery document.
     */
    public function endpoint(string $name): string
    {
        $value = $this->settings->string($name);
        if (! filled($value)) {
            $value = $this->discovery()[$name] ?? null;
        }
        if (! is_string($value) || $value === '') {
            throw new NationalIdentityException("Fayda {$name} is not configured.");
        }

        return $value;
    }

    /** @return array<string, mixed> */
    public function discovery(): array
    {
        $url = $this->settings->string('discovery_url');
        if (! filled($url)) {
            return [];
        }

        return Cache::remember('fayda:discovery:'.sha1((string) $url), (int) config('fayda.cache_seconds', 3600), function () use ($url): array {
            $response = Http::acceptJson()->timeout((int) config('fayda.timeout', 15))->get((string) $url);
            if (! $response->successful() || ! is_array($response->json())) {
                throw new NationalIdentityException('Fayda discovery document could not be read.');
            }

            return $response->json();
        });
    }

    /** @return array<string, mixed> Fayda's published public keys (JWKS). */
    public function jwks(bool $fresh = false): array
    {
        $uri = $this->endpoint('jwks_uri');
        $key = 'fayda:jwks:'.sha1($uri);
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, (int) config('fayda.cache_seconds', 3600), function () use ($uri): array {
            $response = Http::acceptJson()->timeout((int) config('fayda.timeout', 15))->get($uri);
            if (! $response->successful() || ! is_array($response->json('keys'))) {
                throw new NationalIdentityException('Fayda public keys could not be read.');
            }

            return $response->json();
        });
    }

    /** The signed client assertion (private_key_jwt) for the token request. */
    public function clientAssertion(string $audience): string
    {
        $pem = $this->keys->privateKey();
        if ($pem === null) {
            throw new NationalIdentityException('The Fayda private key is missing: create it in System Settings → Fayda or with php artisan fayda:keys.');
        }

        $now = time();
        $clientId = (string) $this->settings->string('client_id');

        return JWT::encode([
            'iss' => $clientId,
            'sub' => $clientId,
            'aud' => $audience,
            'iat' => $now,
            'exp' => $now + 300,
            'jti' => (string) Str::uuid(),
        ], $pem, 'RS256', $this->keys->keyId());
    }

    /**
     * Verify a JWT against Fayda's keys; on an unknown key id fetch the keys
     * once more (Fayda may have rotated them).
     *
     * @return array<string, mixed>
     */
    private function decode(string $jwt): array
    {
        JWT::$leeway = (int) config('fayda.leeway', 60);

        foreach ([false, true] as $fresh) {
            try {
                $payload = JWT::decode($jwt, JWK::parseKeySet($this->jwks($fresh), 'RS256'));

                return json_decode((string) json_encode($payload), true) ?: [];
            } catch (NationalIdentityException $e) {
                throw $e;
            } catch (Throwable $e) {
                if ($fresh) {
                    throw new NationalIdentityException('A Fayda answer failed its signature or time check.', previous: $e);
                }
            }
        }

        throw new NationalIdentityException('A Fayda answer could not be verified.');
    }

    /** @param array<string, mixed> $token */
    private function checkIdToken(array $token, string $nonce): void
    {
        $issuer = $this->settings->string('issuer') ?? ($this->discovery()['issuer'] ?? null);
        if (filled($issuer) && ($token['iss'] ?? null) !== $issuer) {
            throw new NationalIdentityException('The ID token comes from another issuer.');
        }

        $audience = (array) ($token['aud'] ?? []);
        if (! in_array($this->settings->string('client_id'), $audience, true)) {
            throw new NationalIdentityException('The ID token is meant for another system.');
        }

        if (! hash_equals($nonce, (string) ($token['nonce'] ?? ''))) {
            throw new NationalIdentityException('The ID token does not answer this sign-in.');
        }

        if (! is_string($token['sub'] ?? null) || $token['sub'] === '') {
            throw new NationalIdentityException('The ID token has no subject.');
        }
    }

    private function ensureEnabled(): void
    {
        if (! $this->isEnabled()) {
            throw new NationalIdentityException('The Fayda connection is switched off.');
        }
    }
}
