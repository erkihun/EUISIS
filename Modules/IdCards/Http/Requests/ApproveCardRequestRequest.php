<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\IdCards\Domain\Models\CardRequest;

class ApproveCardRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        $cardRequest = $this->route('cardRequest');

        return $cardRequest instanceof CardRequest
            ? $this->user()?->can('approve', $cardRequest) ?? false
            : $this->user()?->can('id-cards.approveRequest') ?? false;
    }

    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
