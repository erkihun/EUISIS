<?php

declare(strict_types=1);

namespace App\Support\Identity;

use App\Support\Security\NationalIdHash;

/**
 * One place for what a national ID number looks like (ADR 0058).
 *
 * Fayda issues two numbers to the same person: the FIN (Fayda Identification
 * Number, 12 digits, sent by SMS) and the FAN (Fayda Alias Number, printed on
 * the card, 16 digits). Both are accepted; the lengths come from
 * config/fayda.php `formats`, so a change by the National ID Program is a
 * configuration change, not a code change.
 *
 * Every form, import and API that takes a national ID normalises it here and
 * validates it with rules(), so the hash used for uniqueness and for matching
 * with Fayda is always computed from the same digits.
 */
final class NationalId
{
    public const TYPE_FIN = 'fin';

    public const TYPE_FAN = 'fan';

    /** Strip spaces, hyphens and dots; '' becomes null. Other characters stay, so validation can refuse them. */
    public static function normalize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = preg_replace('/[\s\-.]+/u', '', trim((string) $value));

        return $clean === null || $clean === '' ? null : $clean;
    }

    /** 'fin', 'fan' or null when the value is not a valid national ID. */
    public static function type(?string $value): ?string
    {
        $value = self::normalize($value);
        if ($value === null || preg_match('/^\d+$/', $value) !== 1) {
            return null;
        }

        foreach (self::formats() as $type => $length) {
            if (strlen($value) === $length) {
                return $type;
            }
        }

        return null;
    }

    public static function isValid(?string $value): bool
    {
        return self::type($value) !== null;
    }

    /** The lookup hash of the normalised number. */
    public static function hash(mixed $value): ?string
    {
        return NationalIdHash::of(self::normalize($value));
    }

    /** Last four digits only: '**** 1234'. */
    public static function mask(?string $value): ?string
    {
        $value = self::normalize($value);

        return $value === null ? null : '**** '.mb_substr($value, -4);
    }

    /** The regex every validator uses, built from the configured lengths. */
    public static function pattern(): string
    {
        $lengths = array_unique(array_map('intval', array_values(self::formats())));
        sort($lengths);

        return '/^(?:'.implode('|', array_map(static fn (int $n): string => '\d{'.$n.'}', $lengths)).')$/';
    }

    /**
     * Validation rules for a national ID field.
     *
     * @return list<string>
     */
    public static function rules(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'regex:'.self::pattern()];
    }

    /** @return array<string, int> */
    public static function formats(): array
    {
        $formats = config('fayda.formats');

        return is_array($formats) && $formats !== []
            ? array_map('intval', $formats)
            : [self::TYPE_FIN => 12, self::TYPE_FAN => 16];
    }
}
