<?php

declare(strict_types=1);

namespace App\Services\Identity;

use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;

/**
 * The Fayda settings in effect (ADR 0058): a value saved in System Settings →
 * Fayda wins; an empty one falls back to config/fayda.php (.env).
 */
final class FaydaSettings
{
    public function __construct(private readonly SystemSettingsService $settings) {}

    public function get(string $key): mixed
    {
        $saved = $this->settings->get(SystemSettingsRegistry::GROUP_FAYDA, 'fayda_'.$key);

        return $saved === null || $saved === '' ? config('fayda.'.$key) : $saved;
    }

    public function string(string $key): ?string
    {
        $value = $this->get($key);

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    public function enabled(): bool
    {
        return filter_var($this->get('enabled'), FILTER_VALIDATE_BOOLEAN);
    }

    /** Where Fayda sends the person back: the saved address, else this system's callback route. */
    public function redirectUri(): string
    {
        return $this->string('redirect_uri') ?? route('identity.fayda.callback');
    }

    /**
     * A list setting, saved as text ("a, b" or "a b") or held as an array in config.
     *
     * @return list<string>
     */
    public function list(string $key, string $separator = ','): array
    {
        $value = $this->get($key);
        $items = is_array($value) ? $value : explode($separator, (string) $value);

        return array_values(array_filter(array_map(static fn ($item) => trim((string) $item), $items), static fn ($item) => $item !== ''));
    }
}
