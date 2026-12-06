<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Http\Requests\Concerns\ValidatesEmployeeStatistics;
use App\Http\Requests\Concerns\ValidatesEmployeeUniqueContacts;
use App\Support\Identity\NationalId;
use App\Support\Security\NationalIdHash;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class EmployeeUpdateRequest extends FormRequest
{
    use ValidatesEmployeeStatistics;
    use ValidatesEmployeeUniqueContacts;

    public function authorize(): bool
    {
        return $this->user()?->can('employees.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeEmployeeStatistics();

        $this->merge([
            'name_en' => filled($this->input('name_en')) ? trim((string) $this->input('name_en')) : null,
        ]);

        // The edit form receives a blank national ID when the editor may not see it
        // (EmployeeDetailResource), so a blank from such an editor is not a deliberate
        // clear: drop the field and keep the stored value and its uniqueness hash.
        // A number such an editor types is a deliberate entry, though, and is saved:
        // dropping it too showed "updated successfully" while nothing was stored.
        if (! ($this->user()?->can('employees.viewPii') ?? false) && blank($this->input('national_id'))) {
            $this->offsetUnset('national_id');
            $this->offsetUnset('national_id_hash');

            return;
        }

        if ($this->has('national_id')) {
            $nid = NationalId::normalize($this->input('national_id'));
            $this->merge([
                'national_id' => $nid,
                'national_id_hash' => $nid !== null ? NationalIdHash::of($nid) : null,
            ]);
        }
    }

    public function rules(): array
    {
        $employeeId = (string) $this->route('employee')?->getKey();

        return [
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', $this->uniqueEmployeePhone($this->route('employee'))],
            'email' => ['nullable', 'email', 'max:255', $this->uniqueEmployeeEmail($this->route('employee'))],
            ...$this->employeeStatisticsRules($this->route('employee')?->gender),
            'nationality' => ['nullable', 'string', 'max:100'],
            'nationality_en' => ['nullable', 'string', 'max:100'],
            'pension_number' => ['nullable', 'string', 'max:50', "unique:employees,pension_number,{$employeeId},id"],
            // Sensitive: a form that leaves it out keeps the stored value.
            'ethnicity' => ['sometimes', 'nullable', 'string', 'max:100'],
            'employment_type' => ['nullable', new Enum(EmploymentType::class)],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_name_en' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:50', 'regex:/^[0-9+()\-\s]+$/'],
            'status' => ['required', new Enum(EmployeeStatus::class)],
            'national_id' => NationalId::rules(),
            'national_id_hash' => [
                'nullable', 'string', 'size:64',
                "unique:employees,national_id_hash,{$employeeId},id",
            ],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_photo' => ['nullable', 'boolean'],
        ];
    }
}
