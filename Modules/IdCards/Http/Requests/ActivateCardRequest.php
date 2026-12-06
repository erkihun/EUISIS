<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\IdCard;

class ActivateCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        $card = $this->route('card');

        if (! $card instanceof IdCard) {
            return false;
        }

        if ($card->status !== CardStatus::Issued) {
            return false;
        }

        return $this->user()?->can('activate', $card) ?? false;
    }

    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
