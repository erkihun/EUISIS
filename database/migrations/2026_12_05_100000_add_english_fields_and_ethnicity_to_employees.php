<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The employee form records nationality and the emergency contact's name in
 * both languages (the existing columns hold the Amharic entry, the new `_en`
 * columns the English one), and adds ብሔር (ethnicity).
 *
 * Ethnicity is sensitive personal data: it is shown and edited only by users
 * who hold employees.viewPii, like the national ID and a declared disability.
 *
 * Every column is nullable so existing rows stay valid without a backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            if (! Schema::hasColumn('employees', 'nationality_en')) {
                $table->string('nationality_en', 100)->nullable()->after('nationality');
            }

            if (! Schema::hasColumn('employees', 'ethnicity')) {
                $table->string('ethnicity', 100)->nullable()->after('nationality_en');
            }

            if (! Schema::hasColumn('employees', 'emergency_contact_name_en')) {
                $table->string('emergency_contact_name_en')->nullable()->after('emergency_contact_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn(['nationality_en', 'ethnicity', 'emergency_contact_name_en']);
        });
    }
};
