<?php

use App\Contracts\Identity\NationalIdentityProvider;
use App\Enums\AuditEventType;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Rules\UniqueNationalId;
use App\Services\Identity\FaydaEsignetProvider;
use App\Services\Identity\FaydaKeyStore;
use App\Services\Identity\FaydaSettings;
use App\Support\Identity\NationalId;
use App\Support\Security\NationalIdHash;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Court\Domain\Models\Applicant;
use Spatie\Permission\Models\Permission;

/*
 * ADR 0058: the ground for the Fayda connection.
 */

function faydaEmployee(array $attributes = []): Employee
{
    return Employee::create([
        'employee_number' => 'FAY-'.Str::random(8), 'first_name' => 'Abebe', 'last_name' => 'Kebede',
        'full_name' => 'Abebe Kebede', 'email' => Str::random(8).'@example.test', 'date_of_birth' => '1990-02-03',
        'gender' => 'male', 'employment_type' => 'permanent', 'status' => 'active', ...$attributes,
    ]);
}

/** @return array{private: string, jwk: array<string, string>} */
function faydaRsaKey(string $kid): array
{
    $pem = FaydaKeyStore::newPrivateKey();
    $details = openssl_pkey_get_details(openssl_pkey_get_private($pem));
    $b64 = fn (string $bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

    return ['private' => $pem, 'jwk' => ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => $kid, 'n' => $b64($details['rsa']['n']), 'e' => $b64($details['rsa']['e'])]];
}

/** Switch the connection on against a fake Fayda; returns Fayda's signing key. */
function fakeFayda(): array
{
    $fayda = faydaRsaKey('fayda-1');
    $relyingParty = faydaRsaKey('rp-1');
    $path = storage_path('framework/testing/fayda-rp-'.Str::random(6).'.pem');
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $relyingParty['private']);

    config([
        'fayda.enabled' => true,
        'fayda.client_id' => 'agelgay-client',
        'fayda.redirect_uri' => route('identity.fayda.callback'),
        'fayda.issuer' => 'https://fayda.test',
        'fayda.authorization_endpoint' => 'https://fayda.test/authorize',
        'fayda.token_endpoint' => 'https://fayda.test/token',
        'fayda.userinfo_endpoint' => 'https://fayda.test/userinfo',
        'fayda.jwks_uri' => 'https://fayda.test/jwks',
        'fayda.private_key_path' => $path,
        'fayda.key_id' => 'rp-1',
    ]);

    return $fayda;
}

function faydaAnswer(array $fayda, string $nonce, array $userinfo, string $sub = 'psut-123'): void
{
    $now = time();
    $idToken = JWT::encode(['iss' => 'https://fayda.test', 'aud' => 'agelgay-client', 'sub' => $sub, 'nonce' => $nonce, 'acr' => 'mosip:idp:acr:generated-code', 'iat' => $now, 'exp' => $now + 300], $fayda['private'], 'RS256', 'fayda-1');
    $userinfoJwt = JWT::encode(['sub' => $sub, ...$userinfo], $fayda['private'], 'RS256', 'fayda-1');

    Http::fake([
        'fayda.test/jwks' => Http::response(['keys' => [$fayda['jwk']]]),
        'fayda.test/token' => Http::response(['access_token' => 'at', 'id_token' => $idToken, 'token_type' => 'Bearer']),
        'fayda.test/userinfo' => Http::response($userinfoJwt, 200, ['Content-Type' => 'application/jwt']),
    ]);
}

test('a 12-digit FIN and a 16-digit FAN are national IDs, nothing else is', function () {
    expect(NationalId::type('1234 5678 9012'))->toBe('fin')
        ->and(NationalId::type('1234-5678-9012-3456'))->toBe('fan')
        ->and(NationalId::type('12345678901234'))->toBeNull()
        ->and(NationalId::type('1234567890ab'))->toBeNull()
        ->and(NationalId::normalize(' 1234 5678 9012 '))->toBe('123456789012')
        ->and(NationalId::hash('1234 5678 9012'))->toBe(NationalIdHash::of('123456789012'));

    expect(Validator::make(['n' => '123456789012'], ['n' => NationalId::rules()])->passes())->toBeTrue()
        ->and(Validator::make(['n' => '12345'], ['n' => NationalId::rules()])->passes())->toBeFalse();
});

test('the employee record keeps the number type and copies the number to the linked account', function () {
    $employee = faydaEmployee(['national_id' => '1234 5678 9012']);
    $user = User::factory()->create(['email' => $employee->email]);
    expect($user->fresh()->employee_id)->toBe($employee->id);

    $employee->refresh()->update(['national_id' => '1234567890123456']);

    expect($employee->fresh()->national_id_type)->toBe('fan')
        ->and($user->fresh()->national_id)->toBe('1234567890123456')
        ->and($user->fresh()->national_id_hash)->toBe(NationalIdHash::of('1234567890123456'));
});

