<?php

declare(strict_types=1);

use App\Backbone\Contracts\EmployeeWorkWeek;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Models\UserOrganizationScope;
use App\Services\OrganizationScope\OrganizationScopeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Attendance\Domain\Models\AttendanceDevice;
use Modules\Attendance\Domain\Models\AttendancePunch;
use Modules\FaceVerification\Application\Data\FaceReading;
use Modules\FaceVerification\Application\Exceptions\FaceEngineUnavailable;
use Modules\FaceVerification\Application\Ports\FaceEngine;
use Modules\FaceVerification\Application\Services\FaceMath;
use Modules\FaceVerification\Application\Services\TemplateVault;
use Modules\FaceVerification\Contracts\Data\FaceChallenge;
use Modules\FaceVerification\Contracts\Data\FaceVerificationRoles;
use Modules\FaceVerification\Contracts\FaceVerifier;
use Modules\FaceVerification\Domain\Models\FaceConsent;
use Modules\FaceVerification\Domain\Models\FaceEnrollment;
use Modules\FaceVerification\Domain\Models\FaceVerificationAttempt;
use Modules\FaceVerification\Domain\Models\FaceVerificationSetting;
use Modules\FaceVerification\Infrastructure\Engine\HttpFaceEngine;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Face verification (ADR 0063, Modules/FaceVerification/README.md)
|--------------------------------------------------------------------------
|
| The face engine is replaced by a fake that reads a small JSON description
| out of each "image" (who is in it, how the head is turned, how many faces).
| Two institutions: Health and Education; employees A and B serve Health, C
| serves Education.
*/

/** A fake JPEG: the JPEG magic bytes, then what the fake engine should "see". */
function fvImage(?string $person, float $yaw = 0.0, array $extra = []): string
{
    static $serial = 0;
    $serial++;
    $payload = json_encode(['person' => $person, 'yaw' => $yaw, 'n' => $serial, ...$extra], JSON_THROW_ON_ERROR);

    return "\xFF\xD8\xFF".str_pad($payload, 120);
}

/** @param list<string> $steps */
function fvFrames(array $steps, string $person, array $overrides = []): array
{
    $frames = [];
    foreach ($steps as $i => $step) {
        $yaw = match ($step) { FaceChallenge::LEFT => 0.32, FaceChallenge::RIGHT => -0.31, default => 0.02 };
        $frames[] = $overrides[$i] ?? fvImage($person, $yaw);
    }

    return $frames;
}

function fvEncoded(array $frames): array
{
    return array_map('base64_encode', $frames);
}

