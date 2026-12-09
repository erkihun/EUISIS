<?php

declare(strict_types=1);

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;
use Illuminate\Support\Str;
use Modules\Feedback\Application\Services\OrganizationFeedbackQrService;
use Modules\Feedback\Domain\Models\OrganizationFeedbackQrCode;
use Modules\Feedback\Domain\Models\PublicCaseHandlingUnit;
use Modules\Feedback\Domain\Models\PublicCaseHandlingUnitMember;
use Tests\Support\PublicFeedbackScenario;

/*
 * `public-feedback:doctor` is what an operator runs on a server where
 * "citizens cannot submit feedback": it names the switch, record or service
 * that is missing instead of leaving them to guess.
 */

it('reports a healthy module after migrations with an active institution QR code', function (): void {
    $target = PublicFeedbackScenario::employeeTarget('DOC');
    $admin = User::factory()->create();
    app(OrganizationFeedbackQrService::class)->ensureActive($target->organization, $admin);

    // One expected substring per printed line: the console test helper matches each write once.
    $this->artisan('public-feedback:doctor')
        ->expectsOutputToContain('none pending')
        ->expectsOutputToContain('Code rule for public complaints is active')
        ->expectsOutputToContain('Active institution QR codes')
        ->expectsOutputToContain('0 failed')
        ->assertSuccessful();
});

it('warns when nobody is set to receive a complaint and when a handling body has no member who can sign in', function (): void {
    $target = PublicFeedbackScenario::employeeTarget('DOCH');

    $this->artisan('public-feedback:doctor')
        ->expectsOutputToContain('every Complaint arrives UNROUTED')
        ->assertSuccessful();

    $unit = PublicCaseHandlingUnit::query()->create([
        'organization_id' => $target->organization->getKey(), 'case_type' => 'complaint', 'kind' => 'committee',
        'stage' => 'first_instance', 'name_en' => 'Complaint committee', 'status' => 'active',
    ]);
    PublicCaseHandlingUnitMember::query()->create([
        'handling_unit_id' => $unit->getKey(), 'employee_id' => $target->employee->getKey(), 'responsibility' => 'head',
        'effective_from' => now()->subDay()->toDateString(), 'status' => 'active',
        'signature_path' => 'employee-signatures/doctor-test.png', 'signature_sha256' => str_repeat('0', 64), 'signature_recorded_at' => now(),
    ]);

    $this->artisan('public-feedback:doctor')
        ->expectsOutputToContain('nobody in the handling body can sign in')
        ->assertSuccessful();

    User::factory()->create(['employee_id' => $target->employee->getKey(), 'status' => 'active']);

    $this->artisan('public-feedback:doctor')
        ->expectsOutputToContain('1 active body(ies), 1 serving member(s), 1 with an active user account')
        ->assertSuccessful();
});

it('fails when the public form is switched off and warns when no QR code exists', function (): void {
    OrganizationFeedbackQrCode::query()->delete();
    config(['session.secure' => true, 'app.url' => 'http://feedback.example.test']);
    SystemSetting::query()->updateOrCreate(
        ['group' => SystemSettingsRegistry::GROUP_SERVICE_FEEDBACK, 'key' => 'enabled'],
        ['id' => (string) Str::uuid7(), 'value' => '0', 'type' => 'boolean', 'label_en' => 'Enabled', 'is_public' => false, 'is_system' => true],
    );
    app(SystemSettingsService::class)->clearCache();

    $this->artisan('public-feedback:doctor')
        ->expectsOutputToContain('Switched off')
        ->expectsOutputToContain('generate one from an institution')
        ->expectsOutputToContain('SESSION_SECURE_COOKIE=true but APP_URL is not https')
        ->assertFailed();
});