test('changing the number clears an earlier verification', function () {
    $employee = faydaEmployee(['national_id' => '123456789012']);
    $employee->forceFill(['national_id_verified_at' => now(), 'national_id_verified_method' => 'manual'])->save();

    $employee->update(['national_id' => '123456789012']);
    expect($employee->fresh()->national_id_verified_at)->not->toBeNull();

    $employee->update(['national_id' => '210987654321']);
    expect($employee->fresh()->national_id_verified_at)->toBeNull()
        ->and($employee->fresh()->national_id_verified_method)->toBeNull();
});

test('court national IDs are stored encrypted and checked for uniqueness on the hash', function () {
    $applicant = Applicant::create([
        'first_name' => 'Abel', 'last_name' => 'Teka', 'email' => 'abel@example.com', 'phone' => '0911000000',
        'national_id_number' => '1234 5678 9012 3456', 'password' => Hash::make('password'), 'is_active' => true, 'is_lawyer' => false,
    ]);

    $raw = DB::table('court_applicants')->where('id', $applicant->id)->value('national_id_number');
    expect($raw)->not->toContain('1234567890123456')
        ->and($applicant->fresh()->national_id_number)->toBe('1234 5678 9012 3456')
        ->and(Applicant::query()->where('national_id_hash', NationalId::hash('1234567890123456'))->exists())->toBeTrue()
        ->and($applicant->fresh()->toArray())->not->toHaveKey('national_id_hash');

    $rule = ['n' => [new UniqueNationalId('court_applicants')]];
    expect(Validator::make(['n' => '1234-5678-9012-3456'], $rule)->fails())->toBeTrue()
        ->and(Validator::make(['n' => '1234567890123456'], ['n' => [new UniqueNationalId('court_applicants', ignoreId: $applicant->id)]])->passes())->toBeTrue();
});

test('while the connection is off the Fayda routes answer 404 and My Profile shows no button', function () {
    config(['fayda.enabled' => false]);
    $employee = faydaEmployee();
    $user = User::factory()->create(['email' => $employee->email, 'status' => 'active']);

    $this->actingAs($user)->get(route('identity.fayda.start'))->assertNotFound();
    $this->actingAs($user)->get(route('identity.fayda.callback', ['code' => 'x', 'state' => 'y']))->assertNotFound();
});

test('an employee confirms their identity with Fayda and differing details are reported, not written', function () {
    $fayda = fakeFayda();
    $employee = faydaEmployee();
    $user = User::factory()->create(['email' => $employee->email, 'status' => 'active']);

    $start = $this->actingAs($user)->get(route('identity.fayda.start'));
    $start->assertRedirect();
    parse_str((string) parse_url($start->headers->get('Location'), PHP_URL_QUERY), $query);
    $pending = session('fayda.pending');

    expect($query['client_id'])->toBe('agelgay-client')
        ->and($query['code_challenge'])->toBe(FaydaEsignetProvider::challenge($pending['verifier']))
        ->and($query['code_challenge_method'])->toBe('S256')
        ->and(json_decode($query['claims'], true)['userinfo'])->toHaveKey('individual_id');

    faydaAnswer($fayda, $pending['nonce'], ['name' => 'Abebe Kebede Alemu', 'birthdate' => '1990/02/03', 'gender' => 'Male', 'individual_id' => '123456789012']);

    $this->actingAs($user)->get(route('identity.fayda.callback', ['code' => 'auth-code', 'state' => $pending['state']]))
        ->assertRedirect()
        ->assertSessionHas('warning');

    $employee->refresh();
    expect($employee->national_id_verified_at)->not->toBeNull()
        ->and($employee->national_id_verified_method)->toBe('fayda_otp')
        ->and($employee->national_id_verified_by)->toBe($user->id)
        ->and($employee->fayda_sub)->toBe('psut-123')
        ->and($employee->fayda_sub_hash)->toBe(NationalIdHash::of('psut-123'))
        // Filled because the record had none; the name is reported, not changed.
        ->and($employee->national_id)->toBe('123456789012')
        ->and($employee->full_name)->toBe('Abebe Kebede')
        ->and(AuditLog::query()->where('event_type', AuditEventType::NationalIdVerified->value)->exists())->toBeTrue();

    Http::assertSent(fn ($request) => $request->url() === 'https://fayda.test/token'
        && $request['client_assertion_type'] === 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer'
        && $request['code_verifier'] === $pending['verifier']);
});