/** @param array<int, string> $permissions */
function fvUser(string $role, array $permissions, ?Organization $scope, ?string $employeeId = null): User
{
    $roleModel = Role::findOrCreate($role, 'web');
    foreach ($permissions as $permission) {
        $roleModel->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $user = User::factory()->create(['status' => 'active', 'employee_id' => $employeeId]);
    $user->assignRole($roleModel);
    if ($scope !== null) {
        UserOrganizationScope::query()->create(['user_id' => $user->id, 'organization_id' => $scope->id, 'scope_type' => 'self', 'is_active' => true]);
    }
    $user->forgetCachedPermissions();

    return $user->fresh();
}

function fvEmployee(string $number, Organization $org): Employee
{
    $employee = Employee::query()->create([
        'employee_number' => $number, 'first_name' => $number, 'last_name' => 'Employee', 'full_name' => "{$number} ሠራተኛ", 'name_en' => "{$number} Employee",
        'email' => strtolower($number).'@fv.test', 'status' => 'active', 'gender' => 'female', 'service_start_date' => '2018-01-01',
    ]);
    $assignment = EmployeeAssignment::query()->create([
        'employee_id' => $employee->id, 'organization_id' => $org->id, 'organization_unit_id' => test()->units[$org->id],
        'assignment_status' => 'active', 'effective_from' => '2020-01-01', 'is_current' => true,
    ]);
    $employee->forceFill(['current_assignment_id' => $assignment->id])->save();

    return $employee->fresh();
}

/** Gives consent and enrols through the service, as the employee themself would. */
function fvEnroll(Employee $employee, string $person, User $actor): void
{
    $service = app(\Modules\FaceVerification\Application\Services\FaceEnrollmentService::class);
    $service->giveConsent($employee, FaceConsent::CHANNEL_SELF, $actor);
    $challenge = app(FaceVerifier::class)->challenge();
    $outcome = $service->enroll($employee, $challenge->token, fvFrames($challenge->steps, $person), FaceEnrollment::CHANNEL_SELF, $actor);
    expect($outcome['ok'])->toBeTrue($outcome['reason'] ?? '');
}

function fvVerify(Employee $employee, string $person, array $overrides = [], ?FaceChallenge $challenge = null): \Modules\FaceVerification\Contracts\Data\FaceVerificationResult
{
    $verifier = app(FaceVerifier::class);
    $challenge ??= $verifier->challenge();

    return $verifier->verify($employee->id, $challenge->token, fvFrames($challenge->steps, $person, $overrides), 'attendance', ['type' => 'test']);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00', 'Africa/Addis_Ababa'));
    config(['face_verification.template_key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'face_verification.engine.key' => str_repeat('e', 40)]);

    $this->engine = new class implements FaceEngine
    {
        public bool $down = false;

        public int $calls = 0;

        public function featureModel(): string
        {
            return HttpFaceEngine::FEATURE_MODEL;
        }

        public function analyze(array $images): array
        {
            $this->calls++;
            if ($this->down) {
                throw new FaceEngineUnavailable('down');
            }

            return array_map(function (string $bytes): FaceReading {
                $data = json_decode(trim(substr($bytes, 3)), true);
                if (! is_array($data)) {
                    return FaceReading::fromEngine(['error' => 'image_unreadable']);
                }
                $faces = (int) ($data['faces'] ?? ($data['person'] === null ? 0 : 1));
                $feature = null;
                if ($faces === 1) {
                    // Each person a fixed direction, the head turn bending it a little.
                    mt_srand(crc32((string) $data['person']));
                    $base = array_map(fn (): float => mt_rand(-1000, 1000) / 1000, range(1, 128));
                    mt_srand(crc32((string) $data['n']));
                    $feature = FaceMath::mean([array_map(fn (float $v): float => $v + abs((float) $data['yaw']) * mt_rand(-1000, 1000) / 1000, $base)]);
                    mt_srand();
                }

                return FaceReading::fromEngine([
                    'faces' => $faces, 'yaw' => $faces === 1 ? (float) $data['yaw'] : null, 'feature' => $feature,
                    'problems' => $data['problems'] ?? ($faces === 0 ? ['no_face'] : ($faces > 1 ? ['several_faces'] : [])),
                    'fingerprint' => (string) ($data['same_as'] ?? md5($bytes)), 'eye_distance' => 60.0, 'sharpness' => 300.0, 'brightness' => 120.0,
                ]);
            }, $images);
        }
    };
    app()->instance(FaceEngine::class, $this->engine);

    $type = OrganizationType::query()->create(['code' => 'FV-TYPE', 'name_en' => 'Bureau']);
    $this->health = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'FV-HB', 'name_en' => 'Health Bureau', 'name_am' => 'ጤና ቢሮ', 'status' => 'active']);
    $this->education = Organization::query()->create(['organization_type_id' => $type->id, 'code' => 'FV-EB', 'name_en' => 'Education Bureau', 'name_am' => 'ትምህርት ቢሮ', 'status' => 'active']);
    $this->units = [];
    foreach ([$this->health, $this->education] as $org) {
        $this->units[$org->id] = OrganizationUnit::query()->create(['organization_id' => $org->id, 'code' => $org->code.'-HR', 'name_en' => 'HR', 'unit_type' => 'directorate', 'status' => 'active'])->id;
    }
    $this->employeeA = fvEmployee('FV-A', $this->health);
    $this->employeeB = fvEmployee('FV-B', $this->health);
    $this->employeeC = fvEmployee('FV-C', $this->education);

    FaceVerificationSetting::query()->create(['scope_key' => FaceVerificationSetting::CITY, 'enabled' => true]);

    app()->instance(EmployeeWorkWeek::class, new class implements EmployeeWorkWeek
    {
        public function dayWeight(string $employeeId, string $date): float
        {
            return 1.0;
        }

        public function dayMinutes(string $employeeId, string $date): ?int
        {
            return 480;
        }

        public function daySegments(string $employeeId, string $date): array
        {
            return [['08:30', '12:30'], ['13:30', '17:30']];
        }
    });

    $this->userA = fvUser('FV Employee', FaceVerificationRoles::EMPLOYEE_PERMISSIONS, $this->health, $this->employeeA->id);
    $this->userB = fvUser('FV Employee', FaceVerificationRoles::EMPLOYEE_PERMISSIONS, $this->health, $this->employeeB->id);
    $this->hrHealth = fvUser('FV HR', FaceVerificationRoles::HR_PERMISSIONS, $this->health);
    $this->adminHealth = fvUser('FV Org Admin', [...FaceVerificationRoles::ORGANIZATIONAL_ADMIN_PERMISSIONS, 'face-verification.settings.manage'], $this->health);
    $this->cityAdmin = fvUser('City Admin', [...FaceVerificationRoles::HR_PERMISSIONS, 'face-verification.settings.manage'], null);

    app(OrganizationScopeService::class)->clearCache();
});

