<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Services\SystemSettings\SystemSettingsRegistry;
use Illuminate\Foundation\Http\FormRequest;

/** System Settings → Fayda (ADR 0058). The rules are the registry's, field by field. */
class UpdateFaydaSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('system-settings.manageFayda') ?? false;
    }

    public function rules(): array
    {
        return collect(SystemSettingsRegistry::group(SystemSettingsRegistry::GROUP_FAYDA))
            ->map(fn (array $field): array => $field['validation_rules'] ?? ['nullable'])
            ->all();
    }
}
