<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the signature a card's QR was given (ADR 0067).
 *
 * An ECDSA signature differs every time it is made, so signing at each render
 * would print a different QR each time. The card is signed once and the
 * `{keyId}.{signature}` segment kept here; the same QR then comes out on every
 * print, in the portal, and after the signing key is replaced.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('id_cards', function (Blueprint $table): void {
            if (! Schema::hasColumn('id_cards', 'qr_signature')) {
                $table->string('qr_signature', 120)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('id_cards', function (Blueprint $table): void {
            if (Schema::hasColumn('id_cards', 'qr_signature')) {
                $table->dropColumn('qr_signature');
            }
        });
    }
};
