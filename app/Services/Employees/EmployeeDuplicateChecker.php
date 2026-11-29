<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Models\Employee;
use Carbon\CarbonInterface;

/**
 * One person, one record. Registration (the form, the Excel import, card
 * requests) refuses a new employee who shares a phone, an e-mail address, or
 * the full name together with the date of birth with someone already
 * registered. These are the same details the "Duplicate Risk" warning was
 * raised on; refusing them up front keeps the warning from arising at all.
 *
 * Phones compare by their last nine digits (`0911…`, `+251911…` and
 * `251 911 …` are one number), e-mail and names without regard to case or
 * repeated spaces.
 */
class EmployeeDuplicateChecker
{
    /** The subscriber part of a phone number: its last nine digits. */
    public static function phoneKey(mixed $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';

        return strlen($digits) > 9 ? substr($digits, -9) : $digits;
    }

    public static function emailKey(mixed $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    /** Full name and birth date as one key; empty when either is missing. */
    public static function nameAndBirthKey(mixed $fullName, mixed $dateOfBirth): string
    {
        $name = self::nameKey($fullName);
        $birth = self::dateKey($dateOfBirth);

        return $name === '' || $birth === '' ? '' : $name.'|'.$birth;
    }

    public function phoneOwner(mixed $phone, ?string $exceptId = null): ?Employee
    {
        $key = self::phoneKey($phone);

        if ($key === '') {
            return null;
        }

        // Too short to be a subscriber number: only an exact match can be compared.
        $pattern = strlen($key) >= 9 ? '%'.$key : $key;

        return Employee::query()
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->where('phone', 'like', $pattern)
            ->get(['id', 'employee_number', 'phone'])
            ->first(fn (Employee $employee): bool => self::phoneKey($employee->phone) === $key);
    }

    public function emailOwner(mixed $email, ?string $exceptId = null): ?Employee
    {
        $key = self::emailKey($email);

        if ($key === '') {
            return null;
        }

        return Employee::query()
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->whereRaw('LOWER(email) = ?', [$key])
            ->first(['id', 'employee_number', 'email']);
    }

    public function nameAndBirthOwner(mixed $fullName, mixed $dateOfBirth, ?string $exceptId = null): ?Employee
    {
        $key = self::nameAndBirthKey($fullName, $dateOfBirth);

        if ($key === '') {
            return null;
        }

        return Employee::query()
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->whereDate('date_of_birth', self::dateKey($dateOfBirth))
            ->get(['id', 'employee_number', 'full_name', 'date_of_birth'])
            ->first(fn (Employee $employee): bool => self::nameKey($employee->full_name) === self::nameKey($fullName));
    }

    /**
     * What a new record would duplicate, as validation messages keyed by field.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, string>
     */
    public function conflicts(array $attributes, ?string $exceptId = null): array
    {
        $messages = [];

        if ($owner = $this->phoneOwner($attributes['phone'] ?? null, $exceptId)) {
            $messages['phone'] = __('employees.duplicate.phone', ['number' => $owner->employee_number]);
        }

        if ($owner = $this->emailOwner($attributes['email'] ?? null, $exceptId)) {
            $messages['email'] = __('employees.duplicate.email', ['number' => $owner->employee_number]);
        }

        if ($owner = $this->nameAndBirthOwner($attributes['full_name'] ?? null, $attributes['date_of_birth'] ?? null, $exceptId)) {
            $messages['date_of_birth'] = __('employees.duplicate.name_birth', ['number' => $owner->employee_number]);
        }

        return $messages;
    }

    private static function nameKey(mixed $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $value)));
    }

    private static function dateKey(mixed $value): string
    {
        if ($value instanceof CarbonInterface) {
            return $value->toDateString();
        }

        $text = trim((string) $value);

        return $text === '' ? '' : substr($text, 0, 10);
    }
}
