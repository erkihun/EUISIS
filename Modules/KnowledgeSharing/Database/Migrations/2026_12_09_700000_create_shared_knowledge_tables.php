<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Knowledge sharing (ADR 0068, Modules/KnowledgeSharing/README.md).
 *
 *   shared_knowledge_categories   the subjects knowledge is filed under
 *   shared_knowledge_items        one piece of shared knowledge: who shares it, in whose name, and
 *                                 which of its versions readers see
 *   shared_knowledge_revisions    one version of the text, and what the central reviewer decided
 *   shared_knowledge_attachments  the files of one version
 *   shared_knowledge_marks        a reader's "this helped me"
 *   shared_knowledge_reports      a reader's report that something is wrong with a published item
 *   shared_knowledge_settings     the one row of city-wide settings
 *
 * Nothing is shown to readers until the central reviewer approves a version:
 * an item is visible only while published_revision_id is set and removed_at
 * is empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared_knowledge_categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name_am', 150);
            $table->string('name_en', 150);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shared_knowledge_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference_number', 32)->unique();
            $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            // The author's institution when the item was first written.
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            // individual: in the author's own name; institution: in the name of organization_id.
            $table->string('shared_as', 16)->default('individual');
            // The newest version (any status) and the version readers see. No constraint: the two tables point at each other.
            $table->uuid('latest_revision_id')->nullable()->index();
            $table->uuid('published_revision_id')->nullable()->index();
            // Copied from the published version, so the library lists and searches without joining.
            $table->string('title', 200)->nullable();
            $table->string('summary', 500)->nullable();
            $table->foreignUuid('category_id')->nullable()->constrained('shared_knowledge_categories')->nullOnDelete();
            $table->string('language', 2)->default('am');
            $table->timestamp('first_published_at')->nullable();
            $table->timestamp('published_at')->nullable();
            // Taken down by the central institution after it was published.
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('removal_reason', 1000)->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedInteger('helpful_count')->default(0);
            $table->timestamps();

            $table->index(['published_at', 'removed_at']);
            $table->index(['author_user_id', 'created_at']);
        });

        Schema::create('shared_knowledge_revisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('item_id')->constrained('shared_knowledge_items')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('title', 200);
            $table->string('summary', 500)->nullable();
            // Plain text. It is never stored or shown as HTML.
            $table->longText('body');
            $table->foreignUuid('category_id')->nullable()->constrained('shared_knowledge_categories')->nullOnDelete();
            $table->string('language', 2)->default('am');
            // draft → submitted → published, or submitted → returned / rejected; published → superseded by the next one
            $table->string('status', 16)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_comment', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['item_id', 'number']);
            $table->index(['status', 'submitted_at']);
        });

        Schema::create('shared_knowledge_attachments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('revision_id')->constrained('shared_knowledge_revisions')->cascadeOnDelete();
            $table->string('disk', 32)->default('local');
            // A new version keeps the files of the one before it: several rows may name one stored file.
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamps();

            $table->index('path');
        });

        Schema::create('shared_knowledge_marks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('item_id')->constrained('shared_knowledge_items')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['item_id', 'user_id']);
        });

        Schema::create('shared_knowledge_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('item_id')->constrained('shared_knowledge_items')->cascadeOnDelete();
            $table->foreignId('reporter_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 1000);
            // open → resolved
            $table->string('status', 16)->default('open');
            // kept: the item stays; removed: the item was taken down
            $table->string('resolution', 16)->nullable();
            $table->string('resolution_note', 1000)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['item_id', 'reporter_user_id']);
        });

        Schema::create('shared_knowledge_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Days the central reviewer has to decide a submitted version.
            $table->unsignedSmallInteger('review_days')->default(5);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        $categories = [
            ['የአሠራር መመሪያና ዘዴ', 'Work procedures and methods'],
            ['ምርጥ ተሞክሮ', 'Best practice'],
            ['ሕግ፣ ደንብና መመሪያ ማብራሪያ', 'Laws, regulations and directives explained'],
            ['የቴክኖሎጂ አጠቃቀም', 'Use of technology'],
            ['የስልጠና ጽሑፍ', 'Training material'],
            ['ጥናትና ምርምር', 'Studies and research'],
            ['ሌላ', 'Other'],
        ];
        foreach ($categories as $index => [$am, $en]) {
            DB::table('shared_knowledge_categories')->insert([
                'id' => (string) Str::uuid7(), 'name_am' => $am, 'name_en' => $en,
                'sort_order' => ($index + 1) * 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_knowledge_settings');
        Schema::dropIfExists('shared_knowledge_reports');
        Schema::dropIfExists('shared_knowledge_marks');
        Schema::dropIfExists('shared_knowledge_attachments');
        Schema::dropIfExists('shared_knowledge_revisions');
        Schema::dropIfExists('shared_knowledge_items');
        Schema::dropIfExists('shared_knowledge_categories');
    }
};
