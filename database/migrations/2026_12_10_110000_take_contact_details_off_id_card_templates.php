<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ADR 0074: a card no longer prints its holder's phone number, email or
 * address, and prints the date it is valid until.
 *
 * Templates saved before the rule may list the three removed fields and hold
 * boxes for them. Each such template gets the valid-until date in the place
 * its phone number had — same box, same face, same position in the print
 * order — so the face stays as full as its designer left it. A template that
 * printed no phone has made no room for the date, and a date dropped onto it
 * could land on the photo: it is not given one, and its designer adds the
 * field from the editor. A template with no list of its own prints the
 * built-in rows, which include the date, so it keeps the phone's box for it.
 * The removed fields and their boxes are dropped.
 *
 * Cards already printed are not touched: they show what they showed.
 */
return new class extends Migration
{
    private const REMOVED = ['phone', 'email', 'address'];

    public function up(): void
    {
        foreach (DB::table('id_card_templates')->get(['id', 'employee_fields', 'layout_config']) as $template) {
            $fields = $this->decode($template->employee_fields);
            $layout = $this->decode($template->layout_config);
            $changes = [];

            // The date takes the phone's place only where a phone was printed.
            $printedPhone = ! is_array($fields) || in_array('phone', $fields, true);
            if (is_array($fields)) {
                $changes['employee_fields'] = json_encode($this->fields($fields));
            }
            if (is_array($layout)) {
                $changes['layout_config'] = json_encode($this->layout($layout, $printedPhone));
            }
            if ($changes !== []) {
                DB::table('id_card_templates')->where('id', $template->id)->update($changes);
            }
        }
    }

    /** The removed fields are not put back: what a template printed is not a record worth keeping. */
    public function down(): void {}

    /**
     * @param  array<int, mixed>  $fields
     * @return list<string>
     */
    private function fields(array $fields): array
    {
        $hadExpiry = in_array('expiry', $fields, true);
        $result = [];
        foreach ($fields as $field) {
            if ($field === 'phone' && ! $hadExpiry) {
                $result[] = 'expiry';
                $hadExpiry = true;
            } elseif (is_string($field) && ! in_array($field, self::REMOVED, true)) {
                $result[] = $field;
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * @param  array<string, mixed>  $layout
     * @return array<string, mixed>
     */
    private function layout(array $layout, bool $printedPhone): array
    {
        foreach (['front', 'back'] as $side) {
            if (! is_array($layout[$side] ?? null)) {
                continue;
            }
            if ($printedPhone && isset($layout[$side]['field_phone']) && ! isset($layout[$side]['field_expiry'])) {
                $layout[$side]['field_expiry'] = $layout[$side]['field_phone'];
            }
            foreach (self::REMOVED as $field) {
                unset($layout[$side]['field_'.$field]);
            }
        }
        if (is_array($layout['faces'] ?? null)) {
            if ($printedPhone && isset($layout['faces']['phone']) && ! isset($layout['faces']['expiry'])) {
                $layout['faces']['expiry'] = $layout['faces']['phone'];
            }
            foreach (self::REMOVED as $field) {
                unset($layout['faces'][$field]);
            }
        }

        return $layout;
    }

    /** @return array<int|string, mixed>|null */
    private function decode(mixed $json): ?array
    {
        $value = is_string($json) ? json_decode($json, true) : null;

        return is_array($value) ? $value : null;
    }
};