// ── Consent and enrolment by the employee ──────────────────────────────────

test('an employee consents, enrols with a live capture, and the template is kept only encrypted', function (): void {
    $this->actingAs($this->userA)->get(route('employee.face.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/face-verification/MyFace', false)->where('faceConsent', null)->where('faceEnrollment', null)->where('faceAvailable', true));

    // No consent yet: the capture is refused and logged.
    $challenge = $this->postJson(route('employee.face.challenge'))->assertOk()->json();
    expect($challenge['steps'])->toHaveCount(4)->and($challenge['steps'][0])->toBe('center')->and($challenge['steps'][3])->toBe('center');
    $this->postJson(route('employee.face.enroll'), ['challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'alice'))])
        ->assertStatus(422)->assertJsonPath('reason', 'no_consent');

    $this->post(route('employee.face.consent'), ['agree' => '0'])->assertSessionHasErrors('agree');
    $this->post(route('employee.face.consent'), ['agree' => '1'])->assertSessionHas('success');
    expect(FaceConsent::query()->sole())->channel->toBe('self')->notice_version->toBe(FaceConsent::NOTICE_VERSION);

    $challenge = $this->postJson(route('employee.face.challenge'))->json();
    $this->postJson(route('employee.face.enroll'), ['challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'alice'))])
        ->assertOk()->assertJsonPath('ok', true);

    $enrollment = FaceEnrollment::query()->sole();
    expect($enrollment->employee_id)->toBe($this->employeeA->id)
        ->and($enrollment->channel)->toBe('self')
        ->and($enrollment->feature_model)->toBe('sface-2021dec')
        ->and($enrollment->getRawOriginal('template'))->not->toContain('0.')
        ->and(app(TemplateVault::class)->open($enrollment->template)['feature'])->toHaveCount(128)
        ->and($enrollment->toArray())->not->toHaveKey('template');
    expect(AuditLog::query()->where('event_type', 'face_verification.consent_given')->count())->toBe(1)
        ->and(AuditLog::query()->where('event_type', 'face_verification.enrolled')->count())->toBe(1);

    // The same challenge never works twice.
    $this->postJson(route('employee.face.enroll'), ['challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'alice'))])
        ->assertStatus(422)->assertJsonPath('reason', 'challenge_invalid');

    // The page shows the enrolment, never the template.
    $this->get(route('employee.face.index'))->assertInertia(fn (Assert $page) => $page
        ->where('faceEnrollment.current_model', true)->where('faceConsent.channel', 'self')->missing('faceEnrollment.template'));
});

test('a self test passes for the employee and fails for someone else', function (): void {
    fvEnroll($this->employeeA, 'alice', $this->userA);
    $this->actingAs($this->userA);

    $challenge = $this->postJson(route('employee.face.challenge'))->json();
    $this->postJson(route('employee.face.test'), ['challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'alice'))])->assertOk()->assertJsonPath('ok', true);

    $challenge = $this->postJson(route('employee.face.challenge'))->json();
    $this->postJson(route('employee.face.test'), ['challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'mallory'))])->assertStatus(422)->assertJsonPath('reason', 'no_match');

    expect(FaceVerificationAttempt::query()->where('purpose', 'self_test')->pluck('result')->sort()->values()->all())->toBe(['rejected', 'verified'])
        ->and(FaceEnrollment::query()->sole()->last_verified_at)->not->toBeNull();
});

test('withdrawing consent deletes the template at once and stops checks', function (): void {
    fvEnroll($this->employeeA, 'alice', $this->userA);

    $this->actingAs($this->userA)->post(route('employee.face.withdraw'))->assertSessionHas('success');

    expect(FaceEnrollment::query()->count())->toBe(0)
        ->and(FaceConsent::query()->sole()->withdrawn_at)->not->toBeNull()
        ->and(AuditLog::query()->where('event_type', 'face_verification.consent_withdrawn')->count())->toBe(1)
        ->and(fvVerify($this->employeeA, 'alice')->reason)->toBe('not_enrolled');
    $this->post(route('employee.face.withdraw'))->assertSessionHas('error');
});

test('a user without an employee record or without the permission gets nothing', function (): void {
    $this->actingAs(fvUser('FV Employee', FaceVerificationRoles::EMPLOYEE_PERMISSIONS, $this->health))->get(route('employee.face.index'))->assertForbidden();
    $this->actingAs(fvUser('FV Nobody', [], $this->education, $this->employeeC->id))->get(route('employee.face.index'))->assertForbidden();
});

// ── The check ───────────────────────────────────────────────────────────────

test('the check refuses photos, wrong turns, swapped faces and bad frames', function (): void {
    fvEnroll($this->employeeA, 'alice', $this->userA);
    $verifier = app(FaceVerifier::class);

    expect(fvVerify($this->employeeA, 'alice'))->verified->toBeTrue();

    // A turn the wrong way (a replayed video in the other order).
    $challenge = $verifier->challenge();
    $wrong = array_map(fn (string $step): string => match ($step) { 'left' => fvImage('alice', -0.3), 'right' => fvImage('alice', 0.3), default => fvImage('alice', 0.0) }, $challenge->steps);
    expect($verifier->verify($this->employeeA->id, $challenge->token, $wrong, 'attendance')->reason)->toBe('liveness_failed');

    // No turn at all: a photo held up.
    $challenge = $verifier->challenge();
    $photo = array_map(fn (): string => fvImage('alice', 0.0), $challenge->steps);
    expect($verifier->verify($this->employeeA->id, $challenge->token, $photo, 'attendance')->reason)->toBe('liveness_failed');

    // The same picture sent twice.
    expect(fvVerify($this->employeeA, 'alice', [3 => fvImage('alice', 0.0, ['same_as' => 'x']), 0 => fvImage('alice', 0.0, ['same_as' => 'x'])])->reason)->toBe('liveness_failed');

    // Someone else's face in the turns.
    $challenge = $verifier->challenge();
    $swapped = fvFrames($challenge->steps, 'alice', [1 => fvImage('mallory', $challenge->steps[1] === 'left' ? 0.3 : -0.3)]);
    expect($verifier->verify($this->employeeA->id, $challenge->token, $swapped, 'attendance')->reason)->toBe('not_same_person');

    // Two faces, no face, a dark front frame, too few frames, not images.
    expect(fvVerify($this->employeeA, 'alice', [1 => fvImage('alice', 0.3, ['faces' => 2])])->reason)->toBe('several_faces')
        ->and(fvVerify($this->employeeA, 'alice', [2 => fvImage(null)])->reason)->toBe('no_face')
        ->and(fvVerify($this->employeeA, 'alice', [0 => fvImage('alice', 0.0, ['problems' => ['too_dark']])])->reason)->toBe('poor_image');
    $challenge = $verifier->challenge();
    expect($verifier->verify($this->employeeA->id, $challenge->token, [fvImage('alice')], 'attendance')->reason)->toBe('frames_invalid');
    $challenge = $verifier->challenge();
    expect($verifier->verify($this->employeeA->id, $challenge->token, ['GIF89a'.str_repeat('x', 200), 'a', 'b', 'c'], 'attendance')->reason)->toBe('frames_invalid');

    // An unknown or expired challenge.
    expect($verifier->verify($this->employeeA->id, 'made-up', fvFrames(['center', 'left', 'right', 'center'], 'alice'), 'attendance')->reason)->toBe('challenge_invalid');
    $challenge = $verifier->challenge();
    $this->travel(91)->seconds();
    expect($verifier->verify($this->employeeA->id, $challenge->token, fvFrames($challenge->steps, 'alice'), 'attendance')->reason)->toBe('challenge_invalid');
});

test('repeated failures lock the employee out for a while, an engine outage does not', function (): void {
    fvEnroll($this->employeeA, 'alice', $this->userA);

    $this->engine->down = true;
    foreach (range(1, 6) as $_) {
        expect(fvVerify($this->employeeA, 'alice')->reason)->toBe('engine_unavailable');
    }
    $this->engine->down = false;
    expect(FaceVerificationAttempt::query()->where('reason', 'engine_unavailable')->where('result', 'error')->count())->toBe(6);

    foreach (range(1, 5) as $_) {
        expect(fvVerify($this->employeeA, 'mallory')->reason)->toBe('no_match');
    }
    $calls = $this->engine->calls;
    expect(fvVerify($this->employeeA, 'alice')->reason)->toBe('locked')
        ->and($this->engine->calls)->toBe($calls);

    $this->travel(16)->minutes();
    expect(fvVerify($this->employeeA, 'alice')->verified)->toBeTrue();
});

test('nothing is checked while face verification is off or the template key is missing', function (): void {
    fvEnroll($this->employeeA, 'alice', $this->userA);

    FaceVerificationSetting::query()->update(['enabled' => false]);
    app()->forgetScopedInstances();
    expect(app(FaceVerifier::class)->available())->toBeFalse()
        ->and(fvVerify($this->employeeA, 'alice')->reason)->toBe('disabled');

    FaceVerificationSetting::query()->update(['enabled' => true]);
    app()->forgetScopedInstances();
    config(['face_verification.template_key' => null]);
    expect(app(FaceVerifier::class)->available())->toBeFalse()
        ->and(fvVerify($this->employeeA, 'alice')->reason)->toBe('not_configured');
});

test('a template from another feature model is never compared', function (): void {
    fvEnroll($this->employeeA, 'alice', $this->userA);
    FaceEnrollment::query()->update(['feature_model' => 'old-model']);

    expect(fvVerify($this->employeeA, 'alice')->reason)->toBe('model_changed');
});

test('one face is never enrolled as two employees', function (): void {
    fvEnroll($this->employeeA, 'alice', $this->userA);
    $this->actingAs($this->userB)->post(route('employee.face.consent'), ['agree' => '1']);

    $challenge = $this->postJson(route('employee.face.challenge'))->json();
    $this->postJson(route('employee.face.enroll'), ['challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'alice'))])
        ->assertStatus(422)->assertJsonPath('reason', 'duplicate_face');

    expect(FaceEnrollment::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('event_type', 'face_verification.enrollment_refused')->sole()->new_values['matches_employee_id'])->toBe($this->employeeA->id);

    // Their own face goes through.
    $challenge = $this->postJson(route('employee.face.challenge'))->json();
    $this->postJson(route('employee.face.enroll'), ['challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'bob'))])->assertOk();
});

// ── Enrolment by an HR officer ──────────────────────────────────────────────

test('an HR officer records a signed consent and enrols an employee of their institution only', function (): void {
    $this->actingAs($this->hrHealth)->get(route('face-verification.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/face-verification/Enrollments', false)->has('faceEmployees.data', 2));
    $this->get(route('face-verification.index', ['state' => 'enrolled']))->assertInertia(fn (Assert $page) => $page->has('faceEmployees.data', 0));

    // Education is outside the officer's scope.
    $this->get(route('face-verification.employees.show', $this->employeeC))->assertForbidden();
    $this->post(route('face-verification.employees.consent', $this->employeeC), ['document_reference' => 'FV-1', 'confirm' => '1'])->assertForbidden();
    $this->postJson(route('face-verification.employees.challenge', $this->employeeC))->assertForbidden();

    $this->get(route('face-verification.employees.show', $this->employeeB))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/face-verification/EmployeeFace', false)->where('faceCan.enroll', true)->where('faceConsent', null));

    $this->post(route('face-verification.employees.consent', $this->employeeB), ['document_reference' => '', 'confirm' => '1'])->assertSessionHasErrors('document_reference');
    $this->post(route('face-verification.employees.consent', $this->employeeB), ['document_reference' => 'HR/FV/0042', 'confirm' => '1'])->assertSessionHas('success');
    expect(FaceConsent::query()->sole())->channel->toBe('recorded')->document_reference->toBe('HR/FV/0042');

    $challenge = $this->postJson(route('face-verification.employees.challenge', $this->employeeB))->assertOk()->json();
    $this->postJson(route('face-verification.employees.enroll', $this->employeeB), ['challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'bob'))])->assertOk();
    expect(FaceEnrollment::query()->sole())->channel->toBe('officer')->enrolled_by->toBe($this->hrHealth->id);

    $this->get(route('face-verification.index', ['state' => 'enrolled']))->assertInertia(fn (Assert $page) => $page->has('faceEmployees.data', 1)->where('faceEmployees.data.0.id', $this->employeeB->id));

    // Removing needs a reason, and is audited.
    $this->delete(route('face-verification.employees.enrollment.destroy', $this->employeeB), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->delete(route('face-verification.employees.enrollment.destroy', $this->employeeB), ['reason' => 'Enrolled with glasses by mistake'])->assertSessionHas('success');
    expect(FaceEnrollment::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('event_type', 'face_verification.enrollment_removed')->count())->toBe(1);
});

test('an officer never enrols themself through the officer pages', function (): void {
    $self = fvEmployee('FV-D', $this->health);
    $officer = fvUser('FV HR', FaceVerificationRoles::HR_PERMISSIONS, $this->health, $self->id);
    $this->actingAs($officer)->get(route('face-verification.employees.show', $self))->assertOk()->assertInertia(fn (Assert $page) => $page->where('faceCan.enroll', false));
    $this->postJson(route('face-verification.employees.challenge', $self))->assertForbidden();
});

test('an employee who is not active is not enrolled', function (): void {
    $this->employeeB->forceFill(['status' => 'terminated'])->save();
    $this->actingAs($this->hrHealth)->post(route('face-verification.employees.consent', $this->employeeB), ['document_reference' => 'X-1', 'confirm' => '1'])->assertStatus(422);
});

// ── The log and the settings ────────────────────────────────────────────────

test('the check log shows the checks in the viewer\'s scope', function (): void {
    fvEnroll($this->employeeA, 'alice', $this->userA);
    fvVerify($this->employeeA, 'alice');
    app(\Modules\FaceVerification\Application\Services\AttemptRecorder::class)->record($this->employeeC->id, $this->education->id, 'attendance', 'rejected', 'no_match', 0.1, []);

    $this->actingAs($this->hrHealth)->get(route('face-verification.attempts.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/face-verification/Attempts', false)->has('faceAttempts.data', 2)
            ->where('faceAttempts.data.0.employee.id', $this->employeeA->id));
    $this->get(route('face-verification.attempts.index', ['purpose' => 'enrollment']))->assertInertia(fn (Assert $page) => $page->has('faceAttempts.data', 1)->where('faceFilters.purpose', 'enrollment'));
    $this->get(route('face-verification.attempts.index', ['result' => 'rejected']))->assertInertia(fn (Assert $page) => $page->has('faceAttempts.data', 0));

    $this->actingAs($this->userA)->get(route('face-verification.attempts.index'))->assertForbidden();
    $this->actingAs($this->cityAdmin)->get(route('face-verification.attempts.index'))->assertInertia(fn (Assert $page) => $page->has('faceAttempts.data', 3));
});

test('only a city-wide administrator changes the settings, and every change is audited', function (): void {
    $this->actingAs($this->adminHealth)->get(route('face-verification.settings'))->assertForbidden();
    $this->actingAs($this->hrHealth)->get(route('face-verification.settings'))->assertForbidden();

    $this->actingAs($this->cityAdmin)->get(route('face-verification.settings'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('modules/face-verification/Settings', false)->where('faceSettings.enabled', true)
            ->where('faceDeployment.template_key', true)->where('faceDeployment.engine_key', true));

    $valid = ['enabled' => true, 'match_threshold' => 0.45, 'max_failures' => 4, 'lockout_minutes' => 30, 'attempt_retention_days' => 120];
    $this->put(route('face-verification.settings.update'), [...$valid, 'match_threshold' => 0.2])->assertSessionHasErrors('match_threshold');
    $this->put(route('face-verification.settings.update'), $valid)->assertSessionHas('success');
    expect(FaceVerificationSetting::query()->sole())->match_threshold->toBe('0.450')->max_failures->toBe(4)
        ->and(AuditLog::query()->where('event_type', 'face_verification.settings_changed')->sole()->new_values['match_threshold'])->toBe('0.450');

    // Saving the same values again writes no audit row; switching on without the key is refused.
    $this->put(route('face-verification.settings.update'), $valid);
    expect(AuditLog::query()->where('event_type', 'face_verification.settings_changed')->count())->toBe(1);
    config(['face_verification.template_key' => null]);
    $this->put(route('face-verification.settings.update'), $valid)->assertSessionHasErrors('enabled');
});

// ── Retention ───────────────────────────────────────────────────────────────

test('the retention command deletes templates of employees who left and old check records', function (): void {
    fvEnroll($this->employeeA, 'alice', $this->userA);
    fvEnroll($this->employeeB, 'bob', $this->userB);
    $this->employeeB->forceFill(['status' => 'terminated'])->save();
    FaceVerificationAttempt::query()->update(['attempted_at' => CarbonImmutable::now('UTC')->subDays(91)]);
    fvVerify($this->employeeA, 'alice');

    Artisan::call('face-verification:prune');

    expect(FaceEnrollment::query()->pluck('employee_id')->all())->toBe([$this->employeeA->id])
        ->and(FaceVerificationAttempt::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('event_type', 'face_verification.data_pruned')->sole()->new_values)->toMatchArray(['templates_deleted' => 1]);
});

// ── Attendance by face ──────────────────────────────────────────────────────

function fvDevice(Organization $org, array $methods): array
{
    $plain = AttendanceDevice::CREDENTIAL_PREFIX.Str::random(48);
    $device = new AttendanceDevice(['organization_id' => $org->id, 'device_code' => 'FVD-'.Str::upper(Str::random(6)), 'name' => 'Face kiosk', 'methods' => $methods]);
    $device->forceFill(['status' => AttendanceDevice::STATUS_ACTIVE, 'credential_hash' => AttendanceDevice::hashCredential($plain), 'credential_prefix' => substr($plain, 0, 12)])->save();

    return [$device, $plain];
}

test('a face kiosk records a check-in only after the face passed', function (): void {
    fvEnroll($this->employeeA, 'alice', $this->userA);
    [$device, $token] = fvDevice($this->health, ['face_check']);

    $this->get(route('attendance.face-kiosk'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('modules/attendance/FaceKiosk', false));

    $challenge = $this->withToken($token)->postJson(route('api.attendance.face.challenge'))->assertOk()->json();
    $this->withToken($token)->postJson(route('api.attendance.face.check-ins.store'), [
        'employee_number' => 'FV-A', 'challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'mallory')),
    ])->assertStatus(422)->assertJsonPath('reason', 'face_no_match');
    expect(AttendancePunch::query()->count())->toBe(0);

    $challenge = $this->withToken($token)->postJson(route('api.attendance.face.challenge'))->json();
    $this->withToken($token)->postJson(route('api.attendance.face.check-ins.store'), [
        'employee_number' => 'FV-A', 'challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'alice')),
    ])->assertOk()->assertJsonPath('result', 'accepted')->assertJsonPath('employee.employee_number', 'FV-A');

    $punch = AttendancePunch::query()->sole();
    expect($punch->employee_id)->toBe($this->employeeA->id)->and($punch->method)->toBe('face_check')->and($punch->device_id)->toBe($device->id)
        ->and(FaceVerificationAttempt::query()->where('result', 'verified')->where('context_type', 'attendance_device')->where('context_id', $device->id)->count())->toBe(1);

    // An unknown number and someone not enrolled.
    $challenge = $this->withToken($token)->postJson(route('api.attendance.face.challenge'))->json();
    $this->withToken($token)->postJson(route('api.attendance.face.check-ins.store'), ['employee_number' => 'NOPE', 'challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'alice'))])
        ->assertStatus(422)->assertJsonPath('reason', 'employee_not_found');
    $challenge = $this->withToken($token)->postJson(route('api.attendance.face.challenge'))->json();
    $this->withToken($token)->postJson(route('api.attendance.face.check-ins.store'), ['employee_number' => 'FV-B', 'challenge' => $challenge['token'], 'frames' => fvEncoded(fvFrames($challenge['steps'], 'bob'))])
        ->assertStatus(422)->assertJsonPath('reason', 'face_not_enrolled');
});

test('a face_check check-in never comes through the batch endpoint, and other devices cannot use the face endpoint', function (): void {
    fvEnroll($this->employeeA, 'alice', $this->userA);
    [, $kiosk] = fvDevice($this->health, ['face_check']);
    [, $reader] = fvDevice($this->health, ['fingerprint', 'face']);

    $this->withToken($kiosk)->postJson(route('api.attendance.punches.store'), ['punches' => [
        ['event_id' => 'x1', 'method' => 'face_check', 'employee_number' => 'FV-A', 'punched_at' => now()->toIso8601String()],
    ]])->assertUnprocessable();
    $this->withToken($kiosk)->postJson(route('api.attendance.punches.store'), ['punches' => [
        ['event_id' => 'x2', 'method' => 'face', 'employee_number' => 'FV-A', 'punched_at' => now()->toIso8601String()],
    ]])->assertOk()->assertJsonPath('results.0.reason', 'method_not_allowed');

    $this->withToken($reader)->postJson(route('api.attendance.face.challenge'))->assertForbidden();
    $this->withToken($reader)->postJson(route('api.attendance.face.check-ins.store'), ['employee_number' => 'FV-A', 'challenge' => 'x', 'frames' => ['a', 'b']])->assertForbidden();
    expect(AttendancePunch::query()->count())->toBe(0);
});

test('the face kiosk says so when face verification is off', function (): void {
    FaceVerificationSetting::query()->update(['enabled' => false]);
    [, $token] = fvDevice($this->health, ['face_check']);

    $this->withToken($token)->postJson(route('api.attendance.face.challenge'))->assertStatus(503)->assertJsonPath('reason', 'face_unavailable');
});

// ── The engine client ───────────────────────────────────────────────────────

test('the HTTP engine client sends the key, reads the readings and fails closed', function (): void {
    $engine = new HttpFaceEngine(app(Illuminate\Http\Client\Factory::class), 'http://face.internal:8090', str_repeat('e', 40), 5);

    Http::fake(['face.internal:8090/v1/analyze' => Http::response(['version' => '1.0.0', 'feature_model' => 'sface-2021dec', 'readings' => [
        ['faces' => 1, 'yaw' => 0.01, 'feature' => array_fill(0, 128, 0.0883883), 'problems' => [], 'fingerprint' => 'abc'],
        ['error' => 'image_unreadable'],
    ]])]);
    $readings = $engine->analyze(['one', 'two']);
    expect($readings)->toHaveCount(2)->and($readings[0]->feature)->toHaveCount(128)->and($readings[1]->error)->toBe('image_unreadable');
    Http::assertSent(fn ($request) => $request->hasHeader('X-Face-Engine-Key', str_repeat('e', 40)) && $request['images'] === [base64_encode('one'), base64_encode('two')]);

    Http::fake(['*' => Http::response(['feature_model' => 'other', 'readings' => [[]]])]);
    expect(fn () => $engine->analyze(['one']))->toThrow(FaceEngineUnavailable::class);
    Http::fake(['*' => Http::response('nope', 500)]);
    expect(fn () => $engine->analyze(['one']))->toThrow(FaceEngineUnavailable::class);
});
