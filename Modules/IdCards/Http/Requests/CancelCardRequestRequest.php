<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\IdCards\Domain\Models\CardRequest;

class CancelCardRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        $cardRequest = $this->route('cardRequest');

        return $cardRequest instanceof CardRequest
            ? $this->user()?->can('cancel', $cardRequest) ?? false
            : ($this->user()?->can('id-cards.submitRequest') || $this->user()?->can('cards.manage')) ?? false;
    }

    public function rules(): array
    {
        return [
            'cancellation_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
