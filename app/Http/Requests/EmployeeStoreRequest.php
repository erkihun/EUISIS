<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationUnitStatus;
use App\Http\Requests\Concerns\ValidatesEmployeeStatistics;
use App\Http\Requests\Concerns\ValidatesEmployeeUniqueContacts;
use App\Services\OrganizationScope\OrganizationScopeService;
use App\Services\Positions\PositionCapacityService;
use App\Support\Identity\NationalId;
use App\Support\Security\NationalIdHash;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class EmployeeStoreRequest extends FormRequest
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

        $nid = NationalId::normalize($this->input('national_id'));
        $this->merge([
            'national_id' => $nid,
            'name_en' => filled($this->input('name_en')) ? trim((string) $this->input('name_en')) : null,
            // Uniqueness is enforced via the deterministic hash because the
            // raw national_id column is stored encrypted.
            'national_id_hash' => $nid !== null ? NationalIdHash::of($nid) : null,
        ]);
    }

    public function rules(): array
    {
        $organizationId = $this->string('organization_id')->toString();
        $organizationUnitId = $this->string('organization_unit_id')->toString();

        // An employee may only be placed into an ACTIVE organization, unit and
        // position — inactive structures are not selectable in the UI and must
        // be rejected here too, since the backend is the source of truth.
        $positionRule = Rule::exists('positions', 'id')
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->whereNull('deleted_at');

        if ($organizationUnitId !== '') {
            $positionRule->where('organization_unit_id', $organizationUnitId);
        }

        return [
            'employee_number' => ['nullable', 'string', 'max:255', 'unique:employees,employee_number'],
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'national_id' => NationalId::rules(),
            'national_id_hash' => ['nullable', 'string', 'size:64', 'unique:employees,national_id_hash'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'phone' => ['nullable', 'string', 'max:32', $this->uniqueEmployeePhone()],
            'email' => ['nullable', 'email', 'max:255', $this->uniqueEmployeeEmail()],
            ...$this->employeeStatisticsRules(null),
            'nationality' => ['nullable', 'string', 'max:100'],
            'nationality_en' => ['nullable', 'string', 'max:100'],
            'pension_number' => ['nullable', 'string', 'max:50', 'unique:employees,pension_number'],
            // Sensitive: a form that leaves it out keeps the stored value.
            'ethnicity' => ['sometimes', 'nullable', 'string', 'max:100'],
            'employment_type' => ['nullable', Rule::enum(EmploymentType::class)],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_name_en' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:50', 'regex:/^[0-9+()\-\s]+$/'],
            'status' => ['required', new Enum(EmployeeStatus::class)],
            'organization_id' => [
                'required',
                'uuid',
                Rule::exists('organizations', 'id')
                    ->where('status', OrganizationStatus::Active->value)
                    ->whereNull('deleted_at'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! app(OrganizationScopeService::class)->canAccess($this->user(), (string) $value)) {
                        $fail(__('validation.organization_scope_denied'));
                    }
                },
            ],
            'organization_unit_id' => [
                'nullable',
                'uuid',
                Rule::exists('organization_units', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('status', OrganizationUnitStatus::Active->value)
                    ->whereNull('deleted_at'),
            ],
            'hierarchy_version_id' => ['nullable', 'uuid', 'exists:hierarchy_versions,id'],
            'position_id' => [
                'nullable',
                'uuid',
                $positionRule,
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    // Approved establishment slots, or one person (CON-5).
                    $refusal = app(PositionCapacityService::class)->placementRefusal((string) $value);
                    if ($refusal !== null) {
                        $fail(__($refusal));
                    }
                },
            ],
            'position_title' => ['nullable', 'string', 'max:255'],
            'effective_from' => ['required', 'date'],
            'reason' => ['nullable', 'string'],
        ];
    }
}
