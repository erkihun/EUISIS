<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Court\Domain\Models\Announcement;
use Modules\Court\Domain\Models\CaseType;
use Modules\Court\Domain\Models\CourtCase;
use Modules\Court\Domain\Models\CourtStaffMember as User;
use Modules\Court\Domain\Models\HomeSetting;
use Modules\Court\Domain\Models\Permission;
use Modules\Court\Domain\Models\Role;

/*
 * The public site, the landing-page manager and the staff account pages on the
 * EUISIS stack: each page's component and props, and every save reached from
 * the React payloads (nested JSON, booleans, multipart with `_method`).
 */

/** A landing-page editor: the manager's routes need settings.manage. */
function publicSiteStaff(): User
{
    $role = Role::query()->create(['name' => 'site-editor-'.Str::lower(Str::random(6))]);
    $role->permissions()->sync([Permission::query()->firstOrCreate(['name' => 'settings.manage'], ['label' => 'Manage settings'])->id]);
    $user = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
    $user->roles()->sync([$role->id]);

    return $user;
}

/* ── Public pages ─────────────────────────────────────────────────────── */

test('the signage board shows today\'s cause list with each sitting\'s bench and room, and the notices', function (): void {
    $type = CaseType::query()->create(['name' => 'Labour']);
    $bench = DB::table('court_teams')->insertGetId(['name' => 'Bench One', 'created_at' => now(), 'updated_at' => now()]);
    $case = CourtCase::query()->create([
        'case_number' => 'SG-0001', 'title' => 'Signage case', 'case_type_id' => $type->id,
        'filing_date' => now()->toDateString(), 'status' => 'pending',
    ]);
    $case->forceFill(['assigned_team_id' => $bench])->save();
    $unassigned = CourtCase::query()->create([
        'case_number' => 'SG-0002', 'title' => 'Unassigned case', 'case_type_id' => $type->id,
        'filing_date' => now()->toDateString(), 'status' => 'pending',
    ]);
    $hearing = fn (CourtCase $for, string $day, string $time, ?string $room) => DB::table('court_case_hearings')->insert([
        'case_id' => $for->id, 'hearing_at' => $day.' '.$time, 'type' => 'Mention', 'location' => $room,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $hearing($unassigned, now()->format('Y-m-d'), '14:00:00', null);
    $hearing($case, now()->format('Y-m-d'), '10:30:00', 'Room 2');
    Announcement::query()->create(['title' => 'Holiday', 'content' => '<p>Closed&nbsp;Friday.</p><p>Back Monday.</p><script>x</script>', 'status' => 'active']);
    Announcement::query()->create(['title' => 'Old', 'content' => '<p>Gone.</p>', 'status' => 'inactive']);

    $this->get(route('court.public.signage'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Court/Public/Signage')
            ->where('today.date', now()->toDateString())
            // Today's sittings in time order, with the sitting, the case's bench and the room.
            ->has('today.hearings', 2)
            ->where('today.hearings.0', fn ($row): bool => $row['time'] === '10:30' && $row['case_number'] === 'SG-0001'
                && $row['case_type'] === 'Labour' && $row['type'] === 'Mention' && $row['location'] === 'Room 2'
                && $row['bench_id'] === $bench && $row['bench'] === 'Bench One')
            ->where('today.hearings.1.time', '14:00')
            ->where('today.hearings.1.bench', null)
            ->where('benches', fn ($benches): bool => collect($benches)->contains(fn (array $one): bool => $one['id'] === $bench && $one['name'] === 'Bench One'))
            ->where('nextDay', null)
            // A notice is one line of plain text: no markup, no script, the paragraphs spaced.
            ->has('announcements', 1)
            ->where('announcements.0.title', 'Holiday')
            ->where('announcements.0.summary', 'Closed Friday. Back Monday.')
            ->where('registry', ['office_hours' => null, 'phone' => null, 'address' => null])
            ->where('refreshSeconds', 60)
            ->where('timezone', config('court.timezone'))
            ->has('now')
            ->missing('activeStaff')->missing('todayCases')->missing('statusCounts'));
});

test('the signage board looks ahead to the next sitting day within two weeks', function (): void {
    $type = CaseType::query()->create(['name' => 'Labour']);
    $case = CourtCase::query()->create([
        'case_number' => 'SG-0003', 'title' => 'Later case', 'case_type_id' => $type->id,
        'filing_date' => now()->toDateString(), 'status' => 'pending',
    ]);
    $sit = fn (string $at) => DB::table('court_case_hearings')->insert(['case_id' => $case->id, 'hearing_at' => $at, 'created_at' => now(), 'updated_at' => now()]);
    $sit(now()->addDays(3)->format('Y-m-d').' 09:00:00');
    $sit(now()->addDays(3)->format('Y-m-d').' 11:00:00');
    $sit(now()->addDays(5)->format('Y-m-d').' 09:00:00');

    $this->get(route('court.public.signage'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today.hearings', [])
            ->where('nextDay.date', now()->addDays(3)->toDateString())
            ->where('nextDay.hearings', fn ($rows): bool => collect($rows)->pluck('time')->all() === ['09:00', '11:00']));

    // Nothing within the next two weeks: no next day.
    DB::table('court_case_hearings')->delete();
    $sit(now()->addDays(20)->format('Y-m-d').' 09:00:00');
    $this->get(route('court.public.signage'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('nextDay', null));
});

test('the signage board lists decisions released to the parties lately, by case number only', function (): void {
    $type = CaseType::query()->create(['name' => 'Labour']);
    $case = CourtCase::query()->create(['case_number' => 'SG-0004', 'title' => 'Decided', 'case_type_id' => $type->id, 'filing_date' => now()->toDateString(), 'status' => 'closed']);
    $decision = fn (string $number, string $status, ?Carbon $approved) => DB::table('court_decisions')->insert([
        'court_case_id' => $case->id, 'case_number' => $number, 'name' => 'Decision', 'decision_content' => '<p>Private reasons</p>',
        'applicant_full_name' => 'Private Party', 'status' => $status, 'approved_at' => $approved, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $decision('SG/REL/01', 'published', now()->subDays(2));
    $decision('SG/DRAFT/02', 'draft', null);
    $decision('SG/UNAPPROVED/03', 'published', null);
    $decision('SG/OLD/04', 'published', now()->subDays(40));

    $this->get(route('court.public.signage'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('decisions', [['case_number' => 'SG/REL/01', 'released' => now()->subDays(2)->toDateString()]]))
        ->assertDontSee('Private Party', false)
        ->assertDontSee('Private reasons', false);
});

test('the signage board gives the court\'s figures and this week\'s sitting days', function (): void {
    $type = CaseType::query()->create(['name' => 'Labour']);
    $open = CourtCase::query()->create(['case_number' => 'SG-0006', 'title' => 'Open', 'case_type_id' => $type->id, 'filing_date' => now()->toDateString(), 'status' => 'active']);
    $old = CourtCase::query()->create(['case_number' => 'SG-0007', 'title' => 'Old', 'case_type_id' => $type->id, 'filing_date' => now()->subMonth()->toDateString(), 'status' => 'closed']);
    $old->forceFill(['created_at' => now()->subMonth()])->save();
    $sit = fn (string $at) => DB::table('court_case_hearings')->insert(['case_id' => $open->id, 'hearing_at' => $at, 'created_at' => now(), 'updated_at' => now()]);
    $sit(now()->format('Y-m-d').' 09:00:00');
    $sit(now()->format('Y-m-d').' 11:00:00');
    $sit(now()->addDays(2)->format('Y-m-d').' 09:00:00');
    $sit(now()->addDays(9)->format('Y-m-d').' 09:00:00');
    DB::table('court_decisions')->insert([
        'court_case_id' => $old->id, 'case_number' => 'SG-0007', 'name' => 'Decision', 'decision_content' => 'x',
        'status' => 'published', 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->get(route('court.public.signage'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('stats.hearings_today', 2)
            ->where('stats.hearings_week', 3)
            ->where('stats.filed_today', 1)
            ->where('stats.decisions_month', 1)
            ->where('stats.total_cases', 2)
            ->where('stats.by_status', fn ($rows): bool => collect($rows)->pluck('total', 'label')->sortKeys()->all() === ['active' => 1, 'closed' => 1])
            ->where('week', [
                ['date' => now()->toDateString(), 'count' => 2],
                ['date' => now()->addDays(2)->toDateString(), 'count' => 1],
            ]));
});

test('the signage board points parties to their portal with a QR code', function (): void {
    $this->get(route('court.public.signage'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('portal.url', fn (string $url): bool => $url !== '')
            ->where('portal.qr', fn (?string $svg): bool => $svg !== null && str_starts_with($svg, '<svg') && ! str_contains($svg, '<?xml')));
});

test('the signage board shows the registry\'s hours, phone and address from the landing manager, in Amharic whatever the browser\'s language', function (): void {
    HomeSetting::setJson('footer.settings', [
        'office_hours' => 'Mon-Fri 8:30-17:30', 'office_hours_am' => 'ከሰኞ እስከ ዓርብ 2:30-11:30', 'contact_phone' => '+251 11 000 0000',
        'contact_address' => 'Arada', 'contact_address_am' => 'አራዳ',
    ]);
    Cache::forget('court.home_footer');

    foreach (['en', 'am'] as $locale) {
        $this->withSession(['app_locale' => $locale])->get(route('court.public.signage'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('registry.phone', '+251 11 000 0000')
                ->where('registry.office_hours', 'ከሰኞ እስከ ዓርብ 2:30-11:30')
                ->where('registry.address', 'አራዳ'));
    }
});

test('the signage board counts this month\'s decisions by the Ethiopian month', function (): void {
    $type = CaseType::query()->create(['name' => 'Labour']);
    $case = CourtCase::query()->create(['case_number' => 'SG-0008', 'title' => 'Decided', 'case_type_id' => $type->id, 'filing_date' => '2026-09-01', 'status' => 'closed']);
    $released = fn (string $at) => DB::table('court_decisions')->insert([
        'court_case_id' => $case->id, 'case_number' => 'SG-0008', 'name' => 'Decision', 'decision_content' => 'x',
        'status' => 'published', 'approved_at' => $at, 'created_at' => now(), 'updated_at' => now(),
    ]);
    // 29 October 2026 is Tikimt 19, 2019: Tikimt began on 11 October.
    $released('2026-10-12 10:00:00'); // Tikimt 2: this month.
    $released('2026-10-05 10:00:00'); // Meskerem 25: last month, though the same Gregorian month.

    $this->travelTo(Carbon::parse('2026-10-29 10:00:00', 'Africa/Addis_Ababa'));
    $this->get(route('court.public.signage'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('stats.decisions_month', 1));
});

test('the signage board names no staff', function (): void {
    User::factory()->create(['name' => 'Abebe Kebede', 'status' => 'active', 'position' => 'Registrar']);

    $this->get(route('court.public.signage'))->assertOk()
        ->assertDontSee('Abebe Kebede', false)
        ->assertDontSee('Registrar', false);
});

test('the signage board\'s today is the day in Addis Ababa, evening included', function (): void {
    $type = CaseType::query()->create(['name' => 'Labour']);
    $case = CourtCase::query()->create(['case_number' => 'SG-0005', 'title' => 'Evening', 'case_type_id' => $type->id, 'filing_date' => '2026-10-28', 'status' => 'pending']);
    $sit = fn (string $at) => DB::table('court_case_hearings')->insert(['case_id' => $case->id, 'hearing_at' => $at, 'created_at' => now(), 'updated_at' => now()]);
    $sit('2026-10-27 23:50:00');
    $sit('2026-10-28 08:15:00');
    $sit('2026-10-28 21:45:00');
    $sit('2026-10-29 00:30:00');

    // Late in the evening: past 21:00, where a window in UTC used to end.
    $this->travelTo(Carbon::parse('2026-10-28 22:30:00', 'Africa/Addis_Ababa'));
    $this->get(route('court.public.signage'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today.date', '2026-10-28')
            ->where('today.hearings', fn ($rows): bool => collect($rows)->pluck('time')->all() === ['08:15', '21:45'])
            ->where('nextDay.date', '2026-10-29'));

    // Just after midnight the new day starts, and yesterday's sittings are gone from it.
    $this->travelTo(Carbon::parse('2026-10-29 00:10:00', 'Africa/Addis_Ababa'));
    $this->get(route('court.public.signage'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today.hearings', fn ($rows): bool => collect($rows)->pluck('time')->all() === ['00:30']));
});
