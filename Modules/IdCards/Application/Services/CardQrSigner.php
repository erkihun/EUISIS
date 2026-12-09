<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Services;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Signs the reference a card's QR carries (ADR 0067).
 *
 * The signature lets a checker with no network confirm that a QR was issued by
 * this system and not made up: it holds the public key and needs nothing else.
 * It says nothing about whether the card is still active — that is only known
 * online — and it adds no employee data to the QR: what is signed is the same
 * opaque card reference the QR already carries.
 *
 * ECDSA over P-256 with SHA-256 (ES256): available in every PHP OpenSSL build
 * and verifiable by any browser, so an offline checker can be a plain web page.
 *
 * A QR segment is `{keyId}.{signature}`: the key id names the key so keys can
 * be replaced while printed cards stay valid, and the signature is the raw
 * 64-byte r‖s value in base64url (86 characters).
 */
final class CardQrSigner
{
    /** The shape of a signature segment, for routes and the payload guard. */
    public const SEGMENT_PATTERN = '[A-Za-z0-9]{1,8}\.[A-Za-z0-9_-]{86}';

    private const KEY_ID_PATTERN = '/^[A-Za-z0-9]{1,8}$/D';

    /** Signing is on once a key id and a private key are configured. */
    public function enabled(): bool
    {
        return $this->signingKey() !== null;
    }

    /** The `{keyId}.{signature}` segment for a card reference, or null while signing is off. */
    public function sign(string $cardUuid): ?string
    {
        $key = $this->signingKey();
        if ($key === null) {
            return null;
        }

        $keyId = $this->keyId();
        if (! openssl_sign(self::message($keyId, $cardUuid), $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The card QR could not be signed.');
        }

        return $keyId.'.'.self::base64UrlEncode(self::derToRaw($der));
    }

    /** Whether a segment is a genuine signature of this card reference under a known key. */
    public function verify(string $cardUuid, string $segment): bool
    {
        if (preg_match('/^'.self::SEGMENT_PATTERN.'$/D', $segment) !== 1) {
            return false;
        }

        [$keyId, $encoded] = explode('.', $segment, 2);
        $publicKey = $this->publicKeysById()[$keyId] ?? null;
        $raw = self::base64UrlDecode($encoded);
        if ($publicKey === null || $raw === null || strlen($raw) !== 64) {
            return false;
        }

        return openssl_verify(self::message($keyId, $cardUuid), self::rawToDer($raw), $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * The public keys a checker needs, as JSON Web Keys. Public by nature:
     * they verify signatures and cannot make one.
     *
     * @return list<array{kty: string, crv: string, x: string, y: string, kid: string, alg: string, use: string}>
     */
    public function publicJwks(): array
    {
        $keys = [];
        foreach ($this->publicKeysById() as $keyId => $key) {
            $details = openssl_pkey_get_details($key);
            if (! is_array($details) || ! isset($details['ec']['x'], $details['ec']['y'])) {
                continue;
            }
            $keys[] = [
                'kty' => 'EC',
                'crv' => 'P-256',
                'x' => self::base64UrlEncode(str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)),
                'y' => self::base64UrlEncode(str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT)),
                'kid' => (string) $keyId,
                'alg' => 'ES256',
                'use' => 'sig',
            ];
        }

        return $keys;
    }

    /** The exact bytes that are signed. The first line keeps this key from signing anything else by accident. */
    public static function message(string $keyId, string $cardUuid): string
    {
        return "agelgay-card-qr-v1\n".$keyId."\n".strtolower($cardUuid);
    }

    /**
     * A new key pair, each half as base64 of its PEM so it fits one line of
     * an environment file.
     *
     * @return array{private: string, public: string}
     */
    public static function generateKeyPair(): array
    {
        $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
        $key = @openssl_pkey_new($options);
        $configFile = null;

        // Windows builds of PHP often ship without an openssl.cnf, and key
        // generation refuses to run without one. A minimal file is enough.
        if ($key === false) {
            $configFile = tempnam(sys_get_temp_dir(), 'cnf');
            file_put_contents($configFile, "[req]\ndistinguished_name = dn\n[dn]\n");
            $options['config'] = $configFile;
            $key = openssl_pkey_new($options);
        }

        try {
            if ($key === false || ! openssl_pkey_export($key, $private, null, $options)) {
                throw new RuntimeException('A signing key could not be generated: '.(openssl_error_string() ?: 'unknown OpenSSL error'));
            }
            $public = openssl_pkey_get_details($key)['key'] ?? null;
            if (! is_string($public)) {
                throw new RuntimeException('The public half of the new signing key could not be read.');
            }

            return ['private' => base64_encode($private), 'public' => base64_encode($public)];
        } finally {
            if ($configFile !== null) {
                @unlink($configFile);
            }
        }
    }

    private function keyId(): string
    {
        return trim((string) config('id_cards.qr.signing.key_id', ''));
    }

    private function signingKey(): ?OpenSSLAsymmetricKey
    {
        $encoded = trim((string) config('id_cards.qr.signing.private_key', ''));
        if ($encoded === '' || preg_match(self::KEY_ID_PATTERN, $this->keyId()) !== 1) {
            return null;
        }

        $pem = base64_decode($encoded, true);
        $key = is_string($pem) ? openssl_pkey_get_private($pem) : false;
        if ($key === false) {
            throw new RuntimeException('ID_CARD_QR_SIGNING_PRIVATE_KEY is not a usable private key.');
        }

        return $key;
    }

    /**
     * The current key and the retired ones, by key id. Retired keys stay so
     * cards printed under them keep verifying.
     *
     * @return array<string, OpenSSLAsymmetricKey>
     */
    private function publicKeysById(): array
    {
        $keys = [];

        foreach (explode(',', (string) config('id_cards.qr.signing.retired_public_keys', '')) as $entry) {
            [$keyId, $encoded] = array_pad(explode('=', trim($entry), 2), 2, '');
            $pem = base64_decode($encoded, true);
            $key = preg_match(self::KEY_ID_PATTERN, $keyId) === 1 && is_string($pem) && $pem !== ''
                ? openssl_pkey_get_public($pem)
                : false;
            if ($key !== false) {
                $keys[$keyId] = $key;
            }
        }

        $signingKey = $this->signingKey();
        if ($signingKey !== null) {
            $public = openssl_pkey_get_details($signingKey)['key'] ?? null;
            $key = is_string($public) ? openssl_pkey_get_public($public) : false;
            if ($key !== false) {
                $keys[$this->keyId()] = $key;
            }
        }

        return $keys;
    }

    /** OpenSSL returns an ASN.1 sequence of two integers; the QR carries the two 32-byte values. */
    private static function derToRaw(string $der): string
    {
        $offset = 2 + ((ord($der[1]) & 0x80) !== 0 ? ord($der[1]) & 0x7F : 0);
        $raw = '';
        foreach ([0, 1] as $_) {
            $length = ord($der[$offset + 1]);
            $value = ltrim(substr($der, $offset + 2, $length), "\0");
            $raw .= str_pad($value, 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }

    private static function rawToDer(string $raw): string
    {
        $body = '';
        foreach (str_split($raw, 32) as $value) {
            $value = ltrim($value, "\0");
            if ($value === '' || (ord($value[0]) & 0x80) !== 0) {
                $value = "\0".$value;
            }
            $body .= "\x02".chr(strlen($value)).$value;
        }

        return "\x30".chr(strlen($body)).$body;
    }

    private static function base64UrlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $text): ?string
    {
        $bytes = base64_decode(strtr($text, '-_', '+/'), true);

        return $bytes === false ? null : $bytes;
    }
}
