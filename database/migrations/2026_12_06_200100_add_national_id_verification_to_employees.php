<?php

use App\Support\Identity\NationalId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ground for the Fayda connection (ADR 0058). The employee record is the one
 * place a person's national identity is held and verified:
 *
 *  - national_id_type: 'fin' (12 digits) or 'fan' (16 digits), filled from
 *    the number itself;
 *  - fayda_sub / fayda_sub_hash: the token Fayda gives this system for the
 *    person, kept encrypted with a unique lookup hash;
 *  - national_id_verified_at / _method / _by: when, how ('fayda' or
 *    'manual') and by whom the identity was confirmed. Any change of the
 *    number clears them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            if (! Schema::hasColumn('employees', 'national_id_type')) {
                $table->string('national_id_type', 8)->nullable()->after('national_id_hash');
            }
            if (! Schema::hasColumn('employees', 'fayda_sub')) {
                $table->text('fayda_sub')->nullable();
                $table->string('fayda_sub_hash', 64)->nullable()->unique('employees_fayda_sub_hash_unique');
                $table->timestamp('national_id_verified_at')->nullable();
                $table->string('national_id_verified_method', 20)->nullable();
                $table->foreignId('national_id_verified_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        // Fill the type of the numbers already held.
        DB::table('employees')->whereNotNull('national_id')->whereNull('national_id_type')
            ->orderBy('id')->select(['id', 'national_id'])
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    try {
                        $plain = decrypt($row->national_id);
                    } catch (Throwable) {
                        $plain = $row->national_id;
                    }
                    $type = NationalId::type(is_string($plain) ? $plain : null);
                    if ($type !== null) {
                        DB::table('employees')->where('id', $row->id)->update(['national_id_type' => $type]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            if (Schema::hasColumn('employees', 'fayda_sub')) {
                $table->dropConstrainedForeignId('national_id_verified_by');
                $table->dropUnique('employees_fayda_sub_hash_unique');
                $table->dropColumn(['fayda_sub', 'fayda_sub_hash', 'national_id_verified_at', 'national_id_verified_method']);
            }
            if (Schema::hasColumn('employees', 'national_id_type')) {
                $table->dropColumn('national_id_type');
            }
        });
    }
};
