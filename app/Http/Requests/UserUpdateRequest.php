<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Role;
use App\Models\User;
use App\Security\Passwords\PasswordPolicy;
use App\Services\Users\AssignableUserRoleService;
use App\Support\Identity\NationalId;
use App\Support\Security\NationalIdHash;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UserUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('user')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        // The edit form is sent as multipart (it may carry a photo), and a
        // multipart body cannot hold an empty list: with every role unchecked
        // no roles[] arrives and the roles would be left as they were. The form
        // says it sent the role list, so "none" is read as none.
        if ($this->boolean('roles_submitted') && ! $this->has('roles')) {
            $this->merge(['roles' => []]);
        }

        // A linked account takes its national ID from the employee record
        // (ADR 0058); it is changed there, never on the account.
        if ($this->route('user')?->employee_id !== null) {
            $this->offsetUnset('national_id');
            $this->offsetUnset('national_id_hash');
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
        $userId = $this->route('user')?->id;
        $target = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            // An administrator may set a password for someone else (full policy,
            // against THAT account's personal data and password history), or
            // have the system generate a one-time one.
            'password' => $this->filled('password')
                ? app(PasswordPolicy::class)->rules($target instanceof User ? $target : null)
                : ['nullable'],
            'generate_temporary_password' => ['sometimes', 'boolean'],
            'status' => ['in:active,inactive'],
            'roles' => ['array'],
            'roles.*' => ['string', 'exists:roles,name'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'national_id' => NationalId::rules(),
            'national_id_hash' => [
                'nullable', 'string', 'size:64',
                Rule::unique('users', 'national_id_hash')->ignore($userId),
            ],
            'phone_number' => ['nullable', 'string', 'max:30', 'regex:/^[+\d\s\-()]+$/'],
            'gender' => ['nullable', 'string', 'in:male,female,other,not_specified'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $actor = $this->user();
                $target = $this->route('user');
                $roleNames = $this->input('roles');
                $password = $this->input('password');

                // Your own password changes only where the current one is
                // confirmed (Profile), never through user management.
                if (
                    $actor !== null
                    && $target instanceof User
                    && $actor->is($target)
                    && ((is_string($password) && $password !== '') || $this->boolean('generate_temporary_password'))
                ) {
                    $validator->errors()->add('password', __('password-policy.set_own_password_in_profile'));
                }

                if ($actor === null || ! $target instanceof User || ! is_array($roleNames)) {
                    return;
                }

                if (app(AssignableUserRoleService::class)->firstUnassignableRole($actor, $roleNames) !== null) {
                    $validator->errors()->add('roles', __('users.cannot_assign_this_role'));

                    return;
                }

                $roleService = app(AssignableUserRoleService::class);
                $hasScopedRole = Role::query()->whereIn('name', $roleNames)->get()
                    ->contains(fn (Role $role): bool => $roleService->isOrganizationScoped($role));

                if ($hasScopedRole && ! $target->organizationScopes()->active()->exists()) {
                    $validator->errors()->add('roles', __('roles.scoped_role_requires_organization'));
                }
            },
        ];
    }
}
