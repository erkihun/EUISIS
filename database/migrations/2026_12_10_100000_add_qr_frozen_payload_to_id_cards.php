<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the exact text a card's QR carries (ADR 0073).
 *
 * The QR text was put together from settings at every render: the site
 * address, an optional short domain and path, whether signing is on. Changing
 * any of them after go-live would have given a card already in people's hands
 * a different QR at its next print or in My Portal. The text is now kept here
 * once the card is in circulation and used as it is from then on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('id_cards', function (Blueprint $table): void {
            if (! Schema::hasColumn('id_cards', 'qr_frozen_payload')) {
                $table->string('qr_frozen_payload', 500)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('id_cards', function (Blueprint $table): void {
            if (Schema::hasColumn('id_cards', 'qr_frozen_payload')) {
                $table->dropColumn('qr_frozen_payload');
            }
        });
    }
};
