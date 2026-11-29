<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Services\Intelligence\AI\AiProviderCatalog;
use App\Services\SystemSettings\SystemSettingsRegistry;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Intelligence settings group. The rules are the registry's own, so the
 * form, the request and the typed reader (IntelligenceSettings) cannot drift.
 * Detection limits are nullable: blank means "not configured", and a rule
 * without a limit counts nothing. The endpoint must be https, or plain http
 * to this machine or the local network for a local provider (ADR 0041); a
 * saved API key can be removed with `clear`.
 */
class UpdateIntelligenceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('system-settings.manageIntelligence') ?? false;
    }

    public function rules(): array
    {
        $rules = collect(SystemSettingsRegistry::group(SystemSettingsRegistry::GROUP_INTELLIGENCE))
            ->map(fn (array $definition): array => $definition['validation_rules'])
            ->all();

        $rules['ai_base_url'][] = function (string $attribute, mixed $value, Closure $fail): void {
            $provider = (string) $this->input('ai_provider', 'none');
            if (is_string($value) && trim($value) !== '' && AiProviderCatalog::has($provider) && ! AiProviderCatalog::endpointAllowed($provider, trim($value))) {
                $fail(__('settings.validation.ai_endpoint_insecure'));
            }
        };
        $rules['clear'] = ['nullable', 'array'];
        $rules['clear.*'] = ['string', Rule::in(['ai_api_key'])];

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $label = app()->getLocale() === 'am' ? 'label_am' : 'label_en';

        return collect(SystemSettingsRegistry::group(SystemSettingsRegistry::GROUP_INTELLIGENCE))
            ->map(fn (array $definition): string => (string) ($definition[$label] ?? $definition['label_en']))
            ->all();
    }
}
