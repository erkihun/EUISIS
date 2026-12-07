<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Face verification (ADR 0063).
 *
 *   face_verification_settings   the one city-wide row: on/off, threshold, lockout, retention
 *   face_consents                each consent given (in My Portal or recorded by HR) and its withdrawal
 *   face_enrollments             one encrypted template per employee, tagged with the feature model
 *   face_verification_attempts   every check: result, reason, score, where; never an image or a feature
 *
 * No photo is stored anywhere. Moments are dateTime (MySQL strict mode gives a
 * second non-null timestamp an invalid zero default). Each table is created
 * only if missing so a run that failed halfway on MySQL resumes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('face_verification_settings')) {
            Schema::create('face_verification_settings', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                // "city": there is one city-wide row (ADR 0063 §7).
                $table->string('scope_key', 16)->unique();
                $table->boolean('enabled')->default(false);
                $table->decimal('match_threshold', 4, 3)->default(0.400);
                $table->unsignedSmallInteger('max_failures')->default(5);
                $table->unsignedSmallInteger('lockout_minutes')->default(15);
                $table->unsignedSmallInteger('attempt_retention_days')->default(90);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('face_consents')) {
            Schema::create('face_consents', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
                // self (the employee in My Portal) | recorded (HR recorded the signed paper form)
                $table->string('channel', 16);
                $table->string('document_reference', 120)->nullable();
                // The version of the notice the employee was shown.
                $table->string('notice_version', 16);
                $table->dateTime('given_at');
                $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('withdrawn_at')->nullable();
                $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('withdrawal_channel', 16)->nullable();
                $table->timestamps();

                $table->index(['employee_id', 'withdrawn_at']);
            });
        }

        if (! Schema::hasTable('face_enrollments')) {
            Schema::create('face_enrollments', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('employee_id')->unique()->constrained('employees')->cascadeOnDelete();
                $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
                $table->foreignUuid('consent_id')->constrained('face_consents')->cascadeOnDelete();
                // Encrypted with FACE_TEMPLATE_KEY (AES-256-GCM), never APP_KEY.
                $table->text('template');
                $table->string('feature_model', 32);
                // self | officer
                $table->string('channel', 16);
                $table->json('quality')->nullable();
                $table->foreignId('enrolled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('enrolled_at');
                $table->dateTime('last_verified_at')->nullable();
                $table->timestamps();

                $table->index('organization_id');
            });
        }

        if (! Schema::hasTable('face_verification_attempts')) {
            Schema::create('face_verification_attempts', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
                // attendance | self_test | enrollment
                $table->string('purpose', 24);
                // Where it happened, e.g. the attendance device's id.
                $table->string('context_type', 32)->nullable();
                $table->string('context_id', 64)->nullable();
                // verified | rejected | error
                $table->string('result', 16);
                $table->string('reason', 40)->nullable();
                $table->decimal('score', 5, 4)->nullable();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('ip', 45)->nullable();
                $table->dateTime('attempted_at');

                $table->index(['employee_id', 'attempted_at']);
                $table->index(['organization_id', 'attempted_at']);
                $table->index('attempted_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('face_verification_attempts');
        Schema::dropIfExists('face_enrollments');
        Schema::dropIfExists('face_consents');
        Schema::dropIfExists('face_verification_settings');
    }
};
