<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\IdCard;

class ReinstateCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        $card = $this->route('card');

        // Status guard here too: Gate::before lets a Super Admin past the policy.
        if (! $card instanceof IdCard || $card->status !== CardStatus::Suspended) {
            return false;
        }

        return $this->user()?->can('reinstate', $card) ?? false;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }
}
