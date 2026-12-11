<?php

declare(strict_types=1);

use App\Models\User;
use Modules\IdCards\Application\Services\IdCardLayoutElement;
use Modules\IdCards\Application\Services\IdCardRenderDataFactory;
use Modules\IdCards\Application\Services\IdCardSvgRenderer;
use Modules\IdCards\Application\Services\IdCardTemplateService;
use Modules\IdCards\Domain\Models\IdCard;
use Modules\IdCards\Domain\Models\IdCardTemplate;
use Spatie\Permission\Models\Permission;

require_once __DIR__.'/IdCardFrontHelpers.php';

/*
 * What the card face carries about its holder (ADR 0074).
 *
 * A card is shown to strangers and gets lost, so it prints what identifies
 * the holder as an employee and nothing that reaches them at home: no phone
 * number, email or address of the holder, on any template. It does print the
 * date it is valid until, so a card can be read without a scanner.
 */

beforeEach(function (): void {
    $abilities = ['view', 'create', 'update', 'delete', 'set_default'];
    foreach ($abilities as $ability) {
        Permission::findOrCreate('id_card_templates.'.$ability, 'web');
    }
    $admin = User::factory()->create();
    $admin->givePermissionTo(array_map(fn (string $ability): string => 'id_card_templates.'.$ability, $abilities));
    $this->actingAs($admin);
});

function bothFaces(IdCard $card, string $orientation = 'landscape'): string
{
    $data = app(IdCardRenderDataFactory::class)->make($card->fresh(), $orientation);

    return app(IdCardSvgRenderer::class)->renderFront($data).app(IdCardSvgRenderer::class)->renderBack($data);
}

function faceTemplate(array $overrides = []): IdCardTemplate
{
    return IdCardTemplate::query()->create(array_replace([
        'name' => 'Face data', 'code' => 'face-data', 'orientation' => 'landscape',
        'status' => 'active', 'is_default' => true,
    ], $overrides));
}

it('prints no phone number of the holder on the card', function (string $orientation): void {
    $svg = bothFaces(frontCard(), $orientation);

    expect($svg)->not->toContain('+251911223344')
        ->and($svg)->not->toContain('Phone No.')
        ->and($svg)->not->toContain('ስ.ቁ');
})->with(['landscape', 'portrait']);

it('prints no phone, email or address even for a template that still lists them', function (string $orientation): void {
    $card = frontCard();
    $card->employee->forceFill(['email' => 'holder@example.test', 'address' => 'Bole, Woreda 03'])->save();
    // Stored before the rule, so written past the request that now refuses it.
    faceTemplate(['orientation' => $orientation, 'employee_fields' => ['name', 'phone', 'email', 'address', 'idNumber']]);

    $data = app(IdCardRenderDataFactory::class)->make($card->fresh(), $orientation);
    $svg = bothFaces($card, $orientation);

    expect(array_column($data->bilingualFields, 4))->toBe(['name', 'idNumber'])
        ->and($svg)->not->toContain('+251911223344')
        ->and($svg)->not->toContain('holder@example.test')
        ->and($svg)->not->toContain('Bole, Woreda 03');
})->with(['landscape', 'portrait']);

it('refuses a template that asks for the holder\'s contact details', function (string $field): void {
    $this->post(route('id-card-templates.store'), [
        'name' => 'Asks too much', 'code' => 'asks-too-much',
        'orientation' => 'landscape', 'width_mm' => 85.6, 'height_mm' => 54,
        'status' => 'active', 'is_default' => true,
        'employee_fields' => ['name', $field],
    ])->assertSessionHasErrors('employee_fields.1');

    expect(IdCardTemplate::query()->count())->toBe(0);
})->with(['phone', 'email', 'address']);

it('still prints who to call in an emergency on the back', function (): void {
    $card = frontCard();
    $card->employee->forceFill(['emergency_contact_name' => 'Almaz Bekele', 'emergency_contact_phone' => '+251911999888'])->save();

    expect(bothFaces($card))->toContain('Almaz Bekele')->toContain('+251911999888');
});

it('prints the date the card is valid until, in both calendars', function (): void {
    $card = frontCard();
    $data = app(IdCardRenderDataFactory::class)->make($card->fresh());
    $row = collect($data->bilingualFields)->firstWhere(4, 'expiry');
    $svg = app(IdCardSvgRenderer::class)->renderFront($data);

    expect($row)->not->toBeNull()
        ->and($row[0])->toBe('የሚያበቃበት ቀን')
        ->and($row[2])->toBe('Valid Until')
        ->and($row[3])->toBe($card->expires_at->format('d M Y'))
        // The Amharic row carries the Ethiopian calendar date, not a copy of the Gregorian one.
        ->and($row[1])->not->toBe($row[3])
        ->and($svg)->toContain('Valid Until')
        ->and($svg)->toContain('የሚያበቃበት ቀን')
        ->and($svg)->toContain($row[1])
        ->and($svg)->toContain($row[3]);
});

