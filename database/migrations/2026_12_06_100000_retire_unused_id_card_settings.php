<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * ID card settings that never changed a card (or changed only the screen and
 * not the print) are retired: which details print, the header logos and the
 * signature are chosen per template.
 *
 * The one switch that did act, "show organization logo", is carried into the
 * templates first, so a site that had turned logos off still prints none.
 * The wrong Amharic defaults (a meaningless back notice and the bureau's old
 * name) are replaced wherever the stored value is still that default.
 */
return new class extends Migration
{
    private const RETIRED = [
        'show_organization_logo', 'show_full_name_en', 'show_full_name_am', 'show_employee_number',
        'show_organization', 'show_organization_unit', 'show_position', 'show_job_grade',
        'show_employment_status', 'show_signature', 'show_emergency_contact',
        'return_address_en', 'return_address_am',
    ];

    private const TEXT_FIXES = [
        'back_notice_am' => [
            'ካርዱ የሚወዳደርበት ቦታ ካገኙ ወደ ቅርብ ባለስልጣን ይመልሱ።',
            'ይህን ካርድ ያገኘ ሰው ለሰጪው ቢሮ እንዲመልስ በአክብሮት ይጠየቃል።',
        ],
        'bureau_name_am' => [
            'የሲቪል ሰርቪስና ሰው ሀብት ልማት ቢሮ',
            'ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        $logo = DB::table('system_settings')->where('group', 'id_cards')->where('key', 'show_organization_logo')->value('value');
        $logosOff = $logo !== null && $logo !== '' && ! filter_var($logo, FILTER_VALIDATE_BOOLEAN);
        if ($logosOff && Schema::hasTable('id_card_templates')) {
            foreach (DB::table('id_card_templates')->get(['id', 'header_config']) as $template) {
                $header = json_decode((string) $template->header_config, true);
                $header = is_array($header) ? $header : [];
                $header['show_logo'] = false;
                $header['show_secondary_logo'] = false;
                DB::table('id_card_templates')->where('id', $template->id)
                    ->update(['header_config' => json_encode($header, JSON_UNESCAPED_UNICODE)]);
            }
        }

        DB::table('system_settings')->where('group', 'id_cards')->whereIn('key', self::RETIRED)->delete();

        $hasDefaults = Schema::hasColumn('system_settings', 'default_value');
        foreach (self::TEXT_FIXES as $key => [$old, $new]) {
            DB::table('system_settings')->where('group', 'id_cards')->where('key', $key)
                ->where('value', $old)->update(['value' => $new]);
            if ($hasDefaults) {
                DB::table('system_settings')->where('group', 'id_cards')->where('key', $key)
                    ->where('default_value', $old)->update(['default_value' => $new]);
            }
        }

        Cache::forget('system_settings_all');
        Cache::forget('system_settings_public');
    }

    public function down(): void
    {
        // The retired settings had no effect on cards; nothing to restore.
    }
};
