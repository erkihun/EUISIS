<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One Telegram chat per user account (ADR 0060).
 *
 *  - chat_id is encrypted; chat_id_hash (sha256) finds the link when Telegram
 *    writes to the bot, and makes one chat belong to one account only;
 *  - notices_enabled lets a person pause Telegram notices without unlinking;
 *  - last_notified_at is where the next "N new notices" message counts from.
 *
 * The row goes with the account (cascade), and nothing else points at it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('telegram_links')) {
            return;
        }

        Schema::create('telegram_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->text('chat_id');
            $table->string('chat_id_hash', 64)->unique();
            $table->string('telegram_username', 64)->nullable();
            $table->string('telegram_name', 128)->nullable();
            $table->boolean('notices_enabled')->default(true);
            $table->timestamp('linked_at');
            $table->timestamp('last_notified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_links');
    }
};
