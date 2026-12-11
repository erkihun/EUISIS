<?php

declare(strict_types=1);

use App\Models\Position;
use Modules\IdCards\Application\Services\IdCardRenderDataFactory;
use Modules\IdCards\Application\Services\IdCardSvgRenderer;
use Modules\IdCards\Domain\Models\IdCard;
use Modules\IdCards\Domain\Models\IdCardTemplate;

require_once __DIR__.'/IdCardFrontHelpers.php';

/*
 * Text on the printed card keeps to its own line and its own box (ADR 0074).
 * Whatever size a template asks for, two lines never share the same space, a
 * label never runs into the value beside it, and nothing is cut by the card
 * edge. The widths below are the real ones, measured from the bundled fonts
 * (Inter, Abyssinica SIL) in em — not the renderer's own estimate.
 */

/** @return list<array{x: int, y: int, size: float, text: string, attrs: string}> */
function cardTexts(string $svg): array
{
    preg_match_all('/<text x="(-?\d+)" y="(-?\d+)"([^>]*)>([^<]*)<\/text>/u', $svg, $matches, PREG_SET_ORDER);

    return array_map(static function (array $match): array {
        preg_match('/font-size="([\d.]+)"/', $match[3], $size);

        return [
            'x' => (int) $match[1], 'y' => (int) $match[2], 'size' => (float) ($size[1] ?? 0),
            'text' => html_entity_decode($match[4], ENT_QUOTES | ENT_XML1), 'attrs' => $match[3],
        ];
    }, $matches);
}

/** @return array{x: int, y: int, size: float, text: string, attrs: string} */
function cardText(string $svg, string $needle): array
{
    foreach (cardTexts($svg) as $text) {
        if (str_contains($text['text'], $needle)) {
            return $text;
        }
    }

    throw new RuntimeException('No text on the card contains "'.$needle.'".');
}

function styledCardTemplate(array $styles, string $orientation = 'landscape'): IdCardTemplate
{
    return IdCardTemplate::query()->create([
        'name' => 'Fit '.$orientation, 'code' => 'fit-'.$orientation, 'orientation' => $orientation,
        'status' => 'active', 'is_default' => true, 'text_style_config' => $styles,
    ]);
}

function renderBackSvg(IdCard $card, string $orientation = 'landscape'): string
{
    return app(IdCardSvgRenderer::class)->renderBack(app(IdCardRenderDataFactory::class)->make($card->fresh(), $orientation));
}

it('gives each header line its own height, inside the band', function (string $fontSize): void {
    styledCardTemplate(['front' => ['header' => ['color' => '#FF7700', 'font_size' => $fontSize, 'font_weight' => '700']]]);

    $lines = array_values(array_filter(cardTexts(renderFrontSvg(frontCard())), fn (array $text): bool => str_contains($text['attrs'], '#FF7700')));

    expect($lines)->toHaveCount(2);
    [$first, $second] = $lines;
    // The band is the top 16% of a 540-unit card.
    expect($second['y'] - $first['y'])->toBeGreaterThanOrEqual($first['size'])
        ->and($first['y'] - $first['size'])->toBeGreaterThanOrEqual(0)
        ->and($second['y'])->toBeLessThanOrEqual(86);
})->with(['9px', '12px', '16px']);

it('prints the card number below its label, not through it', function (): void {
    styledCardTemplate(['back' => [
        'label' => ['color' => '#22BB22', 'font_size' => '8px', 'font_weight' => '500'],
        'value' => ['color' => '#3333CC', 'font_size' => '11px', 'font_weight' => '700'],
    ]]);

    $svg = renderBackSvg(frontCard());
    $label = cardText($svg, 'Card No');
    $number = cardText($svg, 'CARD-FRONT-1');

    expect($number['y'] - $label['y'])->toBeGreaterThanOrEqual($number['size']);
});

it('gives each language of the signature caption its own line', function (): void {
    styledCardTemplate(['back' => ['label' => ['color' => '#22BB22', 'font_size' => '8px', 'font_weight' => '500']]]);

    $svg = renderBackSvg(frontCard());
    $amharic = cardText($svg, 'የባለሥልጣኑ ፊርማ');
    $english = cardText($svg, 'Authorized Signature');

    expect($english['y'] - $amharic['y'])->toBeGreaterThanOrEqual($amharic['size']);
});

it('starts a value clear of the label beside it', function (): void {
    styledCardTemplate(['front' => [
        'label' => ['color' => '#22BB22', 'font_size' => '10px', 'font_weight' => '600'],
        'value' => ['color' => '#3333CC', 'font_size' => '10px', 'font_weight' => '500'],
    ]]);

    $svg = renderFrontSvg(frontCard());

    // "Name" is 2.64 em wide in Inter, and a little more at weight 600.
    $label = cardText($svg, 'Name');
    $value = collect(cardTexts($svg))->first(fn (array $text): bool => $text['text'] === 'Front Employee' && $text['y'] === $label['y']);

    expect($value)->not->toBeNull()
        ->and($value['x'] - $label['x'])->toBeGreaterThanOrEqual((int) ceil(2.64 * 1.04 * $label['size']));
});

