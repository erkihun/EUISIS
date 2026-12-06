<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Identity\NationalId;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * "No other row has this national ID", checked on the lookup hash because the
 * number itself is stored encrypted (ADR 0058).
 */
final class UniqueNationalId implements ValidationRule
{
    public function __construct(
        private readonly string $table,
        private readonly string $hashColumn = 'national_id_hash',
        private readonly mixed $ignoreId = null,
        private readonly string $idColumn = 'id',
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $hash = NationalId::hash($value);
        if ($hash === null) {
            return;
        }

        $query = DB::table($this->table)->where($this->hashColumn, $hash);
        if ($this->ignoreId !== null) {
            $query->where($this->idColumn, '!=', $this->ignoreId);
        }

        if ($query->exists()) {
            $fail('validation.unique')->translate();
        }
    }
}
