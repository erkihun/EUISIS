<?php

declare(strict_types=1);

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SystemSettings\SystemSettingsRegistry;
use App\Services\SystemSettings\SystemSettingsService;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\IdCards\Application\Services\IdCardLayoutSettingsService;
use Spatie\Permission\Models\Permission;

/**
 * Card design moved to ID card templates. These settings stay in the database
 * as the fallback for templates that override nothing, but must not appear in
 * System Settings where they would compete with the template editor.
 */
const TEMPLATE_MANAGED = [
    'template', 'front_bg_from', 'front_bg_to', 'front_text_primary', 'front_text_secondary',
    'front_name_font_size', 'front_label_font_size', 'back_bg_from', 'back_bg_to',
    'back_text_color', 'card_padding',
];

function settingsAdmin(array $extra = []): User
{
    foreach (['system-settings.view', 'system-settings.manageIdCards', 'id_card_templates.view', ...$extra] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    $admin = User::factory()->create();
    $admin->givePermissionTo(['system-settings.view', 'system-settings.manageIdCards', 'id_card_templates.view', ...$extra]);

    return $admin;
}

function idCardFieldKeys(Assert $page): array
{
    return array_column($page->toArray()['props']['fields'] ?? [], 'key');
}

it('hides every template-managed design control from id card settings', function (): void {
    $this->actingAs(settingsAdmin())->get(route('id-cards.settings'))->assertOk()
        ->assertInertia(function (Assert $page): void {
            $keys = idCardFieldKeys($page);

            foreach (TEMPLATE_MANAGED as $removed) {
                expect($keys)->not->toContain($removed);
            }
        });
});

it('keeps the system-wide id card settings on the page', function (): void {
    $this->actingAs(settingsAdmin())->get(route('id-cards.settings'))->assertOk()
        ->assertInertia(function (Assert $page): void {
            $keys = idCardFieldKeys($page);

            foreach (['back_notice_en', 'back_notice_am', 'qr_size', 'show_qr', 'show_photo'] as $kept) {
                expect($keys)->toContain($kept);
            }
            expect($keys)->not->toBeEmpty();
        });
});

it('offers the manage templates link to users who may view templates', function (): void {
    $this->actingAs(settingsAdmin())->get(route('id-cards.settings'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.viewTemplates', true));
});

it('withholds the manage templates link without template permission', function (): void {
    foreach (['system-settings.view', 'system-settings.manageIdCards'] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    $user = User::factory()->create();
    $user->givePermissionTo(['system-settings.view', 'system-settings.manageIdCards']);

    $this->actingAs($user)->get(route('id-cards.settings'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.viewTemplates', false));
});

it('denies id card settings updates without permission', function (): void {
    Permission::findOrCreate('system-settings.view', 'web');
    $user = User::factory()->create();
    $user->givePermissionTo('system-settings.view');

    $this->actingAs($user)
        ->patch(route('id-cards.settings.update'), ['back_notice_en' => 'Nope'])
        ->assertForbidden();
});

it('ignores retired colour settings so a card cannot inherit stale values', function (): void {
    // These keys are no longer editable anywhere, so whatever an install left
    // behind must not reach the card. Colour belongs to the template now.
    foreach (['front_bg_from' => '#28292A', 'front_bg_to' => '#131416', 'back_bg_from' => '#88AFFB'] as $key => $value) {
        SystemSetting::query()->updateOrCreate(
            ['group' => 'id_cards', 'key' => $key],
            ['value' => $value, 'type' => 'color'],
        );
    }

    $layout = app(IdCardLayoutSettingsService::class)->get();

    expect($layout->frontBgFrom)->not->toBe('#28292A')
        ->and($layout->frontBgTo)->not->toBe('#131416')
        ->and($layout->backBgFrom)->not->toBe('#88AFFB')
        // Falls back to the neutral card surface instead.
        ->and($layout->frontBgFrom)->toBe('#FFFFFF')
        ->and($layout->frontTextPrimary)->toBe('#0F172A');
});

it('saves the remaining settings without the removed design fields', function (): void {
    $payload = [];
    foreach (SystemSettingsRegistry::group('id_cards') as $key => $definition) {
        if ($definition['template_managed'] ?? false) {
            continue;
        }
        $payload[$key] = $definition['type'] === 'boolean' ? true : ($definition['default'] ?? 'x');
    }

    $this->actingAs(settingsAdmin())
        ->patch(route('id-cards.settings.update'), $payload)
        ->assertSessionHasNoErrors();
});

it('sends the old System Settings tab to the ID card settings page', function (): void {
    $this->actingAs(settingsAdmin())->get(route('system-settings.index', ['tab' => 'id_cards']))
        ->assertRedirect(route('id-cards.settings'));
});

it('no longer lists id card settings in System Settings', function (): void {
    $this->actingAs(settingsAdmin())->get(route('system-settings.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->missing('settingGroups.id_cards'));
});

it('shows the page read-only to someone who may view settings but not manage id cards', function (): void {
    Permission::findOrCreate('system-settings.view', 'web');
    $user = User::factory()->create();
    $user->givePermissionTo('system-settings.view');

    $this->actingAs($user)->get(route('id-cards.settings'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('IdCards/Settings')->where('can.manage', false));
});

it('refuses the page to someone with neither permission', function (): void {
    $this->actingAs(User::factory()->create())->get(route('id-cards.settings'))->assertForbidden();
});

it('keeps the city and bureau names in General settings, not on the id card page', function (): void {
    $this->actingAs(settingsAdmin())->get(route('id-cards.settings'))->assertOk()
        ->assertInertia(function (Assert $page): void {
            expect(idCardFieldKeys($page))->not->toContain('city_name_en')->not->toContain('bureau_name_am');
        });

    expect(array_keys(SystemSettingsRegistry::group(SystemSettingsRegistry::GROUP_GENERAL)))
        ->toContain('city_name_en', 'city_name_am', 'bureau_name_en', 'bureau_name_am');
});

it('moves saved city and bureau names to General and keeps the values', function (): void {
    SystemSetting::query()->whereIn('key', ['city_name_en', 'bureau_name_am'])->delete();
    SystemSetting::query()->create(['group' => 'id_cards', 'key' => 'city_name_en', 'value' => 'Saved City', 'type' => 'string']);
    SystemSetting::query()->create(['group' => 'id_cards', 'key' => 'bureau_name_am', 'value' => 'የተቀመጠ ቢሮ', 'type' => 'string']);
    // A value already saved in its new place wins; the old row goes.
    SystemSetting::query()->where('key', 'city_name_am')->delete();
    SystemSetting::query()->create(['group' => 'general', 'key' => 'city_name_am', 'value' => 'አዲስ ቦታ', 'type' => 'string']);
    SystemSetting::query()->create(['group' => 'id_cards', 'key' => 'city_name_am', 'value' => 'አሮጌ ቦታ', 'type' => 'string']);

    (require database_path('migrations/2026_12_06_200000_move_card_header_names_to_general_settings.php'))->up();
    app(SystemSettingsService::class)->clearCache();

    expect(SystemSetting::query()->where('group', 'id_cards')->whereIn('key', ['city_name_en', 'city_name_am', 'bureau_name_am'])->exists())->toBeFalse()
        ->and(SystemSetting::query()->where('group', 'general')->where('key', 'city_name_en')->value('value'))->toBe('Saved City')
        ->and(SystemSetting::query()->where('group', 'general')->where('key', 'city_name_am')->value('value'))->toBe('አዲስ ቦታ')
        ->and(app(IdCardLayoutSettingsService::class)->get()->cityNameEn)->toBe('Saved City')
        ->and(app(IdCardLayoutSettingsService::class)->get()->bureauNameAm)->toBe('የተቀመጠ ቢሮ');
});