it('leaves a field with no value off the card instead of printing a dash', function (): void {
    $card = frontCard();
    $card->employee->forceFill(['nationality' => null, 'date_of_birth' => null])->save();

    $svg = renderFrontSvg($card);

    expect($svg)->not->toContain('>-<')
        ->and($svg)->not->toContain('ዜግነት')
        ->and($svg)->not->toContain('Date of Birth')
        // The rows that do have a value are untouched.
        ->and($svg)->toContain('ጾታ')->and($svg)->toContain('መ.ቁ / ID.No');
});

it('keeps a long position title inside a portrait card, wrapped rather than cut', function (): void {
    styledCardTemplate(['front' => ['employee_position' => ['color' => '#AA3300', 'font_size' => '12px', 'font_weight' => '600']]], 'portrait');
    $card = frontCard();
    Position::query()->where('code', 'FRONT-POS')->update([
        'title_am' => 'የሰው ሀብት ልማትና የተቋማዊ አቅም ግንባታ ዳይሬክቶሬት ዳይሬክተር',
        'title_en' => 'Human Resource Development and Institutional Capacity Building Directorate Director',
    ]);

    $svg = renderFrontSvg($card, 'portrait');
    $lines = array_values(array_filter(cardTexts($svg), fn (array $text): bool => str_contains($text['attrs'], '#AA3300')));

    // Both titles are still there in full: their last words made it onto the card.
    expect($svg)->toContain('ዳይሬክተር')->and($svg)->toContain('Director<')->and($svg)->not->toContain('…');
    foreach ($lines as $line) {
        // Never narrower than this in the bundled fonts: 0.58 em an Ethiopic
        // letter, 0.42 em a Latin one. A portrait card is 540 units wide.
        $perLetter = preg_match('/\p{Ethiopic}/u', $line['text']) === 1 ? 0.58 : 0.42;
        expect(mb_strlen($line['text']) * $perLetter * $line['size'])->toBeLessThanOrEqual(540.0);
    }
    // Lines of one title do not overlap each other.
    $ys = array_column($lines, 'y');
    sort($ys);
    foreach (array_slice($ys, 1) as $index => $y) {
        expect($y - $ys[$index])->toBeGreaterThanOrEqual((int) $lines[0]['size']);
    }
});

// A template can put a field's box against the bottom edge. A date in a narrow
// box there stacks into four lines, and the lower ones would be cut by the
// edge of the plastic: the field is raised until its last line is on the card.
it('raises a field placed too low, so that its last line stays on the card', function (string $orientation, int $height, float $x, float $width): void {
    IdCardTemplate::query()->create([
        'name' => 'Low '.$orientation, 'code' => 'low-'.$orientation, 'orientation' => $orientation,
        'status' => 'active', 'is_default' => true,
        'employee_fields' => ['name', 'idNumber', 'expiry'],
        'layout_config' => ['front' => ['field_expiry' => ['x' => $x, 'y' => 92.0, 'w' => $width, 'h' => 7.0]]],
        'text_style_config' => ['front' => [
            'label' => ['font_size' => '10px', 'font_weight' => '600'],
            'value' => ['font_size' => '10px', 'font_weight' => '500'],
        ]],
    ]);
    $card = frontCard();

    $svg = renderFrontSvg($card, $orientation);
    // Amharic label, Ethiopian date, English label, Gregorian date.
    $row = collect(app(IdCardRenderDataFactory::class)->make($card->fresh(), $orientation)->bilingualFields)->firstWhere(4, 'expiry');
    $lines = array_map(fn (int $part): int => cardText($svg, $row[$part])['y'], [0, 1, 2, 3]);

    // Raised just far enough, and whole: the four lines keep their order.
    expect($lines[3])->toBe($height - IdCardSvgRenderer::CARD_EDGE)
        ->and($lines)->toBe(collect($lines)->sort()->values()->all())
        ->and(count(array_unique($lines)))->toBe(4);
})->with([['landscape', 540, 70.0, 27.0], ['portrait', 856, 50.0, 40.0]]);

it('leaves a field that fits where its box puts it', function (): void {
    IdCardTemplate::query()->create([
        'name' => 'High', 'code' => 'high', 'orientation' => 'landscape', 'status' => 'active', 'is_default' => true,
        'employee_fields' => ['name', 'idNumber', 'expiry'],
        'layout_config' => ['front' => ['field_expiry' => ['x' => 70.0, 'y' => 50.0, 'w' => 27.0, 'h' => 7.0]]],
        'text_style_config' => ['front' => ['label' => ['font_size' => '10px'], 'value' => ['font_size' => '10px']]],
    ]);

    // The label's line sits one line (20 units at 10px) below the box's top edge.
    expect(cardText(renderFrontSvg(frontCard()), 'የሚያበቃበት ቀን')['y'])->toBe(270 + 20);
});

it('raises a low field in the preview by the rule the printed card uses', function (): void {
    $faceFields = (string) file_get_contents(resource_path('js/Components/IdCards/IdCardFaceFields.tsx'));
    $field = (string) file_get_contents(resource_path('js/Components/IdCards/IdCardBilingualField.tsx'));

    expect($field)->toContain('export function printedDepth(')
        ->and($faceFields)->toContain('printedDepth(')
        ->and($faceFields)->toContain('const CARD_EDGE = '.IdCardSvgRenderer::CARD_EDGE.';');
});

it('marks the place of a missing photo instead of leaving it blank', function (string $orientation): void {
    // frontCard() has no photo on file.
    $svg = renderFrontSvg(frontCard(), $orientation);

    expect($svg)->toContain('id="photoPlaceholder"');
})->with(['landscape', 'portrait']);
