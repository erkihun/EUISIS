<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use Modules\IdCards\Contracts\Data\IdCardTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIdCardSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('system-settings.manageIdCards') ?? false;
    }

    public function rules(): array
    {
        // Design now belongs to each ID card template, so these fields are no
        // longer part of the settings form. They stay accepted-if-sent for
        // legacy clients, and validated when they are.
        $hex = ['sometimes', 'required', 'regex:/^#[0-9A-Fa-f]{6}$/'];

        return [
            'template' => ['sometimes', 'required', Rule::enum(IdCardTemplate::class)],
            'front_bg_from' => $hex,
            'front_bg_to' => $hex,
            'front_text_primary' => $hex,
            'front_text_secondary' => $hex,
            'front_name_font_size' => ['sometimes', 'required', Rule::in(['xs', 'sm', 'base', 'lg'])],
            'front_label_font_size' => ['sometimes', 'required', Rule::in(['xs', 'sm'])],
            'city_name_en' => ['required', 'string', 'max:120'],
            'city_name_am' => ['required', 'string', 'max:120'],
            'bureau_name_en' => ['required', 'string', 'max:120'],
            'bureau_name_am' => ['required', 'string', 'max:120'],
            'show_photo' => ['required', 'boolean'],
            'show_card_number' => ['required', 'boolean'],
            'show_qr' => ['required', 'boolean'],
            'show_return_notice' => ['required', 'boolean'],
            'verification_url' => ['nullable', 'url', 'max:255'],
            'back_bg_from' => $hex,
            'back_bg_to' => $hex,
            'back_text_color' => $hex,
            'back_notice_am' => ['required', 'string', 'max:200'],
            'back_notice_en' => ['required', 'string', 'max:200'],
            'show_magnetic_stripe' => ['required', 'boolean'],
            // Capped at 200 to match the clamp in IdCardLayoutSettingsService.
            'qr_size' => ['required', Rule::in(['80', '100', '120', '140', '160', '180', '200'])],
            'card_padding' => ['sometimes', 'required', Rule::in(['compact', 'normal', 'spacious'])],
        ];
    }
}
