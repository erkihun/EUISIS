<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The position registry groups positions by old code to count and list the
 * old codes that repeat anywhere in the system, and the Flags column counts
 * the codes on each page the same way. This index serves both.
 *
 * Safe on a live database: built CONCURRENTLY IF NOT EXISTS on PostgreSQL,
 * outside a transaction.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const NAME = 'positions_old_code_idx';

    public function up(): void
    {
        if (Schema::hasIndex('positions', self::NAME)) {
            return;
        }

        $concurrently = DB::getDriverName() === 'pgsql' ? 'CONCURRENTLY IF NOT EXISTS ' : '';
        DB::statement('CREATE INDEX '.$concurrently.self::NAME.' ON positions (old_code)');
    }

    public function down(): void
    {
        if (Schema::hasIndex('positions', self::NAME)) {
            Schema::table('positions', fn ($table) => $table->dropIndex(self::NAME));
        }
    }
};
