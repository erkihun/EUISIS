<?php

declare(strict_types=1);

namespace App\Contracts\Identity;

/**
 * What Fayda confirmed about a person (ADR 0058).
 *
 * `subject` is the token Fayda gives this system for the person; it is what
 * links the identity to an employee. The other values are what was asked for
 * in config('fayda.claims') and may be null when Fayda did not send them.
 * They are compared with the employee record and never stored as such.
 */
final readonly class VerifiedIdentity
{
    /** @param array<string, mixed> $claims every claim received, for comparison */
    public function __construct(
        public string $subject,
        public ?string $name = null,
        public ?string $birthdate = null,
        public ?string $gender = null,
        public ?string $phoneNumber = null,
        public ?string $individualId = null,
        public ?string $method = null,
        public array $claims = [],
    ) {}

    /** @param array<string, mixed> $claims */
    public static function fromClaims(array $claims, ?string $method = null): self
    {
        $text = static function (mixed $value): ?string {
            if (is_array($value)) {
                // Fayda may send a claim per language: {"eng": "...", "amh": "..."} or a list.
                $value = $value['eng'] ?? $value['en'] ?? reset($value);
                if (is_array($value)) {
                    $value = $value['value'] ?? null;
                }
            }

            return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
        };

        $subject = $text($claims['sub'] ?? null);
        if ($subject === null) {
            throw new NationalIdentityException('The identity answer has no subject.');
        }

        return new self(
            subject: $subject,
            name: $text($claims['name'] ?? null),
            birthdate: $text($claims['birthdate'] ?? null),
            gender: $text($claims['gender'] ?? null),
            phoneNumber: $text($claims['phone_number'] ?? null),
            individualId: $text($claims['individual_id'] ?? null),
            method: $method,
            claims: $claims,
        );
    }
}
