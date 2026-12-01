<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0050: the day the copy of a decision reached each side. Proclamation
 * 86/2017 (as the court's approved structure study quotes it) gives the court
 * five working days from the decision. One row per decision and side; a
 * correction replaces the row. Guarded so a retry on MySQL can resume.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('court_decision_copies')) {
            return;
        }

        Schema::create('court_decision_copies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('decision_id')->constrained('court_decisions')->cascadeOnDelete();
            $table->string('party', 20); // applicant, respondent
            $table->date('delivered_on');
            $table->string('method', 20); // in_person, letter, system
            $table->string('recipient_name', 191)->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('recorded_by_user_id')->nullable(); // court_staff.id; null when the party took it in the portal
            $table->timestamps();

            $table->unique(['decision_id', 'party'], 'court_decision_copies_decision_party_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('court_decision_copies');
    }
};
