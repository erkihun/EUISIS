<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The rules the central unit sets on the settings page (ADR 0059, "Rules"):
 * scanning limits, duplicate scans, dispatch letters, the overdue mark, what
 * a file needs before it is closed; and per document type: required,
 * confidential, reference number and date asked for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personnel_file_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('max_upload_mb')->default(20)->after('central_organization_id');
            $table->unsignedSmallInteger('max_files_per_upload')->default(20)->after('max_upload_mb');
            $table->json('allowed_formats')->nullable()->after('max_files_per_upload');
            $table->boolean('reject_duplicate_scans')->default(true)->after('allowed_formats');
            $table->boolean('require_page_count')->default(false)->after('reject_duplicate_scans');
            $table->boolean('require_dispatch_reference')->default(false)->after('require_page_count');
            $table->unsignedSmallInteger('transit_overdue_days')->default(14)->after('require_dispatch_reference');
            $table->boolean('require_documents_to_close')->default(false)->after('transit_overdue_days');
            $table->boolean('require_required_types_to_close')->default(false)->after('require_documents_to_close');
        });

        Schema::table('personnel_file_document_types', function (Blueprint $table): void {
            $table->boolean('is_required')->default(false)->after('sort_order');
            $table->boolean('is_confidential')->default(false)->after('is_required');
            $table->boolean('requires_reference')->default(false)->after('is_confidential');
            $table->boolean('requires_date')->default(false)->after('requires_reference');
        });
    }

    public function down(): void
    {
        Schema::table('personnel_file_document_types', function (Blueprint $table): void {
            $table->dropColumn(['is_required', 'is_confidential', 'requires_reference', 'requires_date']);
        });
        Schema::table('personnel_file_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'max_upload_mb', 'max_files_per_upload', 'allowed_formats', 'reject_duplicate_scans', 'require_page_count',
                'require_dispatch_reference', 'transit_overdue_days', 'require_documents_to_close', 'require_required_types_to_close',
            ]);
        });
    }
};
