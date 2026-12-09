<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The training topics offered in one needs round (ADR 0069 §3a): the training
 * unit chooses them on the round's form. A round with none asks institutions
 * to write the subject themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('training_round_topics')) {
            return;
        }
        Schema::create('training_round_topics', function (Blueprint $table): void {
            $table->foreignUuid('round_id')->constrained('training_rounds')->cascadeOnDelete();
            $table->foreignUuid('topic_id')->constrained('training_topics')->cascadeOnDelete();
            $table->primary(['round_id', 'topic_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_round_topics');
    }
};
