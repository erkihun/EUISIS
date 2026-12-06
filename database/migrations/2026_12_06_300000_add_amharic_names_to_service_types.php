<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The provider-platform service types were seeded with English names only, so
 * Amharic pages (the service catalog form among them) listed them in English.
 * Fills name_am where it is still empty; a name someone already wrote is kept.
 */
return new class extends Migration
{
    private const NAMES = [
        'cafeteria' => 'የካፍቴሪያ አገልግሎት',
        'transport' => 'የትራንስፖርት አገልግሎት',
        'health' => 'የጤና አገልግሎት',
        'consumer_association' => 'የሸማቾች ማኅበር አገልግሎት',
        'insurance' => 'የመድን አገልግሎት',
        'training' => 'የሥልጠና አገልግሎት',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('service_types') || ! Schema::hasColumn('service_types', 'name_am')) {
            return;
        }

        foreach (self::NAMES as $code => $nameAm) {
            DB::table('service_types')->where('code', $code)
                ->where(fn ($q) => $q->whereNull('name_am')->orWhere('name_am', ''))
                ->update(['name_am' => $nameAm, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Names only; nothing to undo safely (a later edit may have kept them).
    }
};
