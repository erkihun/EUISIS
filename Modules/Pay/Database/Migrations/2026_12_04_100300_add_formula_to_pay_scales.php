<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The formula a scale's steps were generated from (ADR 0054, decision 4): kept with the scale so the table is explainable. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_scales', function (Blueprint $table): void {
            $table->json('formula')->nullable()->after('is_confirmed');
        });
    }

    public function down(): void
    {
        Schema::table('pay_scales', function (Blueprint $table): void {
            $table->dropColumn('formula');
        });
    }
};
