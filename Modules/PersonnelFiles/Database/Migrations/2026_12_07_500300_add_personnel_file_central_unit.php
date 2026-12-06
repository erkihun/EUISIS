<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The central records and archive unit is one work unit inside the central
 * institution (owner, 2026-12-07; ADR 0059): the setting names the unit as
 * well as the institution.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personnel_file_settings', function (Blueprint $table): void {
            $table->foreignUuid('central_unit_id')->nullable()->after('central_organization_id')
                ->constrained('organization_units')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('personnel_file_settings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('central_unit_id');
        });
    }
};
