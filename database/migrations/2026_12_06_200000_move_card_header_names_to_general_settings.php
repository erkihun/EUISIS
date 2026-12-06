<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The city and bureau names were ID card settings, but the sign-in page, the
 * sidebar and the provider portal show them too: they name the institution,
 * not the card. They become General settings (ADR 0056, decision 10). The
 * saved values move with them; a card template that leaves its header blank
 * still inherits them.
 */
return new class extends Migration
{
    private const KEYS = ['city_name_en', 'city_name_am', 'bureau_name_en', 'bureau_name_am'];

    public function up(): void
    {
        $this->move('id_cards', 'general');
    }

    public function down(): void
    {
        $this->move('general', 'id_cards');
    }

    private function move(string $from, string $to): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        foreach (self::KEYS as $key) {
            $source = DB::table('system_settings')->where('group', $from)->where('key', $key);
            if (DB::table('system_settings')->where('group', $to)->where('key', $key)->exists()) {
                // Already there (the migration ran before, or the value was saved in its new place).
                $source->delete();

                continue;
            }
            $source->update(['group' => $to]);
        }

        Cache::forget('system_settings_all');
        Cache::forget('system_settings_public');
    }
};
