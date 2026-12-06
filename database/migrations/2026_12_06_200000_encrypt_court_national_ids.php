<?php

use App\Support\Identity\NationalId;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Court national IDs are stored encrypted with a lookup hash, the same way as
 * employees and users (ADR 0058, Proclamation 1321/2024). Until now
 * court_staff, court_applicants and court_respondents kept the number in
 * plain text with a unique index on it.
 *
 * Existing numbers are normalised (spaces and hyphens dropped), encrypted and
 * hashed. Two rows with the same number cannot both keep the unique hash:
 * the older row keeps it, the later one is logged for review.
 */
return new class extends Migration
{
    /** table => [value column, old unique index or null, hash is unique] */
    private const TABLES = [
        'court_staff' => ['national_id', null, false],
        'court_applicants' => ['national_id_number', 'court_applicants_national_id_number_unique', true],
        'court_respondents' => ['national_id', 'court_respondents_national_id_unique', true],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => [$column, $oldIndex, $unique]) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'national_id_hash')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($column, $oldIndex): void {
                if ($oldIndex !== null) {
                    $blueprint->dropUnique($oldIndex);
                }
                $blueprint->text($column)->nullable()->change();
                $blueprint->string('national_id_hash', 64)->nullable()->after($column);
            });

            $seen = [];
            DB::table($table)->whereNotNull($column)->orderBy('id')->select(['id', $column])
                ->chunkById(500, function ($rows) use ($table, $column, $unique, &$seen): void {
                    foreach ($rows as $row) {
                        $plain = NationalId::normalize($row->{$column});
                        $hash = NationalId::hash($plain);
                        if ($unique && $hash !== null && isset($seen[$hash])) {
                            Log::warning('Court national ID shared by two rows; the later row has no lookup hash.', [
                                'table' => $table, 'id' => $row->id, 'kept_id' => $seen[$hash],
                            ]);
                            $hash = null;
                        } elseif ($hash !== null) {
                            $seen[$hash] = $row->id;
                        }

                        DB::table($table)->where('id', $row->id)->update([
                            $column => $plain !== null ? encrypt($plain) : null,
                            'national_id_hash' => $hash,
                        ]);
                    }
                });

            Schema::table($table, function (Blueprint $blueprint) use ($table, $unique): void {
                $unique
                    ? $blueprint->unique('national_id_hash', $table.'_national_id_hash_unique')
                    : $blueprint->index('national_id_hash', $table.'_national_id_hash_index');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => [$column, $oldIndex, $unique]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'national_id_hash')) {
                continue;
            }

            DB::table($table)->whereNotNull($column)->orderBy('id')->select(['id', $column])
                ->chunkById(500, function ($rows) use ($table, $column): void {
                    foreach ($rows as $row) {
                        try {
                            $plain = decrypt($row->{$column});
                        } catch (DecryptException) {
                            $plain = $row->{$column};
                        }
                        DB::table($table)->where('id', $row->id)->update([$column => $plain]);
                    }
                });

            Schema::table($table, function (Blueprint $blueprint) use ($table, $column, $oldIndex, $unique): void {
                $unique
                    ? $blueprint->dropUnique($table.'_national_id_hash_unique')
                    : $blueprint->dropIndex($table.'_national_id_hash_index');
                $blueprint->dropColumn('national_id_hash');
                $blueprint->string($column, $column === 'national_id_number' ? 255 : 16)->nullable()->change();
                if ($oldIndex !== null) {
                    $blueprint->unique([$column], $oldIndex);
                }
            });
        }
    }
};
