<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Training topics (ADR 0069 §3a).
 *
 *   training_topics          the list of training subjects the training unit offers to choose from
 *   training_needs.topic_id  the subject an institution picked; null when it wrote one of its own
 *
 * Each step runs only if missing: MySQL DDL is not transactional.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('training_topics')) {
            Schema::create('training_topics', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('title', 200)->unique();
                $table->string('category', 32);
                $table->text('description')->nullable();
                // An inactive topic is no longer offered; needs that picked it keep it.
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['is_active', 'category']);
            });
        }

        if (! Schema::hasColumn('training_needs', 'topic_id')) {
            Schema::table('training_needs', function (Blueprint $table): void {
                $table->foreignUuid('topic_id')->nullable()->after('organization_id')->constrained('training_topics')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('training_needs', 'topic_id')) {
            Schema::table('training_needs', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('topic_id');
            });
        }
        Schema::dropIfExists('training_topics');
    }
};