it('lets a template leave the valid-until date out or move it to the back', function (): void {
    $card = frontCard();
    $template = faceTemplate(['employee_fields' => ['name', 'idNumber']]);
    expect(bothFaces($card))->not->toContain('Valid Until');

    $template->update(['employee_fields' => ['name', 'expiry'], 'layout_config' => ['faces' => ['expiry' => 'back']]]);
    $data = app(IdCardRenderDataFactory::class)->make($card->fresh());

    expect(app(IdCardSvgRenderer::class)->renderFront($data))->not->toContain('Valid Until')
        ->and(app(IdCardSvgRenderer::class)->renderBack($data))->toContain('Valid Until');
});

it('gives the valid-until date the place the phone number had on the built-in layout', function (): void {
    $box = app(IdCardTemplateService::class)->box(null, 'front', 'field_expiry')->toArray();

    // Second column, third row: beside the employment row, under nationality.
    expect($box)->toBe(['x' => 64.75, 'y' => 42.0, 'w' => 35.25, 'h' => 10.0])
        ->and(IdCardLayoutElement::FRONT_FIELDS)->toContain('expiry')
        ->and(IdCardLayoutElement::FRONT_FIELDS)->not->toContain('phone')
        ->and(IdCardLayoutElement::FRONT_FIELDS)->not->toContain('email')
        ->and(IdCardLayoutElement::FRONT_FIELDS)->not->toContain('address');
});

it('accepts the valid-until date in a saved template', function (): void {
    $this->post(route('id-card-templates.store'), [
        'name' => 'With expiry', 'code' => 'with-expiry',
        'orientation' => 'landscape', 'width_mm' => 85.6, 'height_mm' => 54,
        'status' => 'active', 'is_default' => true,
        'employee_fields' => ['name', 'expiry', 'idNumber'],
        'layout_config' => ['front' => ['field_expiry' => ['x' => 10, 'y' => 60, 'w' => 40, 'h' => 10]]],
    ])->assertSessionHasNoErrors();

    expect(IdCardTemplate::query()->sole()->employee_fields)->toBe(['name', 'expiry', 'idNumber']);
});

it('moves the valid-until date into the phone\'s place in templates saved before the rule', function (): void {
    $template = faceTemplate([
        'employee_fields' => ['name', 'phone', 'email', 'idNumber', 'address'],
        'layout_config' => [
            'front' => ['field_phone' => ['x' => 50.0, 'y' => 60.0, 'w' => 40.0, 'h' => 10.0], 'field_email' => ['x' => 1.0, 'y' => 2.0, 'w' => 30.0, 'h' => 10.0]],
            'faces' => ['phone' => 'back', 'email' => 'back', 'name' => 'front'],
        ],
    ]);
    $untouched = faceTemplate(['code' => 'face-data-plain', 'is_default' => false, 'employee_fields' => null, 'layout_config' => null]);

    (require database_path('migrations/2026_12_10_110000_take_contact_details_off_id_card_templates.php'))->up();

    $template->refresh();
    expect($template->employee_fields)->toBe(['name', 'expiry', 'idNumber'])
        ->and(array_map('floatval', $template->layout_config['front']['field_expiry']))->toEqual(['x' => 50.0, 'y' => 60.0, 'w' => 40.0, 'h' => 10.0])
        ->and($template->layout_config['front'])->not->toHaveKey('field_phone')
        ->and($template->layout_config['front'])->not->toHaveKey('field_email')
        ->and($template->layout_config['faces'])->toEqual(['expiry' => 'back', 'name' => 'front'])
        // A template with no list of its own already prints the built-in rows.
        ->and($untouched->refresh()->employee_fields)->toBeNull();
});

// The date goes where the designer had made room for the phone. A template
// that printed no phone has no such room: a date dropped onto it could land
// on the photo, so its designer adds the field from the editor instead.
it('does not add the valid-until date to a template that printed no phone', function (string $orientation): void {
    $template = faceTemplate([
        'orientation' => $orientation,
        'employee_fields' => ['name', 'idNumber', 'email'],
        'layout_config' => ['front' => [
            'photo' => ['x' => 24.0, 'y' => 30.5, 'w' => 49.0, 'h' => 38.0],
            'field_phone' => ['x' => 4.0, 'y' => 52.0, 'w' => 92.0, 'h' => 7.0],
        ]],
    ]);

    (require database_path('migrations/2026_12_10_110000_take_contact_details_off_id_card_templates.php'))->up();

    $template->refresh();
    expect($template->employee_fields)->toBe(['name', 'idNumber'])
        ->and($template->layout_config['front'])->toHaveKey('photo')
        ->and($template->layout_config['front'])->not->toHaveKey('field_phone')
        ->and($template->layout_config['front'])->not->toHaveKey('field_expiry');
})->with(['landscape', 'portrait']);

it('keeps the phone\'s place for the date in a template that prints the built-in rows', function (): void {
    $template = faceTemplate([
        'employee_fields' => null,
        'layout_config' => ['front' => ['field_phone' => ['x' => 50.0, 'y' => 60.0, 'w' => 40.0, 'h' => 10.0]]],
    ]);

    (require database_path('migrations/2026_12_10_110000_take_contact_details_off_id_card_templates.php'))->up();

    $template->refresh();
    expect($template->employee_fields)->toBeNull()
        ->and(array_map('floatval', $template->layout_config['front']['field_expiry']))->toEqual(['x' => 50.0, 'y' => 60.0, 'w' => 40.0, 'h' => 10.0])
        ->and($template->layout_config['front'])->not->toHaveKey('field_phone');
});
