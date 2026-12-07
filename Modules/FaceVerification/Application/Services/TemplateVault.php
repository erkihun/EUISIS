<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Modules\FaceVerification\Application\Exceptions\FaceVerificationNotConfigured;

/**
 * Seals and opens face templates with FACE_TEMPLATE_KEY (ADR 0063 §3),
 * AES-256-GCM, separate from APP_KEY. The plaintext is the feature model's
 * name and 128 float32 numbers; it never leaves this class except as numbers
 * for a comparison.
 */
class TemplateVault
{
    private ?Encrypter $encrypter = null;

    public function __construct(private readonly ?string $key) {}

    public function configured(): bool
    {
        return $this->rawKey() !== null;
    }

    /** @param list<float> $feature */
    public function seal(string $featureModel, array $feature): string
    {
        return $this->encrypter()->encryptString($featureModel."\n".base64_encode(pack('g*', ...$feature)));
    }

    /**
     * @return array{model: string, feature: list<float>}|null null when the ciphertext cannot be opened
     */
    public function open(string $sealed): ?array
    {
        try {
            $plain = $this->encrypter()->decryptString($sealed);
        } catch (DecryptException) {
            return null;
        }
        [$model, $packed] = array_pad(explode("\n", $plain, 2), 2, '');
        $bytes = base64_decode($packed, true);
        if ($model === '' || $bytes === false || strlen($bytes) !== 128 * 4) {
            return null;
        }
        $numbers = unpack('g*', $bytes);

        return ['model' => $model, 'feature' => array_values(array_map('floatval', $numbers === false ? [] : $numbers))];
    }

    private function encrypter(): Encrypter
    {
        if ($this->encrypter === null) {
            $raw = $this->rawKey();
            if ($raw === null) {
                throw new FaceVerificationNotConfigured('FACE_TEMPLATE_KEY is not set to a 32-byte key.');
            }
            $this->encrypter = new Encrypter($raw, 'aes-256-gcm');
        }

        return $this->encrypter;
    }

    private function rawKey(): ?string
    {
        $key = (string) $this->key;
        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7), true);
        }

        return strlen($key) === 32 ? $key : null;
    }
}
