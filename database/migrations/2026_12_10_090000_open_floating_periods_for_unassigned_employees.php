<?php

declare(strict_types=1);

use App\Services\Floating\FloatingPeriods;
use Illuminate\Database\Migrations\Migration;

/**
 * Owner's rule of 2026-12-10 (ADR 0071): every employee who is not placed on a
 * position is floating. Employees already on a current active assignment
 * without a position get their floating period, from the first day of that
 * assignment. New ones are opened by the system as they arise.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(FloatingPeriods::class)->openMissing();
    }

    public function down(): void
    {
        // The periods are records; they stay.
    }
};
