<?php

declare(strict_types=1);

namespace Modules\IdCards\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Domain\Models\IdCard;

class ReportDamagedCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        $card = $this->route('card');

        if (! $card instanceof IdCard) {
            return false;
        }

        if (! in_array($card->status, [CardStatus::Active, CardStatus::Issued], true)) {
            return false;
        }

        return $this->user()?->can('reportDamaged', $card) ?? false;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
