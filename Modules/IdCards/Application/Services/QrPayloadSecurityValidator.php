<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Services;

use Modules\IdCards\Domain\Models\IdCard;

/**
 * Guards what may be encoded into a card's QR code.
 *
 * The QR is printed on plastic and readable by anyone holding the card, so it
 * carries a public verification URL and nothing else. Any employee data in the
 * payload would be permanently disclosed to every scanner, with no consent and
 * no way to revoke it short of reprinting the card.
 *
 * This validator is the last gate before rendering: it rejects a payload that
 * is not a bare verification URL, rather than trying to sanitise one.
 */
final class QrPayloadSecurityValidator
{
    /**
     * Query strings and fragments are refused outright — they are where
     * employee data would be smuggled in as parameters.
     */
    private const FORBIDDEN_CHARS = ['?', '#', '&', '=', ';', ' '];

    /**
     * Field names that must never appear in a payload, whatever their value.
     * Matched case-insensitively against the raw payload.
     */
    private const FORBIDDEN_KEYS = [
        'employee_id', 'employee_number', 'employeeid', 'employeenumber',
        'national_id', 'nationalid', 'fin', 'fan',
        'name', 'full_name', 'fullname', 'first_name', 'last_name',
        'phone', 'mobile', 'tel', 'email', 'mail',
        'organization', 'organisation', 'org', 'bureau', 'department',
        'position', 'job_title', 'jobtitle', 'grade', 'salary',
        'service', 'entitlement', 'cafeteria', 'transport',
        'dob', 'date_of_birth', 'gender', 'address',
    ];

    /**
     * Reject a payload that is anything other than a public verification URL.
     *
     * @throws QrPayloadContainsPiiException
     */
    /** @var array<string, true> Address-and-path parts of QR texts kept for cards in circulation. */
    private array $issuedPrefixes = [];

    /**
     * Records the address a kept QR text was issued under, so the text keeps
     * passing after the configured address has moved on. Only the part in front
     * of the card reference is taken; the reference is still checked.
     */
    public function trustIssuedPayload(string $payload, string $reference): void
    {
        $at = stripos($payload, '/'.$reference);

        if ($at !== false && preg_match('#^https?://[^/?\#\s]+(/[A-Za-z0-9/_-]*)?$#', substr($payload, 0, $at)) === 1) {
            $this->issuedPrefixes[substr($payload, 0, $at + 1)] = true;
        }
    }

    public function assertSafe(string $payload): void
    {
        $trimmed = $this->withoutSignature(trim($payload));

        // A JSON object is the classic way employee data ends up in a QR.
        if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
            throw QrPayloadContainsPiiException::structuredData();
        }

        foreach (self::FORBIDDEN_CHARS as $char) {
            if (str_contains($trimmed, $char)) {
                throw QrPayloadContainsPiiException::forbiddenCharacter($char);
            }
        }

        // Only what could carry employee data is searched for field names. The
        // configured origin is operator-chosen (a host such as "*.org" or
        // "civilservice.gov.et" is not PII), and a recognised public route
        // contributes only its opaque reference — "/service-feedback/{token}"
        // would otherwise be refused for naming "service".
        $lower = mb_strtolower($this->searchablePart($trimmed));

        foreach (self::FORBIDDEN_KEYS as $key) {
            if (str_contains($lower, $key)) {
                throw QrPayloadContainsPiiException::forbiddenField($key);
            }
        }
    }

    /**
     * A card QR may end in a signature segment (ADR 0067). It is fixed-length
     * random-looking base64url, so it cannot carry a readable value, yet by
     * chance it can spell a field name or a short employee value. It is set
     * aside here and everything before it is checked as usual.
     */
    private function withoutSignature(string $payload): string
    {
        return preg_replace('#/'.CardQrSigner::SEGMENT_PATTERN.'$#D', '', $payload) ?? $payload;
    }

    /**
     * The part of a payload that is checked for field names: the opaque
     * reference of a recognised public route on a trusted origin, the path of
     * any other URL on a trusted origin, and the whole payload otherwise.
     */
    private function searchablePart(string $payload): string
    {
        // A text the system itself issued and kept (ADR 0073) stays valid after
        // the address it was issued under is no longer the configured one.
        foreach (array_keys($this->issuedPrefixes) as $prefix) {
            if (str_starts_with($payload, $prefix)
                && preg_match('#^[A-Za-z0-9-]{8,128}$#', substr($payload, strlen($prefix))) === 1) {
                return substr($payload, strlen($prefix));
            }
        }

        foreach ($this->trustedOrigins() as $origin) {
            if (strcasecmp(substr($payload, 0, strlen($origin)), $origin) !== 0) {
                continue;
            }
            $path = substr($payload, strlen($origin));
            if ($path !== '' && $path[0] !== '/') {
                continue; // "https://app.example.org.evil.test" is not the trusted origin.
            }
            foreach ($this->publicRoutePrefixes() as $prefix) {
                if (preg_match('#^/'.preg_quote($prefix, '#').'/([A-Za-z0-9-]{8,128})$#', $path, $match) === 1) {
                    return $match[1];
                }
            }

            return $path;
        }

        return $payload;
    }

    /** @return list<string> scheme://host[:port] of APP_URL and the QR base URL */
    private function trustedOrigins(): array
    {
        $origins = [];
        foreach ([config('app.url'), config('id_cards.qr.base_url')] as $url) {
            $parts = is_string($url) ? parse_url(trim($url)) : false;
            if (is_array($parts) && isset($parts['scheme'], $parts['host'])) {
                $origins[] = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
            }
        }

        return array_values(array_unique($origins));
    }

    /** @return list<string> single-segment public routes a card QR may point at */
    private function publicRoutePrefixes(): array
    {
        $base = parse_url(trim((string) config('id_cards.qr.base_url', '')), PHP_URL_PATH);

        return array_values(array_filter(array_unique([
            'id-checker', 'verify/card', 'service-feedback',
            trim((string) config('id_cards.qr.short_path', 'c'), '/'),
            is_string($base) ? trim($base, '/') : '',
        ]), static fn (string $prefix): bool => $prefix !== ''));
    }

    /**
     * Check a payload against one card's own data, catching a value that is
     * PII without naming a field — a bare phone number or employee number
     * appended to the URL, for instance.
     *
     * @throws QrPayloadContainsPiiException
     */
    public function assertCarriesNoCardData(string $payload, IdCard $card): void
    {
        $this->assertSafe($payload);

        $employee = $card->employee;

        $sensitive = array_filter([
            $employee?->employee_number,
            $employee?->full_name,
            $employee?->name_en,
            $employee?->phone,
            $employee?->email,
            $employee?->national_id,
            // The card number identifies the plastic and is printed in the
            // clear, but it still has no place in a scannable payload.
            $card->card_number,
        ], static fn ($value): bool => is_string($value) && mb_strlen(trim($value)) >= 3);

        $lower = mb_strtolower($this->withoutSignature(trim($payload)));

        foreach ($sensitive as $value) {
            if (str_contains($lower, mb_strtolower(trim((string) $value)))) {
                throw QrPayloadContainsPiiException::employeeValue();
            }
        }
    }
}
