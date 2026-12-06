<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Report routes inside an institution: work unit U sends its reports through
 * unit V, and the path ends at the institution's report follow-up unit. One
 * route leaves each unit. The ids are references to the Core's tables, held
 * without foreign keys; codes and names are copied so a later rename does not
 * change what the list showed.
 *
 * Routes between institutions are not kept here: they are the reporting lines
 * of the organization structure, read through the Core.
 *
 * The obligation gets its own receiving names, because with those lines the
 * reports of one period can go to different institutions.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reporting_routes')) {
            Schema::create('reporting_routes', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('organization_id')->index('rpt_route_org_ix');
                $table->uuid('from_id')->unique('rpt_route_from_uq');
                $table->string('from_code', 60)->nullable();
                $table->string('from_name_en', 255)->nullable();
                $table->string('from_name_am', 255)->nullable();
                $table->uuid('to_id')->index('rpt_route_to_ix');
                $table->string('to_code', 60)->nullable();
                $table->string('to_name_en', 255)->nullable();
                $table->string('to_name_am', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('reporting_obligations', 'receiving_name_en')) {
            Schema::table('reporting_obligations', function (Blueprint $table): void {
                $table->string('receiving_name_en', 255)->nullable();
                $table->string('receiving_name_am', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('reporting_obligations', 'receiving_name_en')) {
            Schema::table('reporting_obligations', function (Blueprint $table): void {
                $table->dropColumn(['receiving_name_en', 'receiving_name_am']);
            });
        }
        Schema::dropIfExists('reporting_routes');
    }
};
