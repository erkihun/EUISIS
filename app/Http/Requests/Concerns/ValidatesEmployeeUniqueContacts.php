<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Models\Employee;
use App\Services\Employees\EmployeeDuplicateChecker;
use Closure;
use Illuminate\Validation\Validator;

/**
 * A phone number and an e-mail address belong to one employee.
 *
 * Both are how a person is reached and how an account is matched to a record,
 * so two employees must not share one. The check runs only for a value that is
 * new or has changed: imported records carry shared placeholder numbers, and a
 * record must stay editable while its old value waits to be corrected.
 *
 * Phones are compared by their last nine digits, so `0911…`, `+251911…` and
 * `251 911 …` are the same number. E-mail is compared without regard to case.
 */
trait ValidatesEmployeeUniqueContacts
{
    /** @return Closure(string, mixed, Closure): void */
    protected function uniqueEmployeePhone(?Employee $current = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($current): void {
            $digits = self::phoneDigits($value);
            if ($digits === '' || ($current !== null && self::phoneDigits($current->phone) === $digits)) {
                return;
            }

            // Too short to be a subscriber number: only an exact match can be compared.
            $pattern = strlen($digits) >= 9 ? '%'.$digits : $digits;

            $taken = Employee::query()
                ->when($current !== null, fn ($query) => $query->whereKeyNot($current->getKey()))
                ->where('phone', 'like', $pattern)
                ->pluck('phone')
                ->contains(fn ($stored): bool => self::phoneDigits($stored) === $digits);

            if ($taken) {
                $fail(__('employees.phone_taken'));
            }
        };
    }

    /** @return Closure(string, mixed, Closure): void */
    protected function uniqueEmployeeEmail(?Employee $current = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($current): void {
            $email = mb_strtolower(trim((string) $value));
            if ($email === '' || ($current !== null && mb_strtolower(trim((string) $current->email)) === $email)) {
                return;
            }

            $taken = Employee::query()
                ->when($current !== null, fn ($query) => $query->whereKeyNot($current->getKey()))
                ->whereRaw('LOWER(email) = ?', [$email])
                ->exists();

            if ($taken) {
                $fail(__('employees.email_taken'));
            }
        };
    }

    /**
     * The same full name with the same date of birth is the same person: a new
     * or changed pair that another employee already has is refused.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('date_of_birth')) {
                return;
            }

            $current = $this->route('employee');
            $current = $current instanceof Employee ? $current : null;

            $fullName = trim(implode(' ', array_filter([
                trim((string) $this->input('first_name', $current?->first_name)),
                trim((string) $this->input('middle_name', $current?->middle_name)),
                trim((string) $this->input('last_name', $current?->last_name)),
            ])));
            $birth = $this->input('date_of_birth', $current?->date_of_birth?->toDateString());

            $key = EmployeeDuplicateChecker::nameAndBirthKey($fullName, $birth);

            if ($key === '' || ($current !== null && EmployeeDuplicateChecker::nameAndBirthKey($current->full_name, $current->date_of_birth) === $key)) {
                return;
            }

            $owner = app(EmployeeDuplicateChecker::class)->nameAndBirthOwner($fullName, $birth, $current?->getKey());

            if ($owner !== null) {
                $validator->errors()->add('date_of_birth', __('employees.duplicate.name_birth', ['number' => $owner->employee_number]));
            }
        });
    }

    /** The subscriber part of a phone number: its last nine digits. */
    private static function phoneDigits(mixed $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';

        return strlen($digits) > 9 ? substr($digits, -9) : $digits;
    }
}
