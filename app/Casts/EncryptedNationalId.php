<?php

declare(strict_types=1);

namespace App\Casts;

use App\Support\Identity\NationalId;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

/**
 * A national ID kept encrypted at rest with its lookup hash beside it
 * (ADR 0058). Usage: `'national_id' => EncryptedNationalId::class.':national_id_hash'`.
 *
 * Setting the attribute normalises the number, stores it encrypted and fills
 * the hash column, so uniqueness checks and matching (with Fayda or between
 * modules) use the hash and never the plain number. A row written before the
 * column was encrypted still reads back as its plain value.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class EncryptedNationalId implements CastsAttributes
{
    public function __construct(private readonly string $hashColumn = 'national_id_hash') {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return (string) decrypt((string) $value);
        } catch (DecryptException) {
            return (string) $value;
        }
    }

    /** @return array<string, string|null> */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        $plain = NationalId::normalize($value);

        return [
            $key => $plain !== null ? encrypt($plain) : null,
            $this->hashColumn => NationalId::hash($plain),
        ];
    }
}
