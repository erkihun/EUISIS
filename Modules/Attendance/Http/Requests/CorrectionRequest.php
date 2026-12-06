<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A correction of one day: the date, a check-in and/or a check-out ("HH:MM"), and why. */
class CorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Each controller checks the permission, the employee and the scope.
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'work_date' => ['required', 'date_format:Y-m-d'],
            'check_in' => ['nullable', 'date_format:H:i', 'required_without:check_out'],
            'check_out' => ['nullable', 'date_format:H:i', 'required_without:check_in'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'work_date' => __('attendance::messages.fields.work_date'),
            'check_in' => __('attendance::messages.fields.check_in'),
            'check_out' => __('attendance::messages.fields.check_out'),
            'reason' => __('attendance::messages.fields.reason'),
        ];
    }

    /** @return array{work_date: string, check_in: string|null, check_out: string|null, reason: string} */
    public function correction(): array
    {
        /** @var array{work_date: string, check_in?: string|null, check_out?: string|null, reason: string} $data */
        $data = $this->validated();

        return [
            'work_date' => $data['work_date'],
            'check_in' => ($data['check_in'] ?? null) ?: null,
            'check_out' => ($data['check_out'] ?? null) ?: null,
            'reason' => $data['reason'],
        ];
    }
}