test('a Fayda identity already linked to another employee is refused', function () {
    $fayda = fakeFayda();
    faydaEmployee()->forceFill(['fayda_sub' => 'psut-123', 'fayda_sub_hash' => NationalIdHash::of('psut-123')])->save();
    $employee = faydaEmployee();
    $user = User::factory()->create(['email' => $employee->email, 'status' => 'active']);

    $this->actingAs($user)->get(route('identity.fayda.start'));
    $pending = session('fayda.pending');
    faydaAnswer($fayda, $pending['nonce'], ['name' => 'Abebe Kebede']);

    $this->actingAs($user)->get(route('identity.fayda.callback', ['code' => 'c', 'state' => $pending['state']]))
        ->assertSessionHas('error', __('employee-portal.fayda.failed_subject_linked_to_another_employee'));

    expect($employee->fresh()->national_id_verified_at)->toBeNull();
});

test('an answer with the wrong nonce or a forged signature is refused', function () {
    $fayda = fakeFayda();
    $employee = faydaEmployee();
    $user = User::factory()->create(['email' => $employee->email, 'status' => 'active']);

    $this->actingAs($user)->get(route('identity.fayda.start'));
    $pending = session('fayda.pending');
    faydaAnswer($fayda, 'another-nonce', ['name' => 'Abebe Kebede']);
    $this->actingAs($user)->get(route('identity.fayda.callback', ['code' => 'c', 'state' => $pending['state']]))->assertSessionHas('error');

    $this->actingAs($user)->get(route('identity.fayda.start'));
    $pending = session('fayda.pending');
    $forger = faydaRsaKey('fayda-1');
    faydaAnswer(['private' => $forger['private'], 'jwk' => $fayda['jwk']], $pending['nonce'], ['name' => 'Abebe Kebede']);
    $this->actingAs($user)->get(route('identity.fayda.callback', ['code' => 'c', 'state' => $pending['state']]))->assertSessionHas('error');

    $this->actingAs($user)->get(route('identity.fayda.callback', ['code' => 'c', 'state' => 'wrong']))->assertSessionHas('error');

    expect($employee->fresh()->national_id_verified_at)->toBeNull();
});

function faydaSettingsAdmin(): User
{
    $admin = User::factory()->create(['status' => 'active']);
    foreach (['system-settings.view', 'system-settings.manageFayda'] as $permission) {
        Permission::findOrCreate($permission, 'web');
        $admin->givePermissionTo($permission);
    }

    return $admin;
}

test('the Fayda tab saves the connection, and saved values win over the server settings', function () {
    $fayda = fakeFayda();
    config(['fayda.enabled' => false, 'fayda.client_id' => 'from-env']);
    $admin = faydaSettingsAdmin();
    $keyPath = config('fayda.private_key_path');

    $this->actingAs($admin)->get(route('system-settings.index', ['tab' => 'fayda']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('settingGroups.fayda.fields')
            ->where('can.manageFayda', true)
            ->where('faydaInEffect.enabled', false)
            ->where('faydaInEffect.callback_url', route('identity.fayda.callback'))
            ->where('faydaInEffect.public_jwk.kid', 'rp-1'));

    $this->actingAs($admin)->patch(route('system-settings.fayda.update'), [
        'fayda_enabled' => true,
        'fayda_client_id' => 'from-settings',
        'fayda_claims' => 'name, birthdate',
    ])->assertSessionHasNoErrors();

    $settings = app(FaydaSettings::class);
    expect($settings->enabled())->toBeTrue()
        ->and($settings->string('client_id'))->toBe('from-settings')
        ->and($settings->list('claims'))->toBe(['name', 'birthdate'])
        ->and(app(NationalIdentityProvider::class)->authorizationUrl('s', 'n', str_repeat('v', 43)))->toContain('client_id=from-settings');

    $this->actingAs($admin)->patch(route('system-settings.fayda.update'), ['fayda_claims' => 'name; DROP'])
        ->assertSessionHasErrors('fayda_claims');

    expect($keyPath)->toBeFile();
});

test('the Fayda tab creates the signing key and runs the connection check', function () {
    $fayda = fakeFayda();
    config(['fayda.private_key_path' => storage_path('framework/testing/fayda-new-'.Str::random(6).'.pem'), 'fayda.key_id' => null]);
    Http::fake(['fayda.test/jwks' => Http::response(['keys' => [$fayda['jwk']]])]);
    $admin = faydaSettingsAdmin();

    $this->actingAs($admin)->post(route('system-settings.fayda.key'))->assertRedirect();
    $jwk = app(FaydaKeyStore::class)->publicJwk();
    expect($jwk)->not->toBeNull()->and($jwk['kty'])->toBe('RSA')->and($jwk)->not->toHaveKey('d');

    $this->actingAs($admin)->post(route('system-settings.fayda.check'))
        ->assertSessionHas('faydaCheck', fn (array $rows) => collect($rows)->every(fn ($row) => $row['ok']));

    $outsider = User::factory()->create(['status' => 'active']);
    $this->actingAs($outsider)->post(route('system-settings.fayda.key'))->assertForbidden();
    $this->actingAs($outsider)->patch(route('system-settings.fayda.update'), ['fayda_enabled' => true])->assertForbidden();
});
