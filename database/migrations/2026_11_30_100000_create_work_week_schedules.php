<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Support\Rbac\RbacSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/*
 * Work weeks per institution (ADR 0046). Creates the schedules and their
 * assignments, seeds the three common weeks, makes the week the platform
 * used until now (the Daily Activity "working days" setting) the default,
 * removes the two per-module week settings that the schedules replace, and
 * registers the work_weeks.* permissions additively.
 */
return new class extends Migration
{
    public function up(): void
    {
        // MySQL DDL is not transactional: every step is guarded so a failed run can be retried.
        if (! Schema::hasTable('work_week_schedules')) {
            Schema::create('work_week_schedules', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('name_en', 120);
                $table->string('name_am', 120)->nullable();
                $table->json('days');
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('work_week_assignments')) {
            Schema::create('work_week_assignments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('work_week_schedule_id')->constrained('work_week_schedules')->restrictOnDelete();
                $table->string('subject_type', 20);
                $table->uuid('subject_id');
                // The institution the subject belongs to, for scope checks and lists.
                $table->uuid('organization_id')->nullable()->index();
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->string('note', 500)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['subject_type', 'subject_id', 'effective_from'], 'work_week_assignments_subject_index');
            });
        }

        $current = $this->currentPlatformWeek();
        $now = now();
        $seeds = [
            ['code' => 'mon_fri', 'name_en' => 'Monday to Friday', 'name_am' => 'ከሰኞ እስከ ዓርብ',
                'days' => ['1' => 'full', '2' => 'full', '3' => 'full', '4' => 'full', '5' => 'full', '6' => 'rest', '7' => 'rest']],
            ['code' => 'mon_fri_sat_half', 'name_en' => 'Monday to Friday, Saturday half day', 'name_am' => 'ከሰኞ እስከ ዓርብ፣ ቅዳሜ ግማሽ ቀን',
                'days' => ['1' => 'full', '2' => 'full', '3' => 'full', '4' => 'full', '5' => 'full', '6' => 'half', '7' => 'rest']],
            ['code' => 'mon_sun', 'name_en' => 'Monday to Sunday', 'name_am' => 'ከሰኞ እስከ እሑድ',
                'days' => ['1' => 'full', '2' => 'full', '3' => 'full', '4' => 'full', '5' => 'full', '6' => 'full', '7' => 'full']],
        ];

        // The old setting knew only working and non-working days, so it matches a seed exactly or not at all.
        $currentDays = [];
        foreach (range(1, 7) as $day) {
            $currentDays[(string) $day] = in_array($day, $current, true) ? 'full' : 'rest';
        }
        $match = collect($seeds)->first(fn (array $seed): bool => $seed['days'] === $currentDays);
        if ($match !== null) {
            $defaultCode = $match['code'];
        } else {
            // The platform ran on a week none of the three covers: keep it as its own schedule.
            $seeds[] = ['code' => 'platform_week', 'name_en' => 'Platform week until now', 'name_am' => 'እስካሁን የነበረው የሥርዓቱ ሳምንት', 'days' => $currentDays];
            $defaultCode = 'platform_week';
        }

        foreach ($seeds as $seed) {
            if (DB::table('work_week_schedules')->where('code', $seed['code'])->exists()) {
                continue;
            }
            DB::table('work_week_schedules')->insert([
                ...$seed,
                'days' => json_encode($seed['days']),
                'is_default' => $seed['code'] === $defaultCode && ! DB::table('work_week_schedules')->where('is_default', true)->exists(),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (Schema::hasTable('system_settings')) {
            DB::table('system_settings')->whereIn('group', ['daily_activity', 'grievances'])->where('key', 'work_week_days')->delete();
        }

        $rbac = app(RbacSynchronizer::class);
        $rbac->syncCatalog();
        $rbac->ensureRoles(createMissing: false);
        $rbac->applyMatrix(RbacSynchronizer::MODE_ADDITIVE, onlyExisting: true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('work_week_assignments');
        Schema::dropIfExists('work_week_schedules');
        Permission::query()->whereIn('name', ['work_weeks.view', 'work_weeks.assign', 'work_weeks.manage'])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return list<int> the Daily Activity working weekdays saved so far, Monday to Friday when none */
    private function currentPlatformWeek(): array
    {
        $raw = Schema::hasTable('system_settings')
            ? DB::table('system_settings')->where('group', 'daily_activity')->where('key', 'work_week_days')->value('value')
            : null;
        if ($raw === null || $raw === '') {
            return [1, 2, 3, 4, 5];
        }
        $decoded = json_decode((string) $raw, true);
        $values = is_array($decoded) ? $decoded : explode(',', (string) $raw);
        $days = array_values(array_unique(array_filter(array_map('intval', $values), fn (int $day): bool => $day >= 1 && $day <= 7)));
        sort($days);

        return $days === [] ? [1, 2, 3, 4, 5] : $days;
    }
};
