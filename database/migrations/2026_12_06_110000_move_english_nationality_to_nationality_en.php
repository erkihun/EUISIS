<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Before 2026-12-05 the single `nationality` column held whatever was
 * typed, mostly the English "Ethiopian". That column is now the Amharic
 * entry and `nationality_en` the English one, so an English value moves
 * across. "Ethiopian" also gets its Amharic form; any other English value
 * leaves the Amharic entry empty for HR to fill in.
 *
 * Only rows whose English entry is still empty are touched, so the
 * migration never overwrites what someone has typed since.
 */
return new class extends Migration
{
    private const ETHIOPIAN_AM = 'ኢትዮጵያዊ';

    public function up(): void
    {
        if (! Schema::hasTable('employees') || ! Schema::hasColumn('employees', 'nationality_en')) {
            return;
        }

        DB::table('employees')
            ->whereNotNull('nationality')
            ->whereNull('nationality_en')
            ->select(['id', 'nationality'])
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $value = trim((string) $row->nationality);

                    // Amharic text stays where it is.
                    if ($value === '' || preg_match('/\p{Ethiopic}/u', $value) === 1) {
                        continue;
                    }

                    $isEthiopian = in_array(mb_strtolower($value), ['ethiopian', 'ethiopia'], true);

                    DB::table('employees')->where('id', $row->id)->update([
                        'nationality_en' => $isEthiopian ? 'Ethiopian' : $value,
                        'nationality' => $isEthiopian ? self::ETHIOPIAN_AM : null,
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Data move only; the columns themselves belong to the 2026_12_05 migration.
    }
};
