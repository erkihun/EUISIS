<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * የጡረታ ቁጥር — the employee's pension number. One number belongs to one
 * person, so it is unique; it is optional because existing records do not
 * have it yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('employees', 'pension_number')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table): void {
            $column = $table->string('pension_number', 50)->nullable();

            if (Schema::hasColumn('employees', 'national_id')) {
                $column->after('national_id');
            }

            $table->unique('pension_number', 'employees_pension_number_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('employees', 'pension_number')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropUnique('employees_pension_number_unique');
            $table->dropColumn('pension_number');
        });
    }
};
