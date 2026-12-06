<?php

declare(strict_types=1);

namespace App\Services\Identity;

use Illuminate\Support\Facades\File;

/**
 * This system's Fayda signing key (ADR 0058): an RSA key in a file outside
 * the web root (config fayda.private_key_path). Only its public half is ever
 * shown, for registration with the National ID Program.
 */
final class FaydaKeyStore
{
    public function __construct(private readonly FaydaSettings $settings) {}

    public function path(): string
    {
        return (string) config('fayda.private_key_path');
    }

    public function exists(): bool
    {
        return $this->privateKey() !== null;
    }

    public function privateKey(): ?string
    {
        $path = $this->path();
        $pem = is_file($path) ? file_get_contents($path) : false;

        return is_string($pem) && str_contains($pem, 'PRIVATE KEY') ? $pem : null;
    }

    /** Create a new key, replacing any earlier one. The new public key must be registered again. */
    public function generate(): void
    {
        $pem = self::newPrivateKey();
        if ($pem === null) {
            throw new \RuntimeException('OpenSSL could not create the key.');
        }

        File::ensureDirectoryExists(dirname($this->path()), 0700);
        File::put($this->path(), $pem);
        @chmod($this->path(), 0600);
    }

    /** The key id sent with every signed request: the saved one, else the key's RFC 7638 thumbprint. */
    public function keyId(): ?string
    {
        return $this->settings->string('key_id') ?? ($this->exists() ? $this->publicJwk()['kid'] : null);
    }

    /** @return array{kty: string, use: string, alg: string, kid: string, n: string, e: string}|null */
    public function publicJwk(): ?array
    {
        $pem = $this->privateKey();
        if ($pem === null) {
            return null;
        }

        $details = openssl_pkey_get_details(openssl_pkey_get_private($pem));
        $b64 = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $n = $b64($details['rsa']['n']);
        $e = $b64($details['rsa']['e']);

        return [
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => $this->settings->string('key_id') ?? $b64(hash('sha256', (string) json_encode(['e' => $e, 'kty' => 'RSA', 'n' => $n]), true)),
            'n' => $n,
            'e' => $e,
        ];
    }

    /**
     * A new 2048-bit RSA private key in PEM. On Windows OpenSSL needs a config
     * file to create keys; when OPENSSL_CONF is missing or wrong, the one
     * shipped with PHP is used.
     */
    public static function newPrivateKey(): ?string
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $shipped = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';

        foreach ([$options, is_file($shipped) ? [...$options, 'config' => $shipped] : null] as $attempt) {
            if ($attempt === null) {
                continue;
            }
            $key = @openssl_pkey_new($attempt);
            if ($key !== false && @openssl_pkey_export($key, $pem, null, $attempt)) {
                return $pem;
            }
        }

        return null;
    }
}
