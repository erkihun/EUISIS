<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Training (ADR 0069, Modules/Training/README.md).
 *
 *   training_rounds        a period in which institutions send their training needs for a budget year
 *   training_programs      a line of the yearly training plan, made from accepted needs
 *   training_needs         one training an institution asks for in a round, and what was decided on it
 *   training_sessions      one delivery of a program: dates, place, trainer, seats
 *   training_participants  an employee put forward for a session, and how it ended for them
 *   training_evaluations   what a participant thought of a finished session
 *
 * Instants are UTC wall time in dateTime columns (a second non-null MySQL
 * timestamp in one table gets an invalid zero default under strict mode).
 * Each table is created only if missing: MySQL DDL is not transactional, so a
 * run that failed halfway resumes instead of failing on the first table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('training_rounds')) {
            Schema::create('training_rounds', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('title', 200);
                // Ethiopian budget year the needs are collected for.
                $table->unsignedSmallInteger('budget_year');
                $table->date('opens_on');
                $table->date('closes_on');
                // draft | open | closed
                $table->string('status', 16)->default('draft');
                $table->text('instructions')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('closed_at')->nullable();
                $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['status', 'closes_on']);
                $table->index('budget_year');
            });
        }

        if (! Schema::hasTable('training_programs')) {
            Schema::create('training_programs', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->unsignedSmallInteger('budget_year');
                $table->string('title', 200);
                $table->string('category', 32);
                $table->text('objective')->nullable();
                $table->unsignedInteger('planned_participants')->default(0);
                // Quarter of the budget year, 1 to 4.
                $table->unsignedTinyInteger('planned_quarter')->nullable();
                $table->unsignedSmallInteger('duration_days')->nullable();
                $table->decimal('budget_amount', 14, 2)->nullable();
                // planned | cancelled
                $table->string('status', 16)->default('planned');
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['budget_year', 'status']);
            });
        }

        if (! Schema::hasTable('training_needs')) {
            Schema::create('training_needs', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('round_id')->constrained('training_rounds')->cascadeOnDelete();
                $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->string('title', 200);
                $table->string('category', 32);
                // Where the need was seen: performance, new_duty, new_system, law_change, service_feedback, other.
                $table->string('source', 32);
                $table->text('gap');
                $table->string('target_group', 255);
                $table->unsignedSmallInteger('male_count')->default(0);
                $table->unsignedSmallInteger('female_count')->default(0);
                // high | medium | low
                $table->string('priority', 8)->default('medium');
                $table->unsignedTinyInteger('preferred_quarter')->nullable();
                $table->text('expected_result')->nullable();
                // draft | submitted | accepted | returned | declined
                $table->string('status', 16)->default('draft');
                $table->foreignUuid('program_id')->nullable()->constrained('training_programs')->nullOnDelete();
                $table->string('decision_note', 500)->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('decided_at')->nullable();
                $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('submitted_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['round_id', 'organization_id']);
                $table->index(['round_id', 'status']);
            });
        }

        if (! Schema::hasTable('training_sessions')) {
            Schema::create('training_sessions', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('program_id')->constrained('training_programs')->cascadeOnDelete();
                $table->date('starts_on');
                $table->date('ends_on');
                $table->string('venue', 255);
                $table->string('trainer', 255)->nullable();
                $table->unsignedSmallInteger('capacity');
                // scheduled | completed | cancelled
                $table->string('status', 16)->default('scheduled');
                $table->text('notes')->nullable();
                $table->string('cancellation_reason', 500)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('completed_at')->nullable();
                $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['status', 'starts_on']);
            });
        }

        if (! Schema::hasTable('training_participants')) {
            Schema::create('training_participants', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('session_id')->constrained('training_sessions')->cascadeOnDelete();
                $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
                // The institution the employee served when put forward.
                $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
                // As recorded on the employee when put forward, so the figures by gender need no other table.
                $table->string('gender', 16)->nullable();
                // nominated | confirmed | completed | incomplete | absent
                $table->string('status', 16)->default('nominated');
                $table->foreignId('nominated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('confirmed_at')->nullable();
                $table->unsignedSmallInteger('days_attended')->nullable();
                $table->string('certificate_number', 40)->nullable()->unique();
                $table->timestamps();

                $table->unique(['session_id', 'employee_id']);
                $table->index(['employee_id', 'status']);
                $table->index(['organization_id', 'status']);
            });
        }

        if (! Schema::hasTable('training_evaluations')) {
            Schema::create('training_evaluations', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('participant_id')->unique()->constrained('training_participants')->cascadeOnDelete();
                // Each from 1 (poor) to 5 (very good).
                $table->unsignedTinyInteger('content_rating');
                $table->unsignedTinyInteger('trainer_rating');
                $table->unsignedTinyInteger('organization_rating');
                $table->unsignedTinyInteger('usefulness_rating');
                $table->text('comment')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['training_evaluations', 'training_participants', 'training_sessions', 'training_needs', 'training_programs', 'training_rounds'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
