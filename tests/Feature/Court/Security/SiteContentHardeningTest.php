<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Court\Domain\Models\Announcement;
use Modules\Court\Domain\Models\Applicant;
use Modules\Court\Domain\Models\CaseType;
use Modules\Court\Domain\Models\CourtCase;
use Modules\Court\Domain\Models\CourtStaffMember as User;
use Modules\Court\Domain\Models\Permission;
use Modules\Court\Domain\Models\Role;

/*
 * Site content: the links landing editors type reach an href only as http(s),
 * # anchors or site paths (checked on save, dropped on output); the user
 * manual, announcements and About pages are purified when saved and when
 * shown; section settings store only validated keys; validation messages
 * name the fields in the request's language; and the public signage board
 * shows applicants' initials, not their names.
 */

function contentHardeningStaff(array $permissions): User
{
    $role = Role::query()->create(['name' => 'content-'.Str::lower(Str::random(8))]);
    $role->permissions()->sync(collect($permissions)->map(
        fn (string $permission): int => Permission::query()->firstOrCreate(['name' => $permission], ['label' => Str::headline($permission)])->id,
    )->all());
    $user = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
    $user->roles()->sync([$role->id]);

    return $user;
}

/** Fields that must never survive into stored or shown rich text. */
const CONTENT_HARDENING_PAYLOAD = '<p>Hi</p><script>alert(1)</script><img src="x" onerror="alert(1)"><a href="&#106;avascript:alert(1)">x</a><p onclick="alert(1)">Tap</p>';

function contentHardeningIsClean(string $html): bool
{
    $lower = strtolower($html);

    return ! str_contains($lower, '<script')
        && ! str_contains($lower, 'onerror')
        && ! str_contains($lower, 'onclick')
        && ! str_contains($lower, 'javascript')
        && ! str_contains($lower, '&#106;');
}

beforeEach(fn () => Cache::flush());

// ---------------------------------------------------------------- signage
// The court has no website of its own (ADR 0051): the checks on its landing, manual,
// announcement and About content went with those pages.

test('the public signage board names the parties of the next sitting only', function (): void {
    $type = CaseType::query()->create(['name' => 'Labour']);
    $party = fn (string $first, string $middle, string $last) => Applicant::create([
        'first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, 'gender' => 'female',
        'phone' => '+251911'.random_int(100000, 999999), 'email' => 'signage-'.uniqid().'@example.com', 'address' => 'Addis Ababa',
        'national_id_number' => (string) random_int(1000000000000000, 9999999999999999), 'password' => Hash::make('password'),
        'is_active' => true, 'is_lawyer' => false,
    ]);
    $case = fn (string $number, Applicant $applicant, string $respondent) => CourtCase::query()->create([
        'case_number' => $number, 'title' => 'Private dispute', 'case_type_id' => $type->id,
        'filing_date' => '2026-10-28', 'status' => 'pending', 'applicant_id' => $applicant->id, 'respondent_name' => $respondent,
    ]);
    $earlier = $case('SG/00001/26', $party('Abeba', 'Earlier', 'Party'), 'Earlier Respondent Office');
    $next = $case('SG/00002/26', $party('Helina', 'Birtukan', 'Paulos'), 'Next Respondent Office');
    $later = $case('SG/00003/26', $party('Selam', 'Later', 'Party'), 'Later Respondent Office');
    $sit = fn (CourtCase $for, string $time) => DB::table('court_case_hearings')->insert(['case_id' => $for->id, 'hearing_at' => '2026-10-28 '.$time, 'created_at' => now(), 'updated_at' => now()]);
    $sit($earlier, '09:00:00');
    $sit($next, '11:00:00');
    $sit($later, '14:00:00');

    // At 10:00 the 11:00 sitting is next: its plaintiff and defendant show; the others by their number only.
    $this->travelTo(Carbon::parse('2026-10-28 10:00:00', 'Africa/Addis_Ababa'));
    $this->get(route('court.public.signage'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('today.hearings.1.case_number', 'SG/00002/26')
            ->where('today.hearings.1.parties', ['plaintiff' => 'Helina Birtukan Paulos', 'plaintiff_others' => 0, 'defendant' => 'Next Respondent Office'])
            ->missing('today.hearings.0.parties')
            ->missing('today.hearings.2.parties')
            ->missing('today.hearings.0.case_id')
            ->missing('todayCases'))
        ->assertDontSee('Earlier Respondent Office', false)
        ->assertDontSee('Abeba', false)
        ->assertDontSee('Later Respondent Office', false)
        ->assertDontSee('Selam', false)
        ->assertDontSee('Private dispute', false);
});
