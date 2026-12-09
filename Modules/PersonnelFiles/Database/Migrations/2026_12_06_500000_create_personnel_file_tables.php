<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Personnel files (ADR 0059, Modules/PersonnelFiles/README.md).
 *
 *   personnel_file_settings        one row: which institution runs the central records and archive unit
 *   personnel_file_document_types  the kinds of document a file holds (appointment, promotion, ...)
 *   personnel_files                one file per person, for life: active or closed, and who holds the paper
 *   personnel_file_documents       the scanned documents; superseded or removed ones stay as history
 *   personnel_file_movements       the paper going from one institution to another, until it is received
 *
 * A file with documents or movements cannot be deleted with its employee: the foreign keys restrict,
 * so a mistaken-registration deletion refuses (ADR 0050). An empty file goes with the employee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personnel_file_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('central_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('personnel_file_document_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 48)->unique();
            $table->string('name_en', 150);
            $table->string('name_am', 150);
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('personnel_files', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('file_number', 16)->unique();
            // The employee of the system this file belongs to; null for an archive-only holder.
            $table->foreignUuid('employee_id')->nullable()->unique()->constrained('employees')->cascadeOnDelete();
            // The holder as written on the file. For an employee it is copied when the file opens.
            $table->string('holder_name', 255);
            $table->string('holder_name_en', 255)->nullable();
            $table->string('holder_employee_number', 64)->nullable();
            // active: serving; closed: retired, resigned, moved out of the city, terminated, deceased, other.
            $table->string('status', 16)->default('active');
            // The institution that holds the paper now, and the only one that changes the file.
            $table->foreignUuid('custodian_organization_id')->constrained('organizations')->restrictOnDelete();
            // The institution the person last served (archive-only holders, and closed files).
            $table->foreignUuid('last_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->date('opened_on');
            $table->string('closure_reason', 24)->nullable();
            $table->date('closed_on')->nullable();
            $table->string('closure_note', 1000)->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            // Where the paper sits in the holding institution's records room.
            $table->string('location_room', 64)->nullable();
            $table->string('location_shelf', 64)->nullable();
            $table->string('location_box', 64)->nullable();
            $table->string('note', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['custodian_organization_id', 'status'], 'personnel_files_custodian_status_idx');
            $table->index('holder_employee_number', 'personnel_files_holder_number_idx');
            $table->index('holder_name', 'personnel_files_holder_name_idx');
        });

        Schema::create('personnel_file_documents', function (Blueprint $table): void {
            $table->uuid('id');
            // Declared before this table's own foreign keys: PostgreSQL adds a
            // fluent ->primary() after them, and a self-reference then has no key.
            $table->primary('id');
            $table->foreignUuid('personnel_file_id')->constrained('personnel_files')->restrictOnDelete();
            $table->foreignUuid('document_type_id')->constrained('personnel_file_document_types')->restrictOnDelete();
            $table->string('title', 255)->nullable();
            $table->string('reference_number', 100)->nullable();
            $table->date('document_date')->nullable();
            $table->unsignedSmallInteger('page_count')->nullable();
            $table->string('disk', 32);
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            // The institution that scanned it (the custodian at the time).
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            // A replacement points the old row at the new one; a removal hides the row with a reason.
            $table->foreignUuid('superseded_by_id')->nullable()->constrained('personnel_file_documents')->nullOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('removal_reason', 500)->nullable();
            $table->string('note', 1000)->nullable();
            $table->timestamps();

            $table->index(['personnel_file_id', 'document_type_id'], 'personnel_file_documents_file_type_idx');
        });

        Schema::create('personnel_file_movements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('personnel_file_id')->constrained('personnel_files')->restrictOnDelete();
            // transfer: the employee works at another institution now; archive: a closed file goes to the central unit.
            $table->string('kind', 16);
            $table->foreignUuid('from_organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('to_organization_id')->constrained('organizations')->restrictOnDelete();
            // in_transit → received, or in_transit → cancelled
            $table->string('status', 16)->default('in_transit');
            $table->string('dispatch_reference', 100)->nullable();
            $table->string('note', 1000)->nullable();
            $table->dateTime('sent_at');
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('receive_note', 1000)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['to_organization_id', 'status'], 'personnel_file_movements_to_status_idx');
            $table->index(['from_organization_id', 'status'], 'personnel_file_movements_from_status_idx');
            $table->index(['personnel_file_id', 'status'], 'personnel_file_movements_file_status_idx');
        });

        $now = now();
        $types = [
            ['appointment', 'Appointment letter', 'የቅጥር ደብዳቤ', 10],
            ['promotion', 'Promotion', 'የደረጃ ዕድገት', 20],
            ['salary_increment', 'Salary increment', 'የደመወዝ ጭማሪ', 30],
            ['performance', 'Performance appraisal', 'የሥራ አፈጻጸም ምዘና', 40],
            ['leave', 'Leave', 'ፈቃድ', 50],
            ['discipline', 'Discipline', 'ዲሲፕሊን', 60],
            ['transfer', 'Transfer and placement', 'ዝውውርና ምደባ', 70],
            ['education', 'Education certificate', 'የትምህርት ማስረጃ', 80],
            ['identity', 'Identity document', 'የመታወቂያ ሰነድ', 90],
            ['work_experience', 'Work experience', 'የሥራ ልምድ', 100],
            ['separation', 'Retirement or separation', 'የጡረታ ወይም የስንብት ሰነድ', 110],
            ['other', 'Other', 'ሌላ', 900],
        ];
        DB::table('personnel_file_document_types')->insert(array_map(static fn (array $type): array => [
            'id' => (string) Str::uuid(),
            'code' => $type[0],
            'name_en' => $type[1],
            'name_am' => $type[2],
            'sort_order' => $type[3],
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $types));
        DB::table('personnel_file_settings')->insert(['created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        Schema::dropIfExists('personnel_file_movements');
        Schema::dropIfExists('personnel_file_documents');
        Schema::dropIfExists('personnel_files');
        Schema::dropIfExists('personnel_file_document_types');
        Schema::dropIfExists('personnel_file_settings');
    }
};
