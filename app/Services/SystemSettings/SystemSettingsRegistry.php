<?php

declare(strict_types=1);

namespace App\Services\SystemSettings;

use App\Services\Intelligence\AI\AiProviderCatalog;
use Modules\IdCards\Contracts\Data\IdCardTemplate;

class SystemSettingsRegistry
{
    public const GROUP_GENERAL = 'general';

    public const GROUP_LOCALIZATION = 'localization';

    public const GROUP_NOTIFICATIONS = 'notifications';

    public const GROUP_TRANSPORT = 'transport';

    public const GROUP_EMAIL = 'email';

    public const GROUP_SMS = 'sms';

    public const GROUP_TELEGRAM = 'telegram';

    /** Fayda national ID connection (ADR 0058). Empty values fall back to config/fayda.php. */
    public const GROUP_FAYDA = 'fayda';

    public const GROUP_SECURITY = 'security';

    public const GROUP_APPEARANCE = 'appearance';

    public const GROUP_ID_CARDS = 'id_cards';

    /**
     * Public website presentation settings. Managed from Public Site
     * Management, not from the System Settings page, so it is excluded there
     * (see SystemSettingController::index) to avoid two places editing one value.
     *
     * Deliberately holds nothing about security, authentication or ID
     * verification rules — those stay in their own groups.
     */
    public const GROUP_PUBLIC_SITE = 'public_site';

    /**
     * Daily Activity Register operating rules (deadline, backdating,
     * reminders, evidence). Managed from Daily Activities > Settings under
     * the daily_activity_settings.* permissions, so it is excluded from the
     * System Settings page the same way public_site is. Holds no access
     * permissions: who may review or see what is decided by roles and
     * reviewer assignments, never here.
     */
    public const GROUP_DAILY_ACTIVITY = 'daily_activity';

    /**
     * Employee Performance Management (EPMS) policy. Everything that is a
     * public-sector policy choice (weights, caps, thresholds, which steps are
     * required) lives here, not in code (docs/epms-calculation-rules.md).
     */
    public const GROUP_PERFORMANCE = 'performance';

    /**
     * Grievance Management policy (docs/grievance-management.md §9). Only
     * switches and numbers that are policy choices live here; routes, SLA
     * profiles, approval rules and reason codes are their own configuration
     * tables. Managed from Grievance Management > Settings.
     */
    public const GROUP_GRIEVANCES = 'grievances';

    /**
     * Field-work GPS policy. Values intentionally begin as "not_configured":
     * enabling enforcement is an operational decision, not an application default.
     */
    public const GROUP_FIELD_WORK_GPS = 'field_work_gps';

    /**
     * Public feedback policy (brief §93): one city-wide group managed from
     * Public Feedback Management > Settings, never from the general page.
     */
    public const GROUP_SERVICE_FEEDBACK = 'service_feedback';

    /**
     * Executive Situation Room display and attention policy. Attention
     * thresholds start blank: a blank threshold means the rule is not
     * configured and the room says so, it never invents a cut-off.
     */
    public const GROUP_SITUATION_ROOM = 'situation_room';

    public const GROUP_INTELLIGENCE = 'intelligence';

    /** Addis One Assistant (docs/assistant/architecture.md): capability switches, limits and retention. */
    public const GROUP_ASSISTANT = 'assistant';

    /**
     * Communication & Collaboration policy (docs/communication-module.md).
     * Nothing about chat behaviour is hard-coded; a blank retention means
     * "keep" — no record is deleted without a configured policy.
     */
    public const GROUP_COMMUNICATION = 'communication';

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function definitions(): array
    {
        return [
            self::GROUP_GENERAL => [
                'application_name' => self::field(
                    type: 'string',
                    default: 'Agelgay',
                    labelEn: 'Brand Name',
                    labelAm: 'የምርት ስም',
                    descriptionEn: 'The product brand in Latin script: browser title, sign-in pages and navigation in English, e-mail sender name and authenticator apps.',
                    descriptionAm: 'የምርቱ ስም በላቲን ፊደል፦ በእንግሊዝኛ ገጾች የአሳሽ ርዕስ፣ የመግቢያ ገጾች እና አሰሳ፣ የኢሜይል ላኪ ስም እና የማረጋገጫ መተግበሪያዎች።',
                    isPublic: true,
                    isRequired: true,
                    validationRules: ['required', 'string', 'max:160'],
                    sortOrder: 10,
                ),
                'application_name_am' => self::field(
                    type: 'string',
                    default: 'አገልጋይ',
                    labelEn: 'Brand Name (Amharic)',
                    labelAm: 'የምርት ስም (አማርኛ)',
                    descriptionEn: 'The same brand in Ge\'ez script, shown wherever the pages are in Amharic. To show the Latin name on Amharic pages too, enter it here.',
                    descriptionAm: 'ያው የምርት ስም በግዕዝ ፊደል፤ ገጾቹ በአማርኛ በሚታዩበት ሁሉ ይታያል። በአማርኛ ገጾችም የላቲኑ ስም እንዲታይ ከተፈለገ እዚህ ያስገቡት።',
                    isPublic: true,
                    validationRules: ['nullable', 'string', 'max:160'],
                    sortOrder: 11,
                ),
                'application_short_name' => self::field(
                    type: 'string',
                    default: 'AA-IEMSS',
                    labelEn: 'Official Short Name',
                    labelAm: 'ይፋዊ አጭር ስም',
                    descriptionEn: 'The official system identifier (AA-IEMSS): sidebar secondary line, formal references and generated file names.',
                    descriptionAm: 'ይፋዊ የሥርዓት መለያ (AA-IEMSS)፦ በጎን አሞሌ ሁለተኛ መስመር፣ በይፋዊ ማጣቀሻዎች እና በሚፈጠሩ ፋይሎች ስም ላይ።',
                    isPublic: true,
                    isRequired: true,
                    validationRules: ['required', 'string', 'max:80'],
                    sortOrder: 20,
                ),
                'official_name_en' => self::field(
                    type: 'string',
                    default: 'Addis Ababa Integrated Employee Management & Service System',
                    labelEn: 'Official English Name',
                    labelAm: 'ይፋዊ የእንግሊዝኛ ስም',
                    descriptionEn: 'The full official name used on formal documents, reports and as the sign-in subtitle.',
                    descriptionAm: 'በይፋዊ ሰነዶች፣ በሪፖርቶች እና በመግቢያ ንዑስ ርዕስ ላይ የሚውል ሙሉ ይፋዊ ስም።',
                    isPublic: true,
                    isRequired: true,
                    validationRules: ['required', 'string', 'max:200'],
                    sortOrder: 22,
                ),
                'official_name_am' => self::field(
                    type: 'string',
                    default: 'የአዲስ አበባ የተቀናጀ የሰራተኛ አስተዳደርና አገልግሎት ሥርዓት',
                    labelEn: 'Official Amharic Name',
                    labelAm: 'ይፋዊ የአማርኛ ስም',
                    descriptionEn: 'The full official name in Amharic, used wherever the official English name is.',
                    descriptionAm: 'ይፋዊው የእንግሊዝኛ ስም በሚውልበት ሁሉ የሚውል ሙሉ የአማርኛ ይፋዊ ስም።',
                    isPublic: true,
                    isRequired: true,
                    validationRules: ['required', 'string', 'max:200'],
                    sortOrder: 23,
                ),
                'organization_name' => self::field(
                    type: 'string',
                    default: 'Addis Ababa City Administration',
                    labelEn: 'Organization Name',
                    labelAm: 'የድርጅቱ ስም',
                    descriptionEn: 'The owning public institution displayed across the product shell.',
                    descriptionAm: 'በሙሉ የሥርዓቱ ገጽታ ላይ የሚታየው ባለቤት የመንግሥት ተቋም ስም።',
                    isPublic: true,
                    isRequired: true,
                    validationRules: ['required', 'string', 'max:200'],
                    sortOrder: 30,
                ),
                // The institution's names: sign-in page, sidebar, and the default ID card header.
                'city_name_en' => self::field(
                    type: 'string',
                    default: 'Addis Ababa City Administration',
                    labelEn: 'City Name (English)',
                    labelAm: 'የከተማ ስም (እንግሊዝኛ)',
                    descriptionEn: 'Name of the city administration, shown on the sign-in page, in the sidebar and as the default ID card header (English).',
                    descriptionAm: 'በመግቢያ ገጽ፣ በጎን ምናሌ እና እንደ ነባሪ በመታወቂያ ካርድ ራስጌ ላይ የሚታይ የከተማ አስተዳደሩ ስም (እንግሊዝኛ)።',
                    isPublic: true,
                    validationRules: ['required', 'string', 'max:120'],
                    sortOrder: 31,
                ),
                'city_name_am' => self::field(
                    type: 'string',
                    default: 'አዲስ አበባ ከተማ አስተዳደር',
                    labelEn: 'City Name (Amharic)',
                    labelAm: 'የከተማ ስም (አማርኛ)',
                    descriptionEn: 'Name of the city administration, shown on the sign-in page, in the sidebar and as the default ID card header (Amharic).',
                    descriptionAm: 'በመግቢያ ገጽ፣ በጎን ምናሌ እና እንደ ነባሪ በመታወቂያ ካርድ ራስጌ ላይ የሚታይ የከተማ አስተዳደሩ ስም (አማርኛ)።',
                    isPublic: true,
                    validationRules: ['required', 'string', 'max:120'],
                    sortOrder: 32,
                ),
                'bureau_name_en' => self::field(
                    type: 'string',
                    default: 'Public Service & HRD Bureau',
                    labelEn: 'Bureau Name (English)',
                    labelAm: 'የቢሮ ስም (እንግሊዝኛ)',
                    descriptionEn: 'Name of the bureau that runs the system, shown under the city name on the sign-in page (English).',
                    descriptionAm: 'በመግቢያ ገጽ ላይ ከከተማው ስም ሥር የሚታይ፣ ሥርዓቱን የሚያስተዳድረው ቢሮ ስም (እንግሊዝኛ)።',
                    isPublic: true,
                    validationRules: ['required', 'string', 'max:120'],
                    sortOrder: 33,
                ),
                'bureau_name_am' => self::field(
                    type: 'string',
                    default: 'ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ',
                    labelEn: 'Bureau Name (Amharic)',
                    labelAm: 'የቢሮ ስም (አማርኛ)',
                    descriptionEn: 'Name of the bureau that runs the system, shown under the city name on the sign-in page (Amharic).',
                    descriptionAm: 'በመግቢያ ገጽ ላይ ከከተማው ስም ሥር የሚታይ፣ ሥርዓቱን የሚያስተዳድረው ቢሮ ስም (አማርኛ)።',
                    isPublic: true,
                    validationRules: ['required', 'string', 'max:120'],
                    sortOrder: 34,
                ),
                'default_dashboard_route' => self::field(
                    type: 'select',
                    default: 'dashboard',
                    labelEn: 'Default Dashboard Route',
                    labelAm: 'ነባሪ የዳሽቦርድ መንገድ',
                    descriptionEn: 'The route used when users are sent to the primary landing dashboard.',
                    descriptionAm: 'ተጠቃሚዎች ወደ ነባሪ ዳሽቦርድ ሲመራሩ የሚጠቀሙት መንገድ።',
                    isPublic: true,
                    isRequired: true,
                    options: ['dashboard', 'employees.index', 'organizations.index'],
                    validationRules: ['required', 'string', 'max:120'],
                    sortOrder: 40,
                ),
                'support_email' => self::field(
                    type: 'email',
                    default: null,
                    labelEn: 'Support Email',
                    labelAm: 'የድጋፍ ኢሜይል',
                    descriptionEn: 'Safe public support email shown in help and login surfaces.',
                    descriptionAm: 'በእርዳታ እና በመግቢያ ገፆች ላይ የሚታይ የድጋፍ ኢሜይል።',
                    isPublic: true,
                    validationRules: ['nullable', 'email', 'max:160'],
                    sortOrder: 50,
                ),
                'support_phone' => self::field(
                    type: 'phone',
                    default: null,
                    labelEn: 'Support Phone',
                    labelAm: 'የድጋፍ ስልክ',
                    descriptionEn: 'Safe public support phone number.',
                    descriptionAm: 'ለሕዝብ የሚታይ የድጋፍ ስልክ ቁጥር።',
                    isPublic: true,
                    validationRules: ['nullable', 'string', 'max:40'],
                    sortOrder: 60,
                ),
                'identity_system_logo' => self::field(
                    type: 'image',
                    default: null,
                    labelEn: 'Identity System Logo',
                    labelAm: 'የሥርዓቱ አርማ',
                    descriptionEn: 'Displayed in the application shell and login surfaces.',
                    descriptionAm: 'በሥርዓቱ ቅርጸ ገጽታ እና በመግቢያ ገፆች ላይ የሚታይ አርማ።',
                    isPublic: true,
                    validationRules: ['nullable', 'file', 'mimes:jpg,jpeg,png,webp'],
                    sortOrder: 70,
                ),
                'favicon' => self::field(
                    type: 'file',
                    default: null,
                    labelEn: 'Favicon',
                    labelAm: 'ፋቪኮን',
                    descriptionEn: 'Browser tab icon for the system.',
                    descriptionAm: 'በአሳሽ ትር ላይ የሚታይ አዶ።',
                    isPublic: true,
                    validationRules: ['nullable', 'file', 'mimes:ico,png,webp'],
                    sortOrder: 80,
                ),
                'seal' => self::field(
                    type: 'image',
                    default: null,
                    labelEn: 'Seal',
                    labelAm: 'ማህተም',
                    descriptionEn: 'Official system seal. PNG files only.',
                    descriptionAm: 'የሥርዓቱ ኦፊሴላዊ ማህተም። PNG ፋይል ብቻ።',
                    isPublic: true,
                    validationRules: ['nullable', 'file', 'image', 'mimes:png'],
                    sortOrder: 85,
                ),
                'system_environment_label' => self::field(
                    type: 'select',
                    default: 'production',
                    labelEn: 'System Environment Label',
                    labelAm: 'የሥርዓት አካባቢ መለያ',
                    descriptionEn: 'A visible environment label shown across the application header.',
                    descriptionAm: 'በሥርዓቱ ራስጌ ላይ የሚታይ የአካባቢ መለያ።',
                    isPublic: true,
                    options: ['production', 'staging', 'testing', 'local', 'development', 'demo', 'training'],
                    validationRules: ['nullable', 'string', 'in:production,staging,testing,local,development,demo,training'],
                    sortOrder: 90,
                ),
                'help_center_url' => self::field(
                    type: 'url',
                    default: null,
                    labelEn: 'Help Center URL',
                    labelAm: 'የእርዳታ ማዕከል URL',
                    descriptionEn: 'Optional help center link for public support surfaces.',
                    descriptionAm: 'በድጋፍ ገጾች ላይ የሚታይ አማራጭ የእርዳታ ማዕከል አገናኝ።',
                    isPublic: true,
                    validationRules: ['nullable', 'url', 'max:255'],
                    sortOrder: 100,
                ),
                'privacy_policy_url' => self::field(
                    type: 'url',
                    default: null,
                    labelEn: 'Privacy Policy URL',
                    labelAm: 'የግላዊነት ፖሊሲ URL',
                    descriptionEn: 'Optional privacy policy link.',
                    descriptionAm: 'አማራጭ የግላዊነት ፖሊሲ አገናኝ።',
                    isPublic: true,
                    validationRules: ['nullable', 'url', 'max:255'],
                    sortOrder: 110,
                ),
                'terms_url' => self::field(
                    type: 'url',
                    default: null,
                    labelEn: 'Terms URL',
                    labelAm: 'የውሎች URL',
                    descriptionEn: 'Optional terms or policy link.',
                    descriptionAm: 'አማራጭ የውሎች ወይም የፖሊሲ አገናኝ።',
                    isPublic: true,
                    validationRules: ['nullable', 'url', 'max:255'],
                    sortOrder: 120,
                ),
                'login_page_message_en' => self::field(
                    type: 'text',
                    default: null,
                    labelEn: 'Login Page Message English',
                    labelAm: 'የመግቢያ ገጽ መልዕክት እንግሊዝኛ',
                    descriptionEn: 'Optional English message on the login screen.',
                    descriptionAm: 'በመግቢያ ገጹ ላይ የሚታይ አማራጭ የእንግሊዝኛ መልዕክት።',
                    isPublic: true,
                    validationRules: ['nullable', 'string', 'max:2000'],
                    sortOrder: 130,
                ),
                'login_page_message_am' => self::field(
                    type: 'text',
                    default: null,
                    labelEn: 'Login Page Message Amharic',
                    labelAm: 'የመግቢያ ገጽ መልዕክት አማርኛ',
                    descriptionEn: 'Optional Amharic message on the login screen.',
                    descriptionAm: 'በመግቢያ ገጹ ላይ የሚታይ አማራጭ የአማርኛ መልዕክት።',
                    isPublic: true,
                    validationRules: ['nullable', 'string', 'max:2000'],
                    sortOrder: 140,
                ),
                // Sample photos for the employee ID card animated on the sign-in page. Uploaded for
                // that purpose only, never taken from the employee registry: the sign-in page is
                // public, so registry photos must not appear there.
                ...self::loginCardPhotoFields(),
            ],

            self::GROUP_LOCALIZATION => [
                'default_locale' => self::field(
                    type: 'select',
                    default: 'en',
                    labelEn: 'Default Locale',
                    labelAm: 'ነባሪ ቋንቋ',
                    descriptionEn: 'Used when a user has not selected a language preference.',
                    descriptionAm: 'ተጠቃሚው የቋንቋ ምርጫ ካልወሰነ የሚጠቀም ነባሪ ቋንቋ።',
                    isPublic: true,
                    isRequired: true,
                    options: ['en', 'am'],
                    validationRules: ['required', 'in:en,am'],
                    sortOrder: 10,
                ),
                'fallback_locale' => self::field(
                    type: 'select',
                    default: 'en',
                    labelEn: 'Fallback Locale',
                    labelAm: 'መጠባበቂያ ቋንቋ',
                    descriptionEn: 'Used when a translation key is missing.',
                    descriptionAm: 'የትርጉም ቁልፍ ካልተገኘ የሚጠቀም ቋንቋ።',
                    isPublic: true,
                    isRequired: true,
                    options: ['en', 'am'],
                    validationRules: ['required', 'in:en,am'],
                    sortOrder: 20,
                ),
                'timezone' => self::field(
                    type: 'timezone',
                    default: 'Africa/Addis_Ababa',
                    labelEn: 'Timezone',
                    labelAm: 'የጊዜ ዞን',
                    descriptionEn: 'Primary timezone for date and time rendering.',
                    descriptionAm: 'ለቀን እና ሰዓት ማሳያ የሚጠቀም ዋና የጊዜ ዞን።',
                    isPublic: true,
                    isRequired: true,
                    validationRules: ['required', 'timezone'],
                    sortOrder: 30,
                ),
                'date_format' => self::field(
                    type: 'select',
                    default: 'Y-m-d',
                    labelEn: 'Date Format',
                    labelAm: 'የቀን ቅርጸት',
                    descriptionEn: 'Date format exposed to the frontend.',
                    descriptionAm: 'ለፊት ገጽ የሚላክ የቀን ቅርጸት።',
                    isPublic: true,
                    isRequired: true,
                    options: ['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y'],
                    validationRules: ['required', 'string', 'max:32'],
                    sortOrder: 40,
                ),
                'datetime_format' => self::field(
                    type: 'string',
                    default: 'Y-m-d H:i',
                    labelEn: 'Datetime Format',
                    labelAm: 'የቀን እና ሰዓት ቅርጸት',
                    descriptionEn: 'Datetime format exposed to the frontend.',
                    descriptionAm: 'ለፊት ገጽ የሚላክ የቀን እና ሰዓት ቅርጸት።',
                    isPublic: true,
                    isRequired: true,
                    validationRules: ['required', 'string', 'max:32'],
                    sortOrder: 50,
                ),
                'supported_locales' => self::field(
                    type: 'multiselect',
                    default: ['en', 'am'],
                    labelEn: 'Supported Locales',
                    labelAm: 'የሚደገፉ ቋንቋዎች',
                    descriptionEn: 'Controls which locales the language switcher exposes.',
                    descriptionAm: 'የቋንቋ መቀየሪያው የሚያሳያቸውን ቋንቋዎች ይቆጣጠራል።',
                    isPublic: true,
                    isRequired: true,
                    options: ['en', 'am'],
                    validationRules: ['required', 'array', 'min:1'],
                    sortOrder: 60,
                ),
                'first_day_of_week' => self::field(
                    type: 'select',
                    default: '1',
                    labelEn: 'First Day of Week',
                    labelAm: 'የሳምንቱ መጀመሪያ ቀን',
                    descriptionEn: 'Used by date pickers and calendars.',
                    descriptionAm: 'በቀን መምረጫ እና በቀን መቁጠሪያ የሚጠቀም።',
                    isPublic: true,
                    options: ['0', '1', '6'],
                    validationRules: ['required', 'in:0,1,6'],
                    sortOrder: 70,
                ),
                'number_format' => self::field(
                    type: 'select',
                    default: '1,234.56',
                    labelEn: 'Number Format',
                    labelAm: 'የቁጥር ቅርጸት',
                    descriptionEn: 'Optional number formatting hint for UI rendering.',
                    descriptionAm: 'ለፊት ገጽ ቁጥር ማሳያ የሚያግዝ ቅርጸት።',
                    isPublic: true,
                    options: ['1,234.56', '1 234.56'],
                    validationRules: ['nullable', 'string', 'max:32'],
                    sortOrder: 80,
                ),
                'organization_name_display' => self::field(
                    type: 'select',
                    default: 'locale_based',
                    labelEn: 'Organization Name Display',
                    labelAm: 'የተቋም ስም ማሳያ',
                    descriptionEn: 'Organization names follow the interface language by default; English, Amharic, or both names can be pinned instead.',
                    descriptionAm: 'የተቋም ስሞች በመደበኛነት ተጠቃሚው የመረጠውን ቋንቋ ይከተላሉ፤ ከተፈለገ ግን ሁልጊዜ በእንግሊዝኛ፣ በአማርኛ ወይም በሁለቱም እንዲታዩ ማድረግ ይቻላል።',
                    isPublic: true,
                    options: ['locale_based', 'english', 'amharic', 'both'],
                    validationRules: ['nullable', 'string', 'max:32'],
                    sortOrder: 90,
                ),
                'employee_name_display' => self::field(
                    type: 'select',
                    default: 'full_name',
                    labelEn: 'Employee Name Display',
                    labelAm: 'የሠራተኛ ስም ማሳያ',
                    descriptionEn: 'Controls the preferred employee name format for UI lists.',
                    descriptionAm: 'በፊት ገጽ ዝርዝሮች የሚታየውን የሠራተኛ ስም ቅርጸት ይቆጣጠራል።',
                    isPublic: true,
                    options: ['full_name', 'first_last'],
                    validationRules: ['nullable', 'string', 'max:32'],
                    sortOrder: 100,
                ),
                'calendar_system_mode' => self::field(
                    type: 'select',
                    default: 'locale_based',
                    labelEn: 'Calendar System Mode',
                    labelAm: 'የቀን አቆጣጠር ሥርዓት',
                    descriptionEn: 'Following the language shows the Ethiopian calendar to Amharic users and the Gregorian calendar to English users. The other options use one calendar for everyone.',
                    descriptionAm: 'ቋንቋውን መከተል ለአማርኛ ተጠቃሚዎች የኢትዮጵያን፣ ለእንግሊዝኛ ተጠቃሚዎች የጎርጎርዮሳዊውን ቀን አቆጣጠር ያሳያል። ሌሎቹ አማራጮች ለሁሉም አንድ የቀን አቆጣጠር ይጠቀማሉ።',
                    isPublic: true,
                    isRequired: true,
                    options: ['locale_based', 'gregorian_only', 'ethiopian_only'],
                    validationRules: ['required', 'in:locale_based,gregorian_only,ethiopian_only'],
                    sortOrder: 110,
                ),
            ],

            self::GROUP_NOTIFICATIONS => [
                'database_notifications_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Database Notifications Enabled', labelAm: 'የውስጥ ማስታወቂያዎች ነቅተዋል', validationRules: ['required', 'boolean'], sortOrder: 10),
                'email_notifications_enabled' => self::field(type: 'boolean', default: false, labelEn: 'Email Notifications Enabled', labelAm: 'የኢሜይል ማስታወቂያዎች ነቅተዋል', validationRules: ['required', 'boolean'], sortOrder: 20),
                'sms_notifications_enabled' => self::field(type: 'boolean', default: false, labelEn: 'SMS Notifications Enabled', labelAm: 'የSMS ማስታወቂያዎች ነቅተዋል', validationRules: ['required', 'boolean'], sortOrder: 30),
                'telegram_notifications_enabled' => self::field(type: 'boolean', default: false, labelEn: 'Telegram Notifications Enabled', labelAm: 'የTelegram ማስታወቂያዎች ነቅተዋል', validationRules: ['required', 'boolean'], sortOrder: 40),
                'notification_retry_attempts' => self::field(type: 'integer', default: 3, labelEn: 'Notification Retry Attempts', labelAm: 'የማስታወቂያ ድጋሚ ሙከራዎች', validationRules: ['required', 'integer', 'min:0', 'max:10'], sortOrder: 50),
                'notification_queue_name' => self::field(type: 'string', default: 'default', labelEn: 'Notification Queue Name', labelAm: 'የማስታወቂያ ሰልፍ ስም', validationRules: ['nullable', 'string', 'max:80'], sortOrder: 60),
                'notify_admin_on_security_event' => self::field(type: 'boolean', default: true, labelEn: 'Notify Admin On Security Event', labelAm: 'በደህንነት ክስተት ላይ አስተዳዳሪን አሳውቅ', validationRules: ['required', 'boolean'], sortOrder: 70),
                'notify_user_on_card_ready' => self::field(type: 'boolean', default: true, labelEn: 'Notify User On Card Ready', labelAm: 'ካርድ ሲዘጋጅ ተጠቃሚን አሳውቅ', validationRules: ['required', 'boolean'], sortOrder: 80),
                'notify_user_on_transfer_approved' => self::field(type: 'boolean', default: true, labelEn: 'Notify User On Transfer Approved', labelAm: 'ዝውውር ሲፀድቅ ተጠቃሚን አሳውቅ', validationRules: ['required', 'boolean'], sortOrder: 90),
            ],

            // Transport › Settings edits these too (TransportSettingsController);
            // the registry makes them visible here and audited the same way.
            self::GROUP_TRANSPORT => self::transportFields(),

            self::GROUP_EMAIL => [
                // Values left blank fall back to the server's .env (MAIL_HOST,
                // MAIL_USERNAME, ...). The page shows which value is in effect.
                // There is no queue or rate-limit switch: verification codes
                // are sent while the visitor waits, so they cannot be queued.
                'mail_mailer' => self::field(type: 'select', default: 'smtp', labelEn: 'Mail Mailer', labelAm: 'የኢሜይል ማስላኪያ',
                    descriptionEn: 'SMTP sends through your mail server. "log" only writes messages to the log file and sends nothing.',
                    descriptionAm: 'SMTP በኢሜይል ሰርቨርዎ በኩል ይልካል። "log" መልእክቶችን በሎግ ፋይል ብቻ ይጽፋል፤ ምንም አይልክም።',
                    options: ['smtp', 'log', 'sendmail', 'ses'], validationRules: ['required', 'in:smtp,log,sendmail,ses'], sortOrder: 10),
                'mail_host' => self::field(type: 'string', default: null, labelEn: 'Mail Host', labelAm: 'የኢሜይል አስተናጋጅ',
                    descriptionEn: 'For example mail.ethionet.et. Leave blank to use MAIL_HOST from the server configuration.',
                    descriptionAm: 'ለምሳሌ mail.ethionet.et። ባዶ ከተተወ በሰርቨሩ ውቅር ያለው MAIL_HOST ይጠቀማል።',
                    validationRules: ['nullable', 'string', 'max:160'], sortOrder: 20),
                'mail_port' => self::field(type: 'integer', default: 587, labelEn: 'Mail Port', labelAm: 'የኢሜይል ፖርት',
                    descriptionEn: 'Usually 587 with TLS, or 465 with SSL. Port 25 is often blocked by hosting providers.',
                    descriptionAm: 'ብዙውን ጊዜ 587 ከTLS ጋር፣ ወይም 465 ከSSL ጋር። ፖርት 25 በብዙ አስተናጋጆች ይታገዳል።',
                    validationRules: ['nullable', 'integer', 'between:1,65535'], sortOrder: 30),
                'mail_username' => self::field(type: 'encrypted', default: null, labelEn: 'Mail Username', labelAm: 'የኢሜይል ተጠቃሚ',
                    descriptionEn: 'Usually the full mailbox address. Leave blank to keep the saved value.',
                    descriptionAm: 'ብዙውን ጊዜ ሙሉ የኢሜይል አድራሻው። የተቀመጠውን ለማቆየት ባዶ ይተዉት።',
                    isEncrypted: true, validationRules: ['nullable', 'string', 'max:200'], sortOrder: 40),
                'mail_password' => self::field(type: 'password', default: null, labelEn: 'Mail Password', labelAm: 'የኢሜይል የይለፍ ቃል',
                    descriptionEn: 'Leave blank to keep the saved password.',
                    descriptionAm: 'የተቀመጠውን የይለፍ ቃል ለማቆየት ባዶ ይተዉት።',
                    isEncrypted: true, validationRules: ['nullable', 'string', 'max:200'], sortOrder: 50),
                'mail_encryption' => self::field(type: 'select', default: 'tls', labelEn: 'Mail Encryption', labelAm: 'የኢሜይል ምስጢራዊነት',
                    descriptionEn: 'TLS: a plain connection upgraded to encryption (ports 587 and 25). SSL: encrypted from the start (port 465).',
                    descriptionAm: 'TLS፦ ወደ ምስጠራ የሚሻሻል ግንኙነት (ፖርት 587 እና 25)። SSL፦ ከመጀመሪያው የተመሰጠረ (ፖርት 465)።',
                    options: ['tls', 'ssl', 'none'], validationRules: ['required', 'in:tls,ssl,none'], sortOrder: 60),
                'mail_from_address' => self::field(type: 'email', default: null, labelEn: 'Mail From Address', labelAm: 'የላኪ ኢሜይል',
                    descriptionEn: 'Use a mailbox the mail account may send from, normally the same as the username, or messages may be refused or marked as spam.',
                    descriptionAm: 'መለያው ሊልክበት የሚችል አድራሻ ይጠቀሙ፤ ብዙውን ጊዜ ከተጠቃሚ ስሙ ጋር አንድ ነው። አለበለዚያ መልእክቶች ሊከለከሉ ወይም እንደ አይፈለጌ ሊቆጠሩ ይችላሉ።',
                    validationRules: ['nullable', 'email', 'max:160'], sortOrder: 70),
                'mail_from_name' => self::field(type: 'string', default: null, labelEn: 'Mail From Name', labelAm: 'የላኪ ስም', validationRules: ['nullable', 'string', 'max:160'], sortOrder: 80),
                'email_test_recipient' => self::field(type: 'email', default: null, labelEn: 'Email Test Recipient', labelAm: 'የኢሜይል ሙከራ ተቀባይ',
                    descriptionEn: '"Test Channel" sends here. If blank, it goes to your own account email.',
                    descriptionAm: '"ቻናል ይሞክሩ" ወደዚህ ይልካል። ባዶ ከሆነ ወደ እርስዎ የመለያ ኢሜይል ይሄዳል።',
                    validationRules: ['nullable', 'email', 'max:160'], sortOrder: 90),
            ],

            self::GROUP_SMS => [
                'sms_provider' => self::field(type: 'select', default: 'disabled', labelEn: 'SMS Provider', labelAm: 'የSMS አቅራቢ',
                    descriptionEn: 'Ethio Telecom: the SMPP link from your Ethio Telecom bulk SMS contract, reached through an SMS gateway such as Kannel. AfroMessage: an SMS service on the Ethio Telecom network.',
                    descriptionAm: 'ኢትዮ ቴሌኮም፦ ከኢትዮ ቴሌኮም የጅምላ SMS ውል የሚገኘው የSMPP ግንኙነት፣ እንደ Kannel ባለ የSMS መግቢያ በኩል። AfroMessage፦ በኢትዮ ቴሌኮም አውታር ላይ የሚሠራ የSMS አገልግሎት።',
                    options: ['disabled', 'ethio_telecom', 'afromessage', 'generic_http', 'local_gateway', 'custom'], validationRules: ['required', 'in:disabled,ethio_telecom,afromessage,generic_http,local_gateway,custom'], sortOrder: 10),
                'sms_api_url' => self::field(type: 'url', default: null, labelEn: 'SMS API URL', labelAm: 'የSMS API URL',
                    descriptionEn: 'Ethio Telecom: the gateway\'s sendsms address, for example http://10.0.0.5:13013/cgi-bin/sendsms. AfroMessage: leave blank to use https://api.afromessage.com/api/send.',
                    descriptionAm: 'ኢትዮ ቴሌኮም፦ የመግቢያው sendsms አድራሻ፣ ለምሳሌ http://10.0.0.5:13013/cgi-bin/sendsms። AfroMessage፦ https://api.afromessage.com/api/send ለመጠቀም ባዶ ይተዉት።',
                    isEncrypted: true, validationRules: ['nullable', 'url', 'max:255'], sortOrder: 20),
                'sms_account_id' => self::field(type: 'string', default: null, labelEn: 'SMS Account ID', labelAm: 'የSMS መለያ ቁጥር',
                    descriptionEn: 'Ethio Telecom: the gateway user name. AfroMessage: the identifier ID from the AfroMessage dashboard.',
                    descriptionAm: 'ኢትዮ ቴሌኮም፦ የመግቢያው የተጠቃሚ ስም። AfroMessage፦ ከAfroMessage ዳሽቦርድ የሚገኘው የመለያ ቁጥር (identifier ID)።',
                    validationRules: ['nullable', 'string', 'max:100'], sortOrder: 25),
                'sms_api_key' => self::field(type: 'password', default: null, labelEn: 'SMS API Key', labelAm: 'የSMS API ቁልፍ',
                    descriptionEn: 'Ethio Telecom: the gateway password. AfroMessage: the API token.',
                    descriptionAm: 'ኢትዮ ቴሌኮም፦ የመግቢያው የይለፍ ቃል። AfroMessage፦ የAPI ቶክን።',
                    isEncrypted: true, validationRules: ['nullable', 'string', 'max:255'], sortOrder: 30),
                'sms_sender_id' => self::field(type: 'string', default: 'AAID', labelEn: 'SMS Sender ID', labelAm: 'የSMS ላኪ መለያ',
                    descriptionEn: 'The sender name or short code registered with Ethio Telecom. Messages from an unregistered sender ID are blocked.',
                    descriptionAm: 'በኢትዮ ቴሌኮም የተመዘገበ የላኪ ስም ወይም አጭር ቁጥር። ያልተመዘገበ የላኪ መለያ ያላቸው መልእክቶች ይታገዳሉ።',
                    validationRules: ['nullable', 'string', 'max:40'], sortOrder: 40),
                'sms_default_country_code' => self::field(type: 'string', default: '+251', labelEn: 'Default Country Code', labelAm: 'ነባሪ የአገር ኮድ', validationRules: ['nullable', 'string', 'max:8'], sortOrder: 50),
                'sms_timeout_seconds' => self::field(type: 'integer', default: 10, labelEn: 'SMS Timeout Seconds', labelAm: 'የSMS ጊዜ ገደብ ሰከንዶች', validationRules: ['required', 'integer', 'min:1', 'max:120'], sortOrder: 60),
                'sms_test_phone' => self::field(type: 'string', default: null, labelEn: 'SMS Test Phone', labelAm: 'የSMS ሙከራ ስልክ', validationRules: ['nullable', 'string', 'max:40'], sortOrder: 70),
                'sms_rate_limit_per_minute' => self::field(type: 'integer', default: 30, labelEn: 'SMS Rate Limit Per Minute', labelAm: 'የSMS ደቂቃ ገደብ', validationRules: ['required', 'integer', 'min:1', 'max:500'], sortOrder: 80),
            ],

            self::GROUP_TELEGRAM => [
                // ADR 0060. Telegram notices also need Notifications > "Telegram Notifications Enabled".
                'telegram_bot_token' => self::field(type: 'password', default: null, labelEn: 'Telegram Bot Token', labelAm: 'የቴሌግራም ቦት ቶከን',
                    descriptionEn: 'The token BotFather gives when the bot is created in Telegram. Employees then connect their own Telegram from their profile page.',
                    descriptionAm: 'ቦቱ በቴሌግራም ላይ ሲፈጠር BotFather የሚሰጠው ቶከን። ከዚያ ሠራተኞች ቴሌግራማቸውን ከመገለጫ ገጻቸው ያገናኛሉ።',
                    isEncrypted: true, validationRules: ['nullable', 'string', 'max:255'], sortOrder: 10),
                'telegram_webhook_url' => self::field(type: 'url', default: null, labelEn: 'Telegram Webhook URL', labelAm: 'የቴሌግራም Webhook አድራሻ',
                    descriptionEn: 'Only for a server with a public HTTPS address, and only after `php artisan telegram:webhook set`. Leave blank to use this server\'s own address. Without a webhook the system fetches messages every minute.',
                    descriptionAm: 'የሚያገለግለው ይፋዊ የHTTPS አድራሻ ላለው ሰርቨር ብቻ ነው፤ `php artisan telegram:webhook set` ከተሠራ በኋላ። ባዶ ከተተወ የዚህ ሰርቨር አድራሻ ይወሰዳል። Webhook ከሌለ ሲስተሙ መልእክቶችን በየደቂቃው ያመጣል።',
                    validationRules: ['nullable', 'url', 'max:255'], sortOrder: 30),
                'telegram_timeout_seconds' => self::field(type: 'integer', default: 10, labelEn: 'Telegram Timeout Seconds', labelAm: 'የቴሌግራም ጊዜ ገደብ (ሰከንድ)', validationRules: ['required', 'integer', 'min:1', 'max:120'], sortOrder: 50),
                'telegram_test_chat_id' => self::field(type: 'string', default: null, labelEn: 'Telegram Test Chat ID', labelAm: 'የቴሌግራም የሙከራ ውይይት መለያ',
                    descriptionEn: 'A chat the "Send test" button writes to. The chat must have pressed Start in the bot first.',
                    descriptionAm: 'የሙከራ መልእክት የሚላክበት ውይይት። ውይይቱ በመጀመሪያ በቦቱ ላይ Start መጫን አለበት።',
                    validationRules: ['nullable', 'string', 'max:100'], sortOrder: 60),
            ],

            // Fayda national ID (ADR 0058). Blank values use the server's .env (config/fayda.php).
            self::GROUP_FAYDA => [
                'fayda_enabled' => self::field(type: 'boolean', default: null, labelEn: 'Fayda connection on', labelAm: 'የፋይዳ ግንኙነት ይሠራል', descriptionEn: 'Employees can confirm their identity with Fayda from My Profile. Turn on only after the agreement with the National ID Program and a successful connection check.', descriptionAm: 'ሠራተኞች ማንነታቸውን ከ«የእኔ መገለጫ» በፋይዳ ማረጋገጥ ይችላሉ። ከብሔራዊ መታወቂያ ፕሮግራም ጋር ስምምነት ከተፈጸመና የግንኙነት ፍተሻው ካለፈ በኋላ ብቻ ያብሩት።', validationRules: ['nullable', 'boolean'], sortOrder: 10),
                'fayda_client_id' => self::field(type: 'string', default: null, labelEn: 'Client ID', labelAm: 'የደንበኛ መለያ (Client ID)', descriptionEn: 'The identifier the National ID Program gave this system.', descriptionAm: 'ብሔራዊ መታወቂያ ፕሮግራም ለዚህ ሲስተም የሰጠው መለያ።', validationRules: ['nullable', 'string', 'max:255'], sortOrder: 20),
                'fayda_discovery_url' => self::field(type: 'url', default: null, labelEn: 'Discovery address', labelAm: 'የመግለጫ አድራሻ (Discovery URL)', descriptionEn: 'The address ending in /.well-known/openid-configuration. The other addresses are read from it.', descriptionAm: 'በ /.well-known/openid-configuration የሚያልቀው አድራሻ። ሌሎቹ አድራሻዎች ከእሱ ይነበባሉ።', validationRules: ['nullable', 'url:https', 'max:500'], sortOrder: 30),
                'fayda_key_id' => self::field(type: 'string', default: null, labelEn: 'Key ID', labelAm: 'የቁልፍ መለያ (Key ID)', descriptionEn: 'Only if the National ID Program registered the key under its own ID. Blank: the ID shown with the public key below.', descriptionAm: 'ብሔራዊ መታወቂያ ፕሮግራም ቁልፉን በራሱ መለያ ከመዘገበው ብቻ ይሙሉ። ባዶ ከሆነ ከታች ከሕዝብ ቁልፉ ጋር የሚታየው መለያ ይሠራል።', validationRules: ['nullable', 'string', 'max:255'], sortOrder: 40),
                'fayda_issuer' => self::field(type: 'url', default: null, labelEn: 'Issuer', labelAm: 'አውጪ (Issuer)', descriptionEn: 'Blank: read from the discovery address.', descriptionAm: 'ባዶ ከሆነ ከመግለጫ አድራሻው ይነበባል።', validationRules: ['nullable', 'url:https', 'max:500'], sortOrder: 50),
                'fayda_authorization_endpoint' => self::field(type: 'url', default: null, labelEn: 'Sign-in address', labelAm: 'የመግቢያ አድራሻ', descriptionEn: 'Blank: read from the discovery address.', descriptionAm: 'ባዶ ከሆነ ከመግለጫ አድራሻው ይነበባል።', validationRules: ['nullable', 'url:https', 'max:500'], sortOrder: 60),
                'fayda_token_endpoint' => self::field(type: 'url', default: null, labelEn: 'Token address', labelAm: 'የቶከን አድራሻ', descriptionEn: 'Blank: read from the discovery address.', descriptionAm: 'ባዶ ከሆነ ከመግለጫ አድራሻው ይነበባል።', validationRules: ['nullable', 'url:https', 'max:500'], sortOrder: 70),
                'fayda_userinfo_endpoint' => self::field(type: 'url', default: null, labelEn: 'User information address', labelAm: 'የግለሰብ መረጃ አድራሻ', descriptionEn: 'Blank: read from the discovery address.', descriptionAm: 'ባዶ ከሆነ ከመግለጫ አድራሻው ይነበባል።', validationRules: ['nullable', 'url:https', 'max:500'], sortOrder: 80),
                'fayda_jwks_uri' => self::field(type: 'url', default: null, labelEn: 'Public keys address', labelAm: 'የሕዝብ ቁልፎች አድራሻ', descriptionEn: 'Blank: read from the discovery address.', descriptionAm: 'ባዶ ከሆነ ከመግለጫ አድራሻው ይነበባል።', validationRules: ['nullable', 'url:https', 'max:500'], sortOrder: 90),
                'fayda_claims' => self::field(type: 'string', default: null, labelEn: 'Details asked for', labelAm: 'የሚጠየቁ መረጃዎች', descriptionEn: 'Comma-separated, the least the work needs. Blank: name, gender, birthdate, phone_number, individual_id.', descriptionAm: 'በኮማ የተለዩ፤ ለሥራው የሚያስፈልገው ብቻ። ባዶ ከሆነ፦ name፣ gender፣ birthdate፣ phone_number፣ individual_id።', validationRules: ['nullable', 'string', 'max:500', 'regex:/^[a-z_]+(\s*,\s*[a-z_]+)*$/'], sortOrder: 100),
                'fayda_acr_values' => self::field(type: 'string', default: null, labelEn: 'Ways to confirm', labelAm: 'የማረጋገጫ መንገዶች', descriptionEn: 'Space-separated, as the National ID Program names them. Blank: one-time code, then fingerprint.', descriptionAm: 'በክፍተት የተለዩ፣ ብሔራዊ መታወቂያ ፕሮግራም በሰየማቸው ስሞች። ባዶ ከሆነ፦ በአንድ ጊዜ የሚያገለግል ኮድ፣ ከዚያ በጣት አሻራ።', validationRules: ['nullable', 'string', 'max:500'], sortOrder: 110),
            ],

            self::GROUP_SECURITY => [
                // Password policy (docs/password-security-policy.md). No composition
                // rules and no periodic expiry: NIST SP 800-63B-4 advises against both.
                'password_min_length' => self::field(type: 'integer', default: 8, labelEn: 'Minimum Password Length', labelAm: 'ዝቅተኛ የይለፍ ቃል ርዝመት', descriptionEn: 'At least 8 characters (platform floor). Long passphrases are encouraged.', descriptionAm: 'ቢያንስ 8 ቁምፊዎች (የEUISIS ዝቅተኛ ገደብ)። ረጅም የይለፍ ሐረጎች ይበረታታሉ።', isRequired: true, validationRules: ['required', 'integer', 'min:8', 'max:128'], sortOrder: 10),
                'password_max_length' => self::field(type: 'integer', default: 128, labelEn: 'Maximum Password Length', labelAm: 'ከፍተኛ የይለፍ ቃል ርዝመት', descriptionEn: 'Between 64 and 128 characters. Passwords are never truncated.', descriptionAm: 'ከ64 እስከ 128 ቁምፊዎች። የይለፍ ቃላት አይቆረጡም።', isRequired: true, validationRules: ['required', 'integer', 'min:64', 'max:128'], sortOrder: 11),
                'password_history_count' => self::field(type: 'integer', default: 5, labelEn: 'Password History Count', labelAm: 'የይለፍ ቃል ታሪክ ብዛት', descriptionEn: 'A new password may not match the current one or any of this many previous ones (0-24).', descriptionAm: 'አዲስ የይለፍ ቃል ከአሁኑ ወይም ከዚህ ቁጥር በፊት ከነበሩት ጋር መመሳሰል የለበትም (0-24)።', isRequired: true, validationRules: ['required', 'integer', 'min:0', 'max:24'], sortOrder: 12),
                'password_block_personal_info' => self::field(type: 'boolean', default: true, labelEn: 'Block Personal Information', labelAm: 'የግል መረጃ በይለፍ ቃል ውስጥ አይፈቀድ', descriptionEn: 'Reject passwords containing the holder\'s name, username, email, employee number or phone.', descriptionAm: 'የባለቤቱን ስም፣ የተጠቃሚ ስም፣ ኢሜይል፣ የሠራተኛ ቁጥር ወይም ስልክ የያዙ የይለፍ ቃላትን ውድቅ አድርግ።', validationRules: ['required', 'boolean'], sortOrder: 13),
                'password_block_common' => self::field(type: 'boolean', default: true, labelEn: 'Block Common Passwords', labelAm: 'የተለመዱ የይለፍ ቃላት አይፈቀዱ', descriptionEn: 'Reject common, predictable and service-specific passwords.', descriptionAm: 'የተለመዱ፣ የሚገመቱ እና አገልግሎት-ተኮር የይለፍ ቃላትን ውድቅ አድርግ።', validationRules: ['required', 'boolean'], sortOrder: 14),
                'password_breach_check' => self::field(type: 'boolean', default: true, labelEn: 'Breached Password Check', labelAm: 'የተጋለጡ የይለፍ ቃላት ፍተሻ', descriptionEn: 'Reject passwords found in known data breaches (privacy-preserving range check; the password never leaves the server).', descriptionAm: 'በታወቁ የመረጃ ጥሰቶች ውስጥ የተገኙ የይለፍ ቃላትን ውድቅ ያድርጉ (የይለፍ ቃሉ ከአገልጋዩ አይወጣም)።', validationRules: ['required', 'boolean'], sortOrder: 15),
                'session_timeout_minutes' => self::field(type: 'integer', default: 120, labelEn: 'Session Timeout Minutes', labelAm: 'የክፍለ-ጊዜ ጊዜ ማብቂያ ደቂቃዎች', isRequired: true, validationRules: ['required', 'integer', 'min:5', 'max:1440'], sortOrder: 20),
                'max_upload_size_mb' => self::field(type: 'integer', default: 10, labelEn: 'Max Upload Size MB', labelAm: 'ከፍተኛ የመጫኛ መጠን MB', isRequired: true, validationRules: ['required', 'integer', 'min:1', 'max:50'], sortOrder: 30),
                'maintenance_banner_enabled' => self::field(type: 'boolean', default: false, labelEn: 'Maintenance Banner Enabled', labelAm: 'የጥገና ባነር ነቅቷል', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 50),
                'maintenance_banner_message_en' => self::field(type: 'text', default: null, labelEn: 'Maintenance Banner Message English', labelAm: 'የጥገና ባነር መልዕክት እንግሊዝኛ', isPublic: true, validationRules: ['nullable', 'string', 'max:500'], sortOrder: 60),
                'maintenance_banner_message_am' => self::field(type: 'text', default: null, labelEn: 'Maintenance Banner Message Amharic', labelAm: 'የጥገና ባነር መልዕክት አማርኛ', isPublic: true, validationRules: ['nullable', 'string', 'max:500'], sortOrder: 70),
                'allowed_file_types' => self::field(type: 'multiselect', default: ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx'], labelEn: 'Allowed File Types', labelAm: 'የተፈቀዱ የፋይል ዓይነቶች', options: ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx'], validationRules: ['required', 'array', 'min:1'], sortOrder: 80),
                'allowed_upload_mime_types' => self::field(type: 'multiselect', default: ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], labelEn: 'Allowed Upload MIME Types', labelAm: 'የተፈቀዱ የMIME ዓይነቶች', validationRules: ['required', 'array', 'min:1'], sortOrder: 90),
                'mfa_enabled' => self::field(
                    type: 'boolean',
                    default: true,
                    labelEn: 'Enable MFA',
                    labelAm: 'ባለብዙ ደረጃ ማረጋገጫ (MFA) ሥራ ላይ ይዋል',
                    descriptionEn: 'Master switch for multi-factor authentication enforcement configured below.',
                    descriptionAm: 'ከዚህ በታች ለተዋቀረው የብዙ-ደረጃ ማረጋገጫ አስፈጻሚነት ዋና ማብሪያ።',
                    validationRules: ['required', 'boolean'],
                    sortOrder: 94,
                ),
                'mfa_required_for_all' => self::field(
                    type: 'boolean',
                    default: false,
                    labelEn: 'Require MFA For All Users',
                    labelAm: 'ለሁሉም ተጠቃሚዎች MFA አስፈልግ',
                    descriptionEn: 'When enabled, every user must set up and use MFA regardless of role.',
                    descriptionAm: 'ሲነቃ፣ እያንዳንዱ ተጠቃሚ ሚና ሳይለይ MFA ማዋቀር እና መጠቀም አለበት።',
                    validationRules: ['required', 'boolean'],
                    sortOrder: 96,
                ),
                'mfa_required_role_ids' => self::field(
                    type: 'multiselect',
                    default: [],
                    labelEn: 'Require MFA For Selected Roles',
                    labelAm: 'ለተመረጡ ሚናዎች MFA አስፈልግ',
                    descriptionEn: 'MFA can be enforced globally or only for selected roles.',
                    descriptionAm: 'MFA በአጠቃላይ ወይም ለተመረጡ ሚናዎች ብቻ ማስፈጸም ይቻላል።',
                    validationRules: ['nullable', 'array'],
                    sortOrder: 98,
                ),
                // Legacy admin-only flag. Kept for backward compatibility with
                // existing rows/env; hidden from the settings UI and mapped to
                // config('security.mfa_privileged_roles') during enforcement.
                'require_mfa_for_admins' => self::field(type: 'boolean', default: false, labelEn: 'Require MFA For Admins (Legacy)', labelAm: 'ለአስተዳዳሪዎች MFA አስፈልጋል (የቆየ)', validationRules: ['required', 'boolean'], sortOrder: 100),
                // LEGACY shared default password — read-only, hidden from the
                // settings UI and not accepted on save. Kept only so accounts
                // still on it are forced to change at sign-in and nobody can
                // choose it again (docs/password-security-policy.md, Migration).
                'default_password_enabled' => self::field(type: 'boolean', default: false, labelEn: 'Default Password (Legacy)', labelAm: 'ነባሪ የይለፍ ቃል (የቆየ)', validationRules: ['required', 'boolean'], sortOrder: 101),
                'default_password_hash' => self::field(type: 'password', default: null, labelEn: 'Default Password Hash (Legacy)', labelAm: 'የነባሪ የይለፍ ቃል ሃሽ (የቆየ)', validationRules: ['nullable', 'string'], sortOrder: 102),
                'max_login_attempts' => self::field(type: 'integer', default: 5, labelEn: 'Max Login Attempts', labelAm: 'ከፍተኛ የመግቢያ ሙከራዎች', validationRules: ['required', 'integer', 'min:1', 'max:20'], sortOrder: 110),
                'lockout_minutes' => self::field(type: 'integer', default: 15, labelEn: 'Lockout Minutes', labelAm: 'የመቆለፊያ ደቂቃዎች', validationRules: ['required', 'integer', 'min:1', 'max:1440'], sortOrder: 120),
                'force_https' => self::field(type: 'boolean', default: false, labelEn: 'Force HTTPS', labelAm: 'HTTPS አስገድድ', validationRules: ['required', 'boolean'], sortOrder: 140),
                'audit_retention_days' => self::field(type: 'integer', default: 730, labelEn: 'Audit Retention Days', labelAm: 'የኦዲት ማቆያ ቀናት', validationRules: ['required', 'integer', 'min:30', 'max:3650'], sortOrder: 150),
                'sensitive_export_requires_reason' => self::field(type: 'boolean', default: true, labelEn: 'Sensitive Export Requires Reason', labelAm: 'ስሜታዊ ማውጫ ምክንያት ይፈልጋል', validationRules: ['required', 'boolean'], sortOrder: 160),
                'api_rate_limit_per_minute' => self::field(type: 'integer', default: 120, labelEn: 'API Rate Limit Per Minute', labelAm: 'የAPI ደቂቃ ገደብ', validationRules: ['required', 'integer', 'min:10', 'max:1000'], sortOrder: 170),
                'verification_rate_limit_per_minute' => self::field(type: 'integer', default: 120, labelEn: 'Verification Rate Limit Per Minute', labelAm: 'የማረጋገጫ ደቂቃ ገደብ', validationRules: ['required', 'integer', 'min:10', 'max:1000'], sortOrder: 180),
            ],

            self::GROUP_APPEARANCE => [
                /*
                 * The interface style: a preset of neutrals, card treatment, radii
                 * and elevation (resources/css/app.css, "Interface style presets").
                 * Brand colours and the light/dark theme are separate settings and
                 * apply on top of whichever style is chosen.
                 */
                'ui_style' => self::field(type: 'select', default: 'swiss', labelEn: 'Interface Style', labelAm: 'የገጽታ ቅጥ', descriptionEn: 'The look of the whole interface: Swiss (clean and flat, recommended), Classic (tonal navy cards), Soft UI (raised surfaces) or High contrast (black on white, for low vision). Colours and light/dark mode apply on top.', descriptionAm: 'የመላው ገጽታ መልክ፦ ስዊስ (ንጹህና ጠፍጣፋ፣ የሚመከር)፣ ክላሲክ (በቀለም የተነከሩ ካርዶች)፣ ለስላሳ (ከፍ ያሉ ገጾች) ወይም ከፍተኛ ንጽጽር (ጥቁር በነጭ፣ ለደካማ እይታ)። ቀለሞችና የብርሃን/ጨለማ ሁኔታ በላዩ ይተገበራሉ።', isPublic: true, options: ['swiss', 'classic', 'soft', 'contrast'], validationRules: ['required', 'in:swiss,classic,soft,contrast'], sortOrder: 5),
                'default_theme' => self::field(type: 'select', default: 'system', labelEn: 'Default Theme', labelAm: 'ነባሪ ገጽታ', isPublic: true, options: ['light', 'dark', 'system'], validationRules: ['required', 'in:light,dark,system'], sortOrder: 10),
                'table_density' => self::field(type: 'select', default: 'comfortable', labelEn: 'Table Density', labelAm: 'የሰንጠረዥ ጥግግት', isPublic: true, options: ['compact', 'comfortable', 'spacious'], validationRules: ['required', 'in:compact,comfortable,spacious'], sortOrder: 20),
                'button_style' => self::field(type: 'select', default: 'rounded', labelEn: 'Button Style', labelAm: 'የአዝራር ቅጥ', isPublic: true, options: ['rounded', 'soft', 'square'], validationRules: ['required', 'in:rounded,soft,square'], sortOrder: 30),
                'card_radius' => self::field(type: 'select', default: 'xl', labelEn: 'Card Radius', labelAm: 'የካርድ ክብ መጠን', isPublic: true, options: ['sm', 'md', 'lg', 'xl', '2xl'], validationRules: ['required', 'in:sm,md,lg,xl,2xl'], sortOrder: 40),
                'primary_color' => self::field(type: 'color', default: '#122170', labelEn: 'Primary Color', labelAm: 'ዋና ቀለም', isPublic: true, validationRules: ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], sortOrder: 50),
                'secondary_color' => self::field(type: 'color', default: '#1D3084', labelEn: 'Secondary Color', labelAm: 'ሁለተኛ ቀለም', isPublic: true, validationRules: ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], sortOrder: 60),
                'accent_color' => self::field(type: 'color', default: '#D12908', labelEn: 'Accent Color', labelAm: 'አክሰንት ቀለም', isPublic: true, validationRules: ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], sortOrder: 70),
                /*
                 * Sidebar surface. Label text, icons, borders and hover states
                 * are derived from this colour's luminance at runtime, so any
                 * value stays legible and only this one needs configuring.
                 * In dark mode a light choice is ignored in favour of the dark
                 * surface — see AuthenticatedLayout.
                 */
                'sidebar_color' => self::field(type: 'color', default: '#FFFFFF', labelEn: 'Sidebar Color', labelAm: 'የጎን አሞሌ ቀለም', descriptionEn: 'Background of the main navigation sidebar. Text and icons adjust automatically for contrast.', descriptionAm: 'የዋናው የዳሰሳ ጎን አሞሌ ዳራ። ጽሑፍና አዶዎች ለንጽጽር በራስ-ሰር ይስተካከላሉ።', isPublic: true, validationRules: ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], sortOrder: 75),
                'allow_user_theme_switching' => self::field(type: 'boolean', default: true, labelEn: 'Allow User Theme Switching', labelAm: 'የተጠቃሚ ገጽታ መቀየር ይፈቀድ', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 80),
                'sidebar_compact_default' => self::field(type: 'boolean', default: false, labelEn: 'Sidebar Compact Default', labelAm: 'ነባሪ የጎን አሞሌ ጥቅጥቅ', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 90),
                'show_breadcrumbs' => self::field(type: 'boolean', default: true, labelEn: 'Show Breadcrumbs', labelAm: 'የመንገድ አሻራዎች ይታዩ', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 100),
                'show_language_switcher' => self::field(type: 'boolean', default: true, labelEn: 'Show Language Switcher', labelAm: 'የቋንቋ መቀየሪያ ይታይ', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 110),
                'dashboard_layout' => self::field(type: 'select', default: 'executive', labelEn: 'Dashboard Layout', labelAm: 'የዳሽቦርድ ቅጥ', isPublic: true, options: ['executive', 'compact'], validationRules: ['required', 'in:executive,compact'], sortOrder: 120),
                'dashboard_refresh_seconds' => self::field(type: 'integer', default: 60, labelEn: 'Dashboard Refresh Seconds', labelAm: 'የዳሽቦርድ ማደስ ሰከንዶች', isPublic: true, validationRules: ['required', 'integer', 'min:15', 'max:3600'], sortOrder: 130),
                'enable_ui_animations' => self::field(type: 'boolean', default: true, labelEn: 'Enable UI Animations', labelAm: 'የUI እነማዎች ይንቁ', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 140),
                'sticky_table_headers' => self::field(type: 'boolean', default: true, labelEn: 'Sticky Table Headers', labelAm: 'የሚቆዩ የሰንጠረዥ ራሶች', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 150),
                'default_page_size' => self::field(type: 'integer', default: 25, labelEn: 'Default Page Size', labelAm: 'ነባሪ የገፅ መጠን', isPublic: true, validationRules: ['required', 'integer', 'min:10', 'max:100'], sortOrder: 160),
                'logo_position' => self::field(type: 'select', default: 'start', labelEn: 'Logo Position', labelAm: 'የአርማ ቦታ', isPublic: true, options: ['start', 'center'], validationRules: ['required', 'in:start,center'], sortOrder: 170),
            ],

            self::GROUP_ID_CARDS => [
                'template' => self::field(
                    type: 'select',
                    default: IdCardTemplate::Classic->value,
                    labelEn: 'ID Card Template',
                    labelAm: 'የመታወቂያ ካርድ ንድፍ',
                    descriptionEn: 'Choose the layout used for card previews, printing, and exports.',
                    descriptionAm: 'ለካርድ ቅድመ እይታ፣ ሕትመት እና ወደ ፋይል ማውጣት የሚያገለግለውን ንድፍ ይምረጡ።',
                    isPublic: true,
                    isRequired: true,
                    options: IdCardTemplate::values(),
                    validationRules: ['required', 'in:'.implode(',', IdCardTemplate::values())],
                    sortOrder: 1,
                    templateManaged: true,
                ),
                // Front card — background
                'front_bg_from' => self::field(
                    type: 'color',
                    default: '#1D4ED8',
                    labelEn: 'Front Card Gradient Start',
                    labelAm: 'የፊት ካርድ ቅርጸ ቀለም መጀመሪያ',
                    descriptionEn: 'Starting colour of the front card gradient.',
                    descriptionAm: 'የፊት ካርድ ቀለም ቅርጸት መጀመሪያ ቀለም።',
                    isPublic: true,
                    validationRules: ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                    sortOrder: 10,
                    templateManaged: true,
                ),
                'front_bg_to' => self::field(
                    type: 'color',
                    default: '#1E3A8A',
                    labelEn: 'Front Card Gradient End',
                    labelAm: 'የፊት ካርድ ቅርጸ ቀለም መጨረሻ',
                    descriptionEn: 'Ending colour of the front card gradient.',
                    descriptionAm: 'የፊት ካርድ ቀለም ቅርጸት መጨረሻ ቀለም።',
                    isPublic: true,
                    validationRules: ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                    sortOrder: 20,
                    templateManaged: true,
                ),
                // Front card — typography
                'front_text_primary' => self::field(
                    type: 'color',
                    default: '#FFFFFF',
                    labelEn: 'Front Primary Text Color',
                    labelAm: 'የፊት ካርድ ዋና ጽሑፍ ቀለም',
                    descriptionEn: 'Colour for the employee name and main labels.',
                    descriptionAm: 'ለሠራተኛ ስም እና ዋና ለፊደሎች የሚጠቀም ቀለም።',
                    isPublic: true,
                    validationRules: ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                    sortOrder: 30,
                    templateManaged: true,
                ),
                'front_text_secondary' => self::field(
                    type: 'color',
                    default: '#BFDBFE',
                    labelEn: 'Front Secondary Text Color',
                    labelAm: 'የፊት ካርድ ሁለተኛ ጽሑፍ ቀለም',
                    descriptionEn: 'Colour for job title, department, and field labels.',
                    descriptionAm: 'ለሥራ ማዕረግ፣ ለዲፓርትመንት እና ለፊደል ምልክቶች የሚጠቀም ቀለም።',
                    isPublic: true,
                    validationRules: ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                    sortOrder: 40,
                    templateManaged: true,
                ),
                'front_name_font_size' => self::field(
                    type: 'select',
                    default: 'sm',
                    labelEn: 'Employee Name Font Size',
                    labelAm: 'የሠራተኛ ስም ፊደል መጠን',
                    descriptionEn: 'Font size class for the employee full name on the front card.',
                    descriptionAm: 'የሠራተኛ ሙሉ ስም ፊደል መጠን።',
                    isPublic: true,
                    options: ['xs', 'sm', 'base', 'lg'],
                    validationRules: ['required', 'in:xs,sm,base,lg'],
                    sortOrder: 50,
                    templateManaged: true,
                ),
                'front_label_font_size' => self::field(
                    type: 'select',
                    default: 'xs',
                    labelEn: 'Field Label Font Size',
                    labelAm: 'የፊደል ምልክት ፊደል መጠን',
                    descriptionEn: 'Font size class for field labels (ID, Card No, dates) on the front card.',
                    descriptionAm: 'ለፊደል ምልክቶች (መለያ፣ ካርድ ቁጥር፣ ቀናት) ፊደል መጠን።',
                    isPublic: true,
                    options: ['xs', 'sm'],
                    validationRules: ['required', 'in:xs,sm'],
                    sortOrder: 60,
                    templateManaged: true,
                ),
                /*
                 * Which employee details print, the header logos and the
                 * signature are chosen per template (ID Card Templates), so
                 * there are no system-wide switches for them here.
                 */
                'show_photo' => self::field(type: 'boolean', default: true, labelEn: 'Show Employee Photo', labelAm: 'የሠራተኛ ፎቶ ይታይ', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 111),
                'show_card_number' => self::field(type: 'boolean', default: true, labelEn: 'Show Card Number', labelAm: 'የካርድ ቁጥር ይታይ', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 115),
                'show_qr' => self::field(type: 'boolean', default: true, labelEn: 'Show QR Code', labelAm: 'የQR ኮድ ይታይ', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 124),
                'show_return_notice' => self::field(type: 'boolean', default: true, labelEn: 'Show Return If Found Notice', labelAm: '«ካርዱን ያገኘ ይመልስ» ማስታወሻ ይታይ', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 125),
                /*
                 * Printed small on the back so a citizen can check a card
                 * against the public verification page. The card components
                 * already rendered this, but no setting existed to fill it, so
                 * the line was always blank on every card issued.
                 */
                'verification_url' => self::field(
                    type: 'url',
                    default: '',
                    labelEn: 'Verification URL',
                    labelAm: 'የማረጋገጫ አድራሻ',
                    descriptionEn: 'Printed on the back of the card beneath the QR code, so a holder or checker can verify it without scanning. Leave blank to omit.',
                    descriptionAm: 'በካርዱ ኋላ ከQR ኮድ በታች ይታተማል፤ ሳይቃኝ ማረጋገጥ ያስችላል። ባዶ ከተተወ አይታተምም።',
                    isPublic: true,
                    validationRules: ['nullable', 'url', 'max:255'],
                    sortOrder: 128,
                ),
                // Back card — background
                'back_bg_from' => self::field(
                    type: 'color',
                    default: '#1E293B',
                    labelEn: 'Back Card Gradient Start',
                    labelAm: 'የኋላ ካርድ ቅርጸ ቀለም መጀመሪያ',
                    descriptionEn: 'Starting colour of the back card gradient.',
                    descriptionAm: 'የኋላ ካርድ ቀለም ቅርጸት መጀመሪያ ቀለም።',
                    isPublic: true,
                    validationRules: ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                    sortOrder: 120,
                    templateManaged: true,
                ),
                'back_bg_to' => self::field(
                    type: 'color',
                    default: '#0F172A',
                    labelEn: 'Back Card Gradient End',
                    labelAm: 'የኋላ ካርድ ቅርጸ ቀለም መጨረሻ',
                    descriptionEn: 'Ending colour of the back card gradient.',
                    descriptionAm: 'የኋላ ካርድ ቀለም ቅርጸት መጨረሻ ቀለም።',
                    isPublic: true,
                    validationRules: ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                    sortOrder: 130,
                    templateManaged: true,
                ),
                'back_text_color' => self::field(
                    type: 'color',
                    default: '#94A3B8',
                    labelEn: 'Back Card Text Color',
                    labelAm: 'የኋላ ካርድ ጽሑፍ ቀለም',
                    descriptionEn: 'Main text colour used on the back of the ID card.',
                    descriptionAm: 'በካርዱ ኋላ ላይ ለጽሑፍ የሚጠቀም ዋና ቀለም።',
                    isPublic: true,
                    validationRules: ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                    sortOrder: 140,
                    templateManaged: true,
                ),
                'back_notice_am' => self::field(
                    type: 'text',
                    default: 'ይህን ካርድ ያገኘ ሰው ለሰጪው ቢሮ እንዲመልስ በአክብሮት ይጠየቃል።',
                    labelEn: 'Back Notice (Amharic)',
                    labelAm: 'የኋላ ገጽ ማስታወሻ (አማርኛ)',
                    descriptionEn: 'Notice printed on the back of the ID card (Amharic). Long text wraps onto further lines.',
                    descriptionAm: 'በካርዱ ኋላ ላይ የሚታተም ማስታወሻ (አማርኛ)። ረጅም ጽሑፍ ወደ ቀጣይ መስመሮች ይሸጋገራል።',
                    isPublic: true,
                    validationRules: ['required', 'string', 'max:200'],
                    sortOrder: 165,
                ),
                'back_notice_en' => self::field(
                    type: 'text',
                    default: 'If found, please return to the issuing bureau.',
                    labelEn: 'Back Notice (English)',
                    labelAm: 'የኋላ ገጽ ማስታወሻ (እንግሊዝኛ)',
                    descriptionEn: 'Notice printed on the back of the ID card (English). Long text wraps onto further lines.',
                    descriptionAm: 'በካርዱ ኋላ ላይ የሚታተም ማስታወሻ (እንግሊዝኛ)። ረጅም ጽሑፍ ወደ ቀጣይ መስመሮች ይሸጋገራል።',
                    isPublic: true,
                    validationRules: ['required', 'string', 'max:200'],
                    sortOrder: 170,
                ),
                // Back card — layout options
                'show_magnetic_stripe' => self::field(
                    type: 'boolean',
                    default: true,
                    labelEn: 'Show Magnetic Stripe',
                    labelAm: 'መግነጢሳዊ ጭረት ይታይ',
                    descriptionEn: 'Display the magnetic stripe simulation on the back of the ID card.',
                    descriptionAm: 'በካርዱ ኋላ ላይ የተመስሎ መግነጢሳዊ ጭረት ያሳዩ።',
                    isPublic: true,
                    validationRules: ['required', 'boolean'],
                    sortOrder: 170,
                ),
                'qr_size' => self::field(
                    type: 'select',
                    default: '100',
                    labelEn: 'QR Code Size',
                    labelAm: 'የQR ኮድ መጠን',
                    descriptionEn: 'Pixel size of the QR code on the back of the card. Larger codes scan more reliably; 200 is the maximum the card can hold.',
                    descriptionAm: 'በካርዱ ኋላ ላይ የQR ኮድ ፒክሰል መጠን። ትልቅ ኮድ በቀላሉ ይነበባል፤ 200 ካርዱ የሚይዘው ከፍተኛው መጠን ነው።',
                    isPublic: true,
                    // Capped at 200 to match the clamp in IdCardLayoutSettingsService,
                    // which is the largest the QR box can hold without overflowing.
                    options: ['80', '100', '120', '140', '160', '180', '200'],
                    validationRules: ['required', 'in:80,100,120,140,160,180,200'],
                    sortOrder: 180,
                ),
                'card_padding' => self::field(
                    type: 'select',
                    default: 'normal',
                    labelEn: 'Card Content Padding',
                    labelAm: 'የካርድ ይዘት ፓዲንግ',
                    descriptionEn: 'Inner spacing for the card content areas.',
                    descriptionAm: 'ለካርድ ይዘት አካባቢዎች ያለ ውስጣዊ ክፍተት።',
                    isPublic: true,
                    options: ['compact', 'normal', 'spacious'],
                    validationRules: ['required', 'in:compact,normal,spacious'],
                    sortOrder: 190,
                    templateManaged: true,
                ),
            ],
            self::GROUP_DAILY_ACTIVITY => [
                'enabled' => self::field(type: 'boolean', default: true, labelEn: 'Module Enabled', labelAm: 'ሞጁሉ ነቅቷል', descriptionEn: 'When off, employees cannot register new daily activity and no reminders are sent.', descriptionAm: 'ሲጠፋ ሠራተኞች አዲስ ዕለታዊ እንቅስቃሴ መመዝገብ አይችሉም፤ ማስታወሻም አይላክም።', validationRules: ['required', 'boolean'], sortOrder: 10),
                'require_daily_submission' => self::field(type: 'boolean', default: true, labelEn: 'Require Daily Submission', labelAm: 'ዕለታዊ ማስገባት ግዴታ ነው', descriptionEn: 'Unsubmitted required working days are reported as missing.', descriptionAm: 'ያልቀረቡ የግዴታ የሥራ ቀናት እንደጎደሉ ይመዘገባሉ።', validationRules: ['required', 'boolean'], sortOrder: 20),
                'tracking_start_date' => self::field(type: 'date', default: null, labelEn: 'Tracking Start Date', labelAm: 'ክትትል የሚጀመርበት ቀን', descriptionEn: 'Days before this date are never counted as missing.', descriptionAm: 'ከዚህ ቀን በፊት ያሉ ቀናት እንደጎደሉ አይቆጠሩም።', validationRules: ['nullable', 'date_format:Y-m-d'], sortOrder: 40),
                'submission_deadline' => self::field(type: 'string', default: '18:00', labelEn: 'Submission Deadline', labelAm: 'የማስገቢያ ጊዜ ገደብ', descriptionEn: 'Local time on the activity date. Submissions after it are marked late.', descriptionAm: 'በእንቅስቃሴው ቀን ያለ የአካባቢ ሰዓት። ከዚህ በኋላ የሚገቡ እንደዘገዩ ይመዘገባሉ።', validationRules: ['required', 'date_format:H:i'], sortOrder: 50),
                'reject_late_submission' => self::field(type: 'boolean', default: false, labelEn: 'Reject Late Submissions', labelAm: 'የዘገዩ ማስገቢያዎችን አይቀበሉ', descriptionEn: 'Off: late submissions are accepted and flagged late. On: they are refused.', descriptionAm: 'ሲጠፋ፡ የዘገዩ ይቀበላሉ እና ዘግይተዋል ተብለው ይመዘገባሉ። ሲበራ፡ አይቀበሉም።', validationRules: ['required', 'boolean'], sortOrder: 60),
                'allow_backdated_submission' => self::field(type: 'boolean', default: true, labelEn: 'Allow Backdated Submission', labelAm: 'ወደኋላ ማስገባት ይፈቀድ', descriptionEn: 'Whether employees may register activity for past working days.', descriptionAm: 'ሠራተኞች ላለፉ የሥራ ቀናት እንቅስቃሴ መመዝገብ ይችሉ እንደሆነ።', validationRules: ['required', 'boolean'], sortOrder: 70),
                'max_backdate_days' => self::field(type: 'integer', default: 3, labelEn: 'Maximum Backdate Days', labelAm: 'ከፍተኛ ወደኋላ የሚፈቀዱ ቀናት', descriptionEn: 'Calendar days before today that may still be registered.', descriptionAm: 'ከዛሬ በፊት አሁንም መመዝገብ የሚቻልባቸው የቀን መቁጠሪያ ቀናት።', validationRules: ['required', 'integer', 'min:0', 'max:60'], sortOrder: 80),
                'require_late_reason' => self::field(type: 'boolean', default: true, labelEn: 'Require Late Submission Reason', labelAm: 'የመዘግየት ምክንያት ግዴታ ነው', descriptionEn: 'A day first submitted after the deadline needs a written reason.', descriptionAm: 'ከጊዜ ገደቡ በኋላ ለመጀመሪያ ጊዜ የሚቀርብ ቀን የጽሑፍ ምክንያት ያስፈልገዋል።', validationRules: ['required', 'boolean'], sortOrder: 90),
                'require_output_result' => self::field(type: 'boolean', default: true, labelEn: 'Require Result / Output', labelAm: 'ውጤት ግዴታ ነው', descriptionEn: 'Every activity must state its result before the day can be submitted.', descriptionAm: 'ቀኑ ከመቅረቡ በፊት እያንዳንዱ እንቅስቃሴ ውጤቱን መግለጽ አለበት።', validationRules: ['required', 'boolean'], sortOrder: 100),
                'structured_entry_required' => self::field(type: 'boolean', default: false, labelEn: 'Require Main Task on Every Activity', labelAm: 'በእያንዳንዱ እንቅስቃሴ ዋና ተግባር ግዴታ ነው', descriptionEn: 'On: every activity must be recorded against a main task of the position, measured by its approved standard. Off: other work without a task is also accepted.', descriptionAm: 'ሲበራ፡ እያንዳንዱ እንቅስቃሴ በሥራ መደቡ ዋና ተግባር ላይ ተመዝግቦ በጸደቀው ስታንዳርድ መለካት አለበት። ሲጠፋ፡ ተግባር የሌለው ሌላ ሥራም ይቀበላል።', validationRules: ['required', 'boolean'], sortOrder: 102),
                'task_score_rule' => self::field(type: 'select', default: 'applicable_average', labelEn: 'Main Task Aggregate Rule', labelAm: 'የዋና ተግባር ጥቅል አፈጻጸም ደንብ', descriptionEn: 'With all three dimensions the aggregate is (Quantity + Time + Quality) / 3. With "Average the dimensions the standard measures", a standard measuring fewer dimensions averages the ones it measures. With "Only when quantity, time and quality are all measured", no aggregate is calculated unless all three are measured.', descriptionAm: 'ሦስቱም ሲኖሩ ጥቅሉ (መጠን + ጊዜ + ጥራት) / 3 ነው። «ስታንዳርዱ የሚለካቸውን ልኬቶች አማካይ» ሲመረጥ፣ ጥቂት ልኬቶችን የሚለካ ስታንዳርድ የሚለካቸውን ያማክላል። «መጠን፣ ጊዜ እና ጥራት ሦስቱም ሲለኩ ብቻ» ሲመረጥ፣ ሦስቱም ካልተለኩ ጥቅል አይሰላም።', options: ['applicable_average', 'all_three'], validationRules: ['required', 'in:applicable_average,all_three'], sortOrder: 104),
                'manager_review_required' => self::field(type: 'boolean', default: true, labelEn: 'Manager Review Required', labelAm: 'የኃላፊ ግምገማ ያስፈልጋል', descriptionEn: 'Off: submitted days need no approval and do not appear in review queues.', descriptionAm: 'ሲጠፋ፡ የቀረቡ ቀናት ማጽደቅ አያስፈልጋቸውም፤ በግምገማ ወረፋም አይታዩም።', validationRules: ['required', 'boolean'], sortOrder: 110),
                'notify_on_approval' => self::field(type: 'boolean', default: false, labelEn: 'Notify Employee On Approval', labelAm: 'ሲጸድቅ ሠራተኛውን አሳውቅ', descriptionEn: 'Employees are always told when a day is returned for correction; this adds a notice when it is approved.', descriptionAm: 'ቀኑ ለእርማት ሲመለስ ሠራተኛው ሁልጊዜ ይነገረዋል፤ ይህ ሲጸድቅም ማሳወቂያ ይጨምራል።', validationRules: ['required', 'boolean'], sortOrder: 120),
                'auto_reminder_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Automatic Reminders', labelAm: 'ራስ-ሰር ማስታወሻዎች', descriptionEn: 'Reminds employees once about a required working day that is still unsubmitted, at the reminder time and again the next working morning. Never for leave, holidays or non-working days.', descriptionAm: 'ገና ያልቀረበ የግዴታ የሥራ ቀን ሲኖር በማስታወሻ ሰዓቱ እና በሚቀጥለው የሥራ ቀን ጠዋት አንድ ጊዜ ያስታውሳል። ለፈቃድ፣ ለበዓል ወይም ለሥራ ላልሆኑ ቀናት በጭራሽ አይላክም።', validationRules: ['required', 'boolean'], sortOrder: 130),
                'reminder_time' => self::field(type: 'string', default: '17:00', labelEn: 'End-of-Day Reminder Time', labelAm: 'የቀኑ መጨረሻ ማስታወሻ ሰዓት', descriptionEn: 'Local time after which the same-day reminder is sent. Where working hours are entered for a work week, the reminder is sent when that working day ends instead.', descriptionAm: 'የዕለቱ ማስታወሻ ከሚላክበት በኋላ ያለው የአካባቢ ሰዓት። ለሥራ ሳምንቱ የሥራ ሰዓት በገባበት ቦታ ማስታወሻው የሚላከው የዚያ ቀን የሥራ ሰዓት ሲያበቃ ነው።', validationRules: ['required', 'date_format:H:i'], sortOrder: 140),
                'evidence_attachments_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Evidence Attachments Enabled', labelAm: 'የማስረጃ አባሪዎች ነቅተዋል', descriptionEn: 'Employees may attach documents or images (PDF, Office files, images, CSV, text) to a day while it is editable. Files are private.', descriptionAm: 'ቀኑ ሊስተካከል በሚችልበት ጊዜ ሠራተኞች ሰነዶችን ወይም ምስሎችን ማያያዝ ይችላሉ። ፋይሎቹ የግል ናቸው።', validationRules: ['required', 'boolean'], sortOrder: 150),
                'max_attachment_size_kb' => self::field(type: 'integer', default: 5120, labelEn: 'Maximum Attachment Size (KB)', labelAm: 'ከፍተኛ የአባሪ መጠን (KB)', descriptionEn: 'Per file, between 100 and 20,480 KB (20 MB). Up to 10 files per day.', descriptionAm: 'ለእያንዳንዱ ፋይል፣ ከ100 እስከ 20,480 KB (20 MB)። በአንድ ቀን እስከ 10 ፋይሎች።', validationRules: ['required', 'integer', 'min:100', 'max:20480'], sortOrder: 160),
            ],
            self::GROUP_SERVICE_FEEDBACK => [
                'enabled' => self::field(type: 'boolean', default: true, labelEn: 'Public Feedback Enabled', labelAm: 'የሕዝብ አስተያየት ነቅቷል', descriptionEn: 'Off: every public feedback page shows the unavailable notice. Employee and institution QR codes keep working once it is on again.', descriptionAm: 'ጠፍቶ፦ እያንዳንዱ የሕዝብ አስተያየት ገጽ የማይገኝ ማሳወቂያ ያሳያል። እንደገና ሲበራ የሠራተኛ እና የተቋም QR ኮዶች መሥራታቸውን ይቀጥላሉ።', validationRules: ['required', 'boolean'], sortOrder: 10),
                'allow_attachments' => self::field(type: 'boolean', default: true, labelEn: 'Tip-off and Complaint Evidence', labelAm: 'የጥቆማ እና የቅሬታ ማስረጃ', descriptionEn: 'Whether a public Tip-off or Complaint may carry photo, video, audio or PDF evidence.', descriptionAm: 'የሕዝብ ጥቆማ ወይም ቅሬታ ፎቶ፣ ቪዲዮ፣ ድምፅ ወይም PDF ማስረጃ መያዝ ይችል እንደሆነ።', validationRules: ['required', 'boolean'], sortOrder: 30),
                // Each module's own evidence switch (2026-12-03); unset, it follows `allow_attachments` above, which no page edits any more.
                'suggestion_allow_attachments' => self::field(type: 'boolean', default: null, labelEn: 'Tip-off Evidence', labelAm: 'የጥቆማ ማስረጃ', descriptionEn: 'Whether a public Tip-off may carry photo, video, audio or PDF evidence.', descriptionAm: 'የሕዝብ ጥቆማ ፎቶ፣ ቪዲዮ፣ ድምፅ ወይም PDF ማስረጃ መያዝ ይችል እንደሆነ።', validationRules: ['nullable', 'boolean'], sortOrder: 32),
                'complaint_allow_attachments' => self::field(type: 'boolean', default: null, labelEn: 'Complaint Evidence', labelAm: 'የቅሬታ ማስረጃ', descriptionEn: 'Whether a public complaint may carry photo, video, audio or PDF evidence.', descriptionAm: 'የሕዝብ ቅሬታ ፎቶ፣ ቪዲዮ፣ ድምፅ ወይም PDF ማስረጃ መያዝ ይችል እንደሆነ።', validationRules: ['nullable', 'boolean'], sortOrder: 34),
                'feedback_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Feedback (Rating) Enabled', labelAm: 'አስተያየት (ደረጃ) ነቅቷል', validationRules: ['required', 'boolean'], sortOrder: 40),
                'suggestion_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Tip-offs Enabled', labelAm: 'ጥቆማዎች ነቅተዋል', validationRules: ['required', 'boolean'], sortOrder: 50),
                'complaint_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Complaints Enabled', labelAm: 'ቅሬታዎች ነቅተዋል', validationRules: ['required', 'boolean'], sortOrder: 60),
                'acknowledgement_enabled' => self::field(type: 'boolean', default: false, labelEn: 'E-mail Acknowledgement', labelAm: 'የኢሜይል ማረጋገጫ', descriptionEn: 'Send a receipt by e-mail to a submitter who left an e-mail address. Off until policy says otherwise; SMS is not decided.', descriptionAm: 'ኢሜይል አድራሻ ለተወ አቅራቢ ደረሰኝ በኢሜይል ይላኩ። ፖሊሲው እስኪወስን ድረስ ጠፍቷል፤ SMS አልተወሰነም።', validationRules: ['required', 'boolean'], sortOrder: 70),
                'rate_limit_per_source' => self::field(type: 'integer', default: 10, labelEn: 'Submissions per QR Code (10 minutes)', labelAm: 'በአንድ QR ኮድ ማቅረቦች (10 ደቂቃ)', descriptionEn: 'How many stored submissions one address may send through one QR code in ten minutes; a refused attempt does not count.', descriptionAm: 'አንድ አድራሻ በአንድ QR ኮድ በኩል በአስር ደቂቃ ውስጥ ምን ያህል ማቅረቦች መላክ እንደሚችል።', validationRules: ['required', 'integer', 'min:1', 'max:100'], sortOrder: 80),
                'rate_limit_per_ip' => self::field(type: 'integer', default: 30, labelEn: 'Submissions per Address (10 minutes)', labelAm: 'በአንድ አድራሻ ማቅረቦች (10 ደቂቃ)', descriptionEn: 'How many stored submissions one address may send through any QR codes in ten minutes; whole offices and mobile networks can share one address.', descriptionAm: 'አንድ አድራሻ በማንኛውም QR ኮዶች በኩል በአስር ደቂቃ ውስጥ ምን ያህል ማቅረቦች መላክ እንደሚችል።', validationRules: ['required', 'integer', 'min:1', 'max:500'], sortOrder: 90),
                // Executive Situation Room rules (docs/situation-room-metrics.md). Empty = the rule is off:
                // nothing is called overdue, a spike or repeated until the institution sets a policy.
                'sla_days_feedback' => self::field(type: 'integer', default: null, labelEn: 'Response Time for Feedback (days)', labelAm: 'የአስተያየት ምላሽ ጊዜ (ቀናት)', descriptionEn: 'After this many days an unresolved feedback counts as overdue. Empty: no deadline.', descriptionAm: 'ከእነዚህ ቀናት በኋላ ያልተፈታ አስተያየት ጊዜው እንዳለፈ ይቆጠራል። ባዶ፦ ገደብ የለም።', validationRules: ['nullable', 'integer', 'min:1', 'max:365'], sortOrder: 100),
                'sla_days_suggestion' => self::field(type: 'integer', default: null, labelEn: 'Response Time for Tip-offs (days)', labelAm: 'የጥቆማ ምላሽ ጊዜ (ቀናት)', descriptionEn: 'After this many days an unresolved Tip-off counts as overdue. Empty: no deadline.', descriptionAm: 'ከእነዚህ ቀናት በኋላ ያልተፈታ ጥቆማ ጊዜው እንዳለፈ ይቆጠራል። ባዶ፦ ገደብ የለም።', validationRules: ['nullable', 'integer', 'min:1', 'max:365'], sortOrder: 110),
                'sla_days_complaint' => self::field(type: 'integer', default: null, labelEn: 'Response Time for Complaints (days)', labelAm: 'የቅሬታ ምላሽ ጊዜ (ቀናት)', descriptionEn: 'After this many days an unresolved complaint counts as overdue. Empty: no deadline.', descriptionAm: 'ከእነዚህ ቀናት በኋላ ያልተፈታ ቅሬታ ጊዜው እንዳለፈ ይቆጠራል። ባዶ፦ ገደብ የለም።', validationRules: ['nullable', 'integer', 'min:1', 'max:365'], sortOrder: 120),
                'spike_threshold_percent' => self::field(type: 'integer', default: null, labelEn: 'Increase Alert (%)', labelAm: 'የጭማሪ ማሳወቂያ (%)', descriptionEn: 'Flag a submission type or category that grows by at least this percentage against the previous period. Empty: off.', descriptionAm: 'ካለፈው ጊዜ ጋር ሲነጻጸር ቢያንስ በዚህ መቶኛ የጨመረ የማቅረቢያ ዓይነት ወይም ምድብ ይጠቆማል። ባዶ፦ ጠፍቷል።', validationRules: ['nullable', 'integer', 'min:1', 'max:1000'], sortOrder: 130),
                'spike_minimum_count' => self::field(type: 'integer', default: null, labelEn: 'Increase Alert Minimum Count', labelAm: 'የጭማሪ ማሳወቂያ ዝቅተኛ ብዛት', descriptionEn: 'Ignore increases smaller than this many submissions, so two becoming four is not an alert. Empty: 1.', descriptionAm: 'ከዚህ ብዛት ያነሰ ጭማሪ አይቆጠርም፤ ሁለት አራት መሆኑ ማሳወቂያ እንዳይሆን። ባዶ፦ 1።', validationRules: ['nullable', 'integer', 'min:1', 'max:10000'], sortOrder: 140),
                // ADR 0035: the complaint appeal periods. Empty: no period is assumed; the owner sets them.
                'complaint_appeal_days' => self::field(type: 'integer', default: null, labelEn: 'Appeal Period for Complaints (days)', labelAm: 'የቅሬታ ይግባኝ ማቅረቢያ ጊዜ (ቀናት)', descriptionEn: 'Days a complainant has, after a decision, to accept it or appeal to the next stage. When it passes without an answer the complaint closes. Empty: the appeal stays open until the complaint is closed.', descriptionAm: 'ቅሬታ አቅራቢው ውሳኔ ከተሰጠው በኋላ ለመቀበል ወይም ወደ ቀጣዩ ደረጃ ይግባኝ ለማለት ያሉት ቀናት። ጊዜው ምላሽ ሳይሰጥ ካለፈ ቅሬታው ይዘጋል። ባዶ፦ ቅሬታው እስኪዘጋ ይግባኝ ክፍት ነው።', validationRules: ['nullable', 'integer', 'min:1', 'max:365'], sortOrder: 160),
                'complaint_appeal_response_days' => self::field(type: 'integer', default: null, labelEn: 'Decision Time for Appeals (days)', labelAm: 'የአቤቱታ ውሳኔ መስጫ ጊዜ (ቀናት)', descriptionEn: 'Days the appeal committee or the head of the institution has to decide an appeal. Empty: no deadline.', descriptionAm: 'አቤቱታ ሰሚ ኮሚቴው ወይም የተቋሙ ኃላፊ በአቤቱታ ላይ ውሳኔ የሚሰጥበት ቀናት። ባዶ፦ ገደብ የለም።', validationRules: ['nullable', 'integer', 'min:1', 'max:365'], sortOrder: 170),
                'repeat_threshold_count' => self::field(type: 'integer', default: null, labelEn: 'Repeated Submissions Alert', labelAm: 'የተደጋገሙ ማቅረቦች ማሳወቂያ', descriptionEn: 'Flag an institution with at least this many unresolved submissions in one category during the period. Empty: off.', descriptionAm: 'በጊዜው ውስጥ በአንድ ምድብ ቢያንስ ይህን ያህል ያልተፈቱ ማቅረቦች ያሉት ተቋም ይጠቆማል። ባዶ፦ ጠፍቷል።', validationRules: ['nullable', 'integer', 'min:2', 'max:10000'], sortOrder: 150),
            ],
            self::GROUP_COMMUNICATION => [
                'communication_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Communication Enabled', labelAm: 'ኮሙኒኬሽን ይሠራል', descriptionEn: 'Off: the Communication module is closed for everyone; nothing is deleted.', descriptionAm: 'ሲጠፋ፦ የኮሙኒኬሽን ሞጁል ለሁሉም ይዘጋል፤ ምንም አይሰረዝም።', validationRules: ['required', 'boolean'], sortOrder: 10),
                'communication_scope_default' => self::field(type: 'select', default: 'OWN_ORGANIZATION', labelEn: 'Employee Directory Scope', labelAm: 'የሠራተኛ ማውጫ ወሰን', descriptionEn: 'Whom an employee can find and start a conversation with: their own organization, their organization and everything under it, the organizations they are assigned to manage, or the whole city.', descriptionAm: 'ሠራተኛው ማንን ፈልጎ ማግኘትና ውይይት መጀመር እንደሚችል፦ የራሱ ተቋም፣ ተቋሙና ከሥሩ ያሉት፣ እንዲያስተዳድር የተመደበባቸው ተቋማት ወይም መላው ከተማ።', options: ['OWN_ORGANIZATION', 'OWN_SUBTREE', 'ASSIGNED_ORGANIZATION_SCOPES', 'CITY_WIDE'], validationRules: ['required', 'in:OWN_ORGANIZATION,OWN_SUBTREE,ASSIGNED_ORGANIZATION_SCOPES,CITY_WIDE'], sortOrder: 20),
                'allow_employee_groups' => self::field(type: 'boolean', default: true, labelEn: 'Employees May Create Groups', labelAm: 'ሠራተኞች ቡድን መፍጠር ይችላሉ', descriptionEn: 'Lets holders of the group permission create private groups.', descriptionAm: 'የቡድን ፈቃድ ያላቸው የግል ቡድን እንዲፈጥሩ ያስችላል።', validationRules: ['required', 'boolean'], sortOrder: 30),
                'allow_employee_channels' => self::field(type: 'boolean', default: false, labelEn: 'Employees May Create Channels', labelAm: 'ሠራተኞች ቻናል መፍጠር ይችላሉ', descriptionEn: 'Off: only holders of the channel permission in scope create channels.', descriptionAm: 'ሲጠፋ፦ ቻናል የሚፈጥሩት በወሰናቸው የቻናል ፈቃድ ያላቸው ብቻ ናቸው።', validationRules: ['required', 'boolean'], sortOrder: 40),
                'allow_message_editing' => self::field(type: 'boolean', default: true, labelEn: 'Allow Message Editing', labelAm: 'መልዕክት ማስተካከል ይፈቀዳል', descriptionEn: 'Lets senders edit their own messages inside the edit window.', descriptionAm: 'ላኪዎች በማስተካከያ ጊዜ ውስጥ የራሳቸውን መልዕክት እንዲያስተካክሉ ያስችላል።', validationRules: ['required', 'boolean'], sortOrder: 50),
                'message_edit_window_minutes' => self::field(type: 'integer', default: 15, labelEn: 'Edit Window (minutes)', labelAm: 'የማስተካከያ ጊዜ (ደቂቃ)', descriptionEn: 'How long after sending a message may be edited (0 to 10,080).', descriptionAm: 'መልዕክት ከተላከ በኋላ ሊስተካከል የሚችልበት ጊዜ (ከ0 እስከ 10,080)።', validationRules: ['required', 'integer', 'min:0', 'max:10080'], sortOrder: 60),
                'allow_message_deletion' => self::field(type: 'boolean', default: true, labelEn: 'Allow Message Deletion', labelAm: 'መልዕክት መሰረዝ ይፈቀዳል', descriptionEn: 'Lets senders delete their own messages inside the delete window. Deleted messages are kept for retention but no longer shown.', descriptionAm: 'ላኪዎች በመሰረዣ ጊዜ ውስጥ የራሳቸውን መልዕክት እንዲሰርዙ ያስችላል። የተሰረዙ መልዕክቶች ለማቆያ ይቀመጣሉ፤ ግን አይታዩም።', validationRules: ['required', 'boolean'], sortOrder: 70),
                'message_delete_window_minutes' => self::field(type: 'integer', default: 60, labelEn: 'Delete Window (minutes)', labelAm: 'የመሰረዣ ጊዜ (ደቂቃ)', descriptionEn: 'How long after sending a message may be deleted by its sender (0 to 10,080).', descriptionAm: 'መልዕክት ከተላከ በኋላ በላኪው ሊሰረዝ የሚችልበት ጊዜ (ከ0 እስከ 10,080)።', validationRules: ['required', 'integer', 'min:0', 'max:10080'], sortOrder: 80),
                'allow_message_forwarding' => self::field(type: 'boolean', default: true, labelEn: 'Allow Forwarding', labelAm: 'ማስተላለፍ ይፈቀዳል', descriptionEn: 'Lets members forward a message to another conversation they belong to.', descriptionAm: 'አባላት መልዕክትን አባል ወደሆኑበት ሌላ ውይይት እንዲያስተላልፉ ያስችላል።', validationRules: ['required', 'boolean'], sortOrder: 90),
                'allow_read_receipts' => self::field(type: 'boolean', default: true, labelEn: 'Read Receipts', labelAm: 'የንባብ ማረጋገጫ', descriptionEn: 'Shows when a message was read in direct conversations and small groups.', descriptionAm: 'በቀጥታ ውይይቶችና በትንሽ ቡድኖች መልዕክት መቼ እንደተነበበ ያሳያል።', validationRules: ['required', 'boolean'], sortOrder: 100),
                'allow_presence' => self::field(type: 'boolean', default: true, labelEn: 'Online Status', labelAm: 'በመስመር ላይ መሆን', descriptionEn: 'Shows who is online, for people who allow it in their own settings.', descriptionAm: 'በራሳቸው ቅንብር ለፈቀዱ ሰዎች በመስመር ላይ መሆናቸውን ያሳያል።', validationRules: ['required', 'boolean'], sortOrder: 110),
                'allow_last_seen' => self::field(type: 'boolean', default: true, labelEn: 'Last Seen', labelAm: 'ለመጨረሻ ጊዜ የታየበት', descriptionEn: 'Shows when someone was last active, for people who allow it.', descriptionAm: 'ለፈቀዱ ሰዎች ለመጨረሻ ጊዜ መቼ ንቁ እንደነበሩ ያሳያል።', validationRules: ['required', 'boolean'], sortOrder: 120),
                'max_attachment_size_kb' => self::field(type: 'integer', default: 10240, labelEn: 'Maximum Attachment Size (KB)', labelAm: 'ከፍተኛ የፋይል መጠን (KB)', descriptionEn: 'Largest file that may be attached (64 to 51,200 KB).', descriptionAm: 'ሊያያዝ የሚችል ትልቁ ፋይል (ከ64 እስከ 51,200 KB)።', validationRules: ['required', 'integer', 'min:64', 'max:51200'], sortOrder: 130),
                'allowed_attachment_types' => self::field(type: 'multiselect', default: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg'], labelEn: 'Allowed Attachment Types', labelAm: 'የተፈቀዱ የፋይል ዓይነቶች', descriptionEn: 'File types members may attach. The content is checked, not only the name.', descriptionAm: 'አባላት ሊያያይዟቸው የሚችሉ የፋይል ዓይነቶች። ስሙ ብቻ ሳይሆን ይዘቱም ይረጋገጣል።', options: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg', 'webp', 'txt', 'csv'], validationRules: ['required', 'array', 'min:1'], sortOrder: 140),
                'enable_attachment_scanning' => self::field(type: 'boolean', default: false, labelEn: 'Scan Attachments', labelAm: 'ፋይሎችን ይፈትሹ', descriptionEn: 'On: a file is held until the configured scanner marks it clean. Needs a scanner to be configured.', descriptionAm: 'ሲበራ፦ የተዋቀረው መፈተሻ ንጹሕ እስኪለው ድረስ ፋይሉ ይቆያል። መፈተሻ መዋቀር አለበት።', validationRules: ['required', 'boolean'], sortOrder: 150),
                'retention_days' => self::field(type: 'integer', default: null, labelEn: 'Message Retention (days)', labelAm: 'የመልዕክት ማቆያ (ቀናት)', descriptionEn: 'Deleted messages older than this are permanently removed. Blank: keep everything (no policy).', descriptionAm: 'ከዚህ በላይ የቆዩ የተሰረዙ መልዕክቶች በቋሚነት ይወገዳሉ። ባዶ፦ ሁሉም ይቀመጣል (ፖሊሲ የለም)።', validationRules: ['nullable', 'integer', 'min:30', 'max:36500'], sortOrder: 160),
                'announcement_retention_days' => self::field(type: 'integer', default: null, labelEn: 'Announcement Retention (days)', labelAm: 'የማስታወቂያ ማቆያ (ቀናት)', descriptionEn: 'Expired or cancelled announcements older than this are archived. Blank: keep everything.', descriptionAm: 'ከዚህ በላይ የቆዩ ጊዜያቸው ያለፈ ወይም የተሰረዙ ማስታወቂያዎች ወደ ማህደር ይገባሉ። ባዶ፦ ሁሉም ይቀመጣል።', validationRules: ['nullable', 'integer', 'min:30', 'max:36500'], sortOrder: 170),
                'email_urgent_announcements' => self::field(type: 'boolean', default: false, labelEn: 'E-mail Urgent Announcements', labelAm: 'አስቸኳይ ማስታወቂያዎችን በኢሜይል ይላኩ', descriptionEn: 'Urgent and emergency announcements are also e-mailed to readers who allow it. Normal chat never sends e-mail.', descriptionAm: 'አስቸኳይና የድንገተኛ ማስታወቂያዎች ለፈቀዱ አንባቢዎች በኢሜይልም ይላካሉ። መደበኛ ውይይት ኢሜይል አይልክም።', validationRules: ['required', 'boolean'], sortOrder: 180),
                'sms_emergency_announcements' => self::field(type: 'boolean', default: false, labelEn: 'SMS Emergency Announcements', labelAm: 'የድንገተኛ ማስታወቂያዎችን በSMS ይላኩ', descriptionEn: 'Emergency announcements are also sent by SMS where SMS is configured and the reader allows it.', descriptionAm: 'SMS በተዋቀረበትና አንባቢው በፈቀደበት የድንገተኛ ማስታወቂያዎች በSMSም ይላካሉ።', validationRules: ['required', 'boolean'], sortOrder: 190),
                'break_glass_max_hours' => self::field(type: 'integer', default: 24, labelEn: 'Investigation Access Limit (hours)', labelAm: 'የምርመራ ፈቃድ ገደብ (ሰዓት)', descriptionEn: 'The longest an approved investigation may read private conversations (1 to 72 hours). Each approval may be shorter.', descriptionAm: 'የጸደቀ ምርመራ የግል ውይይቶችን ማንበብ የሚችልበት ረጅሙ ጊዜ (ከ1 እስከ 72 ሰዓት)። እያንዳንዱ ፈቃድ ከዚህ ሊያጥር ይችላል።', validationRules: ['required', 'integer', 'min:1', 'max:72'], sortOrder: 200),
            ],
            self::GROUP_SITUATION_ROOM => [
                'default_period' => self::field(type: 'select', default: 'month', labelEn: 'Default Period', labelAm: 'ነባሪ ጊዜ', descriptionEn: 'The period a Situation Room view opens with.', descriptionAm: 'የሁኔታ መከታተያ ገጽ ሲከፈት የሚያሳየው ጊዜ።', options: ['today', 'week', 'month', 'quarter', 'year'], validationRules: ['required', 'in:today,week,month,quarter,year'], sortOrder: 10),
                'top_n' => self::field(type: 'integer', default: 10, labelEn: 'Items per Breakdown', labelAm: 'በአንድ ዝርዝር የሚታዩ', descriptionEn: 'How many rows a breakdown chart shows before grouping the rest as Other (5 to 50).', descriptionAm: 'አንድ የዝርዝር ሠንጠረዥ ቀሪውን በ«ሌሎች» ከማሰባሰቡ በፊት የሚያሳያቸው ረድፎች (ከ5 እስከ 50)።', validationRules: ['required', 'integer', 'min:5', 'max:50'], sortOrder: 20),
                'cache_seconds' => self::field(type: 'integer', default: 300, labelEn: 'Aggregate Cache (seconds)', labelAm: 'የድምር መረጃ ማቆያ (ሰከንድ)', descriptionEn: 'How long a computed view is reused before it is recomputed (0 to 3,600). Every view shows when it was computed.', descriptionAm: 'የተሰላ ገጽ እንደገና ከመሰላቱ በፊት የሚቆይበት ጊዜ (ከ0 እስከ 3,600)። እያንዳንዱ ገጽ የተሰላበትን ጊዜ ያሳያል።', validationRules: ['required', 'integer', 'min:0', 'max:3600'], sortOrder: 30),
                'small_cell_threshold' => self::field(type: 'integer', default: 5, labelEn: 'Small-Group Privacy Threshold', labelAm: 'የትንሽ ቡድን ግላዊነት ወሰን', descriptionEn: 'Counts from 1 up to this number minus one are shown as "fewer than N" where a count could point to a person (1 to 20; 1 turns it off).', descriptionAm: 'አንድን ሰው ሊጠቁም በሚችልበት ቦታ ከ1 እስከ ይህ ቁጥር ሲቀነስ አንድ ያሉ ቁጥሮች «ከN ያነሰ» ተብለው ይታያሉ (ከ1 እስከ 20፤ 1 ያጠፋዋል)።', validationRules: ['required', 'integer', 'min:1', 'max:20'], sortOrder: 40),
                'wall_refresh_seconds' => self::field(type: 'integer', default: 300, labelEn: 'Wall Mode Refresh (seconds)', labelAm: 'የግድግዳ ማሳያ ማደሻ (ሰከንድ)', descriptionEn: 'How often a wall display reloads its aggregates (60 to 3,600).', descriptionAm: 'የግድግዳ ማሳያ ድምር መረጃውን የሚያድስበት ድግግሞሽ (ከ60 እስከ 3,600)።', validationRules: ['required', 'integer', 'min:60', 'max:3600'], sortOrder: 50),
                'wall_rotation_seconds' => self::field(type: 'integer', default: 30, labelEn: 'Wall Mode Rotation (seconds)', labelAm: 'የግድግዳ ማሳያ መቀያየሪያ (ሰከንድ)', descriptionEn: 'How long each wall screen stays before the next (10 to 600).', descriptionAm: 'እያንዳንዱ የግድግዳ ማሳያ ገጽ ወደሚቀጥለው ከመሸጋገሩ በፊት የሚቆይበት ጊዜ (ከ10 እስከ 600)።', validationRules: ['required', 'integer', 'min:10', 'max:600'], sortOrder: 60),
                'complaint_open_days' => self::field(type: 'integer', default: null, labelEn: 'Attention: Complaint Open (days)', labelAm: 'ትኩረት፦ ክፍት ቅሬታ (ቀናት)', descriptionEn: 'A public complaint still open after this many days is counted for attention. Blank: not configured.', descriptionAm: 'ከዚህ የቀናት ብዛት በኋላ ክፍት ሆኖ የቀረ የሕዝብ ቅሬታ ለትኩረት ይቆጠራል። ባዶ፦ አልተዋቀረም።', validationRules: ['nullable', 'integer', 'min:1', 'max:365'], sortOrder: 100),
                'tip_off_unassigned_days' => self::field(type: 'integer', default: null, labelEn: 'Attention: Tip-off Not Assigned (days)', labelAm: 'ትኩረት፦ ያልተመደበ ጥቆማ (ቀናት)', descriptionEn: 'A Tip-off still without a handler after this many days is counted for attention. Blank: not configured.', descriptionAm: 'ከዚህ የቀናት ብዛት በኋላ ተቀባይ ያልተመደበለት ጥቆማ ለትኩረት ይቆጠራል። ባዶ፦ አልተዋቀረም።', validationRules: ['nullable', 'integer', 'min:1', 'max:365'], sortOrder: 110),
                'daily_review_backlog_days' => self::field(type: 'integer', default: null, labelEn: 'Attention: Daily Activity Awaiting Review (days)', labelAm: 'ትኩረት፦ ግምገማ የሚጠብቅ የዕለት ተግባር (ቀናት)', descriptionEn: 'A submitted day still awaiting review after this many days is counted for attention. Blank: not configured.', descriptionAm: 'ከዚህ የቀናት ብዛት በኋላ ግምገማ የሚጠብቅ የቀረበ ቀን ለትኩረት ይቆጠራል። ባዶ፦ አልተዋቀረም።', validationRules: ['nullable', 'integer', 'min:1', 'max:90'], sortOrder: 120),
                'field_work_overdue_hours' => self::field(type: 'integer', default: null, labelEn: 'Attention: Field Work Past Return (hours)', labelAm: 'ትኩረት፦ የመመለሻ ጊዜው ያለፈ የመስክ ሥራ (ሰዓታት)', descriptionEn: 'Field work still in the field this many hours after its expected return is counted for attention. Blank: not configured.', descriptionAm: 'ከሚጠበቀው የመመለሻ ጊዜ ይህን ያህል ሰዓት በኋላ በመስክ ላይ ያለ ሥራ ለትኩረት ይቆጠራል። ባዶ፦ አልተዋቀረም።', validationRules: ['nullable', 'integer', 'min:1', 'max:720'], sortOrder: 130),
                'vacancy_rate_percent' => self::field(type: 'integer', default: null, labelEn: 'Attention: Vacancy Rate (%)', labelAm: 'ትኩረት፦ የክፍት ቦታ መጠን (%)', descriptionEn: 'An organization whose approved positions are vacant at or above this rate is counted for attention. Blank: not configured.', descriptionAm: 'የጸደቁ የሥራ መደቦቹ በዚህ መጠን ወይም ከዚያ በላይ ክፍት የሆኑ ተቋም ለትኩረት ይቆጠራል። ባዶ፦ አልተዋቀረም።', validationRules: ['nullable', 'integer', 'min:1', 'max:100'], sortOrder: 140),
                'grievance_overdue_days' => self::field(type: 'integer', default: null, labelEn: 'Attention: Grievance Past Its Time Limit (days)', labelAm: 'ትኩረት፦ የጊዜ ገደቡ ያለፈ የሠራተኛ ቅሬታ (ቀናት)', descriptionEn: 'A grievance whose current stage is still open this many days after its own time limit is counted for attention. Blank: not configured.', descriptionAm: 'አሁን ያለበት ደረጃ የጊዜ ገደቡ ካለፈ ከዚህ የቀናት ብዛት በኋላ ያልተጠናቀቀ ቅሬታ ለትኩረት ይቆጠራል። ባዶ፦ አልተዋቀረም።', validationRules: ['nullable', 'integer', 'min:1', 'max:365'], sortOrder: 145),
                'leave_pending_days' => self::field(type: 'integer', default: null, labelEn: 'Attention: Leave Request Undecided (days)', labelAm: 'ትኩረት፦ ውሳኔ ያላገኘ የፈቃድ ጥያቄ (ቀናት)', descriptionEn: 'A leave request still waiting for a decision after this many days is counted for attention. Blank: not configured.', descriptionAm: 'ከዚህ የቀናት ብዛት በኋላ ውሳኔ ያላገኘ የፈቃድ ጥያቄ ለትኩረት ይቆጠራል። ባዶ፦ አልተዋቀረም።', validationRules: ['nullable', 'integer', 'min:1', 'max:90'], sortOrder: 150),
                'report_missing_days' => self::field(type: 'integer', default: null, labelEn: 'Attention: Report Not Submitted (days)', labelAm: 'ትኩረት፦ ያልቀረበ ሪፖርት (ቀናት)', descriptionEn: 'A required report with nothing submitted this many days after its due date is counted for attention. Blank: not configured.', descriptionAm: 'የማቅረቢያ ቀኑ ካለፈ ከዚህ የቀናት ብዛት በኋላ ያልቀረበ ሪፖርት ለትኩረት ይቆጠራል። ባዶ፦ አልተዋቀረም።', validationRules: ['nullable', 'integer', 'min:1', 'max:365'], sortOrder: 170),
            ],
            // Addis One Intelligence (docs/intelligence-architecture.md). A provider key saved here is encrypted
            // and wins over the environment's (ADR 0041); every detection limit is nullable and OFF when blank.
            self::GROUP_INTELLIGENCE => [
                'ai_enabled' => self::field(type: 'boolean', default: false, labelEn: 'AI Explanations', labelAm: 'የሰው ሠራሽ ብልህነት ማብራሪያዎች', descriptionEn: 'Let the configured AI provider explain detected signals, incidents and insights. Deterministic figures never depend on it.', descriptionAm: 'የተዋቀረው የሰው ሠራሽ ብልህነት አቅራቢ የተገኙ ምልክቶችን፣ ክስተቶችን እና ግንዛቤዎችን እንዲያብራራ ይፈቅዳል። የተሰሉ ቁጥሮች በእሱ ላይ አይመሠረቱም።', validationRules: ['boolean'], sortOrder: 10),
                'ai_provider' => self::field(type: 'select', default: 'none', labelEn: 'AI Provider', labelAm: 'የሰው ሠራሽ ብልህነት አቅራቢ', descriptionEn: 'The company or server that answers AI requests. Changing it removes the saved key, so a key is never sent to another provider.', descriptionAm: 'የሰው ሠራሽ ብልህነት ጥያቄዎችን የሚመልሰው ድርጅት ወይም አገልጋይ። ሲቀየር የተቀመጠው ቁልፍ ይሰረዛል፤ በዚህም ቁልፉ ለሌላ አቅራቢ አይላክም።', options: AiProviderCatalog::keys(), validationRules: ['required', 'in:'.implode(',', AiProviderCatalog::keys())], sortOrder: 20),
                'ai_api_key' => self::field(type: 'password', default: null, labelEn: 'API Key', labelAm: 'የAPI ቁልፍ', descriptionEn: 'The key the provider issued. It is stored encrypted and never shown again. Blank: the key in the server environment is used. Ollama and most local servers need none.', descriptionAm: 'አቅራቢው የሰጠው ቁልፍ። ተመስጥሮ ይቀመጣል፤ ዳግመኛ አይታይም። ባዶ ከሆነ በአገልጋዩ አካባቢ ውቅር ያለው ቁልፍ ጥቅም ላይ ይውላል። Ollama እና አብዛኞቹ በዚሁ ማሽን የሚሠሩ አገልጋዮች ቁልፍ አያስፈልጋቸውም።', isEncrypted: true, validationRules: ['nullable', 'string', 'max:500'], sortOrder: 22),
                'ai_base_url' => self::field(type: 'string', default: null, labelEn: 'Endpoint', labelAm: 'የመዳረሻ አድራሻ', descriptionEn: 'Needed for Azure OpenAI (the resource address) and for a custom compatible server. Blank: the provider\'s usual address. Plain http is accepted only for a server on this machine or the local network.', descriptionAm: 'ለAzure OpenAI (የሀብቱ አድራሻ) እና ለሌላ ተስማሚ አገልጋይ ያስፈልጋል። ባዶ ከሆነ የአቅራቢው የተለመደ አድራሻ ጥቅም ላይ ይውላል። ያልተመሰጠረ http የሚፈቀደው በዚሁ ማሽን ወይም በአካባቢው አውታረ መረብ ላለ አገልጋይ ብቻ ነው።', validationRules: ['nullable', 'string', 'max:255', 'url:http,https'], sortOrder: 24),
                'ai_model' => self::field(type: 'string', default: null, labelEn: 'Model', labelAm: 'ሞዴል', descriptionEn: 'The model the provider runs, for example the one chosen from "Load models". For Azure OpenAI, the deployment name. Blank: the model in the server environment.', descriptionAm: 'አቅራቢው የሚያሠራው ሞዴል፤ ለምሳሌ ከ«ሞዴሎችን አምጣ» የተመረጠው። ለAzure OpenAI የስምሪቱ (deployment) ስም። ባዶ ከሆነ በአገልጋዩ አካባቢ ውቅር ያለው ሞዴል።', validationRules: ['nullable', 'string', 'max:120'], sortOrder: 30),
                'ai_timeout_seconds' => self::field(type: 'integer', default: 20, labelEn: 'AI Timeout (seconds)', labelAm: 'የሰው ሠራሽ ብልህነት የጊዜ ገደብ (ሰከንድ)', descriptionEn: 'How long one AI request may take before it is abandoned (5 to 120).', descriptionAm: 'አንድ የሰው ሠራሽ ብልህነት ጥያቄ ከመተው በፊት ሊወስድ የሚችለው ጊዜ (ከ5 እስከ 120)።', validationRules: ['required', 'integer', 'min:5', 'max:120'], sortOrder: 40),
                'ai_max_input_chars' => self::field(type: 'integer', default: 12000, labelEn: 'AI Input Limit (characters)', labelAm: 'የሰው ሠራሽ ብልህነት ግብዓት ገደብ (ፊደላት)', descriptionEn: 'The most text one AI request may carry after redaction and minimisation (1,000 to 200,000).', descriptionAm: 'ከመደበቅ እና ከመቀነስ በኋላ አንድ የሰው ሠራሽ ብልህነት ጥያቄ ሊይዝ የሚችለው ከፍተኛ ጽሑፍ (ከ1,000 እስከ 200,000)።', validationRules: ['required', 'integer', 'min:1000', 'max:200000'], sortOrder: 50),
                'ai_outbound_data_classes' => self::field(type: 'multiselect', default: ['aggregates', 'structured_signals'], labelEn: 'Data Allowed Towards the Provider', labelAm: 'ወደ አቅራቢው እንዲሄድ የተፈቀደ መረጃ', descriptionEn: 'Which classes of data may leave the platform in an AI request. Raw logs, personal data and secrets never do.', descriptionAm: 'በሰው ሠራሽ ብልህነት ጥያቄ ውስጥ ከመድረኩ ሊወጡ የሚችሉ የመረጃ ክፍሎች። ጥሬ መዝገቦች፣ የግል መረጃ እና ምስጢሮች በጭራሽ አይወጡም።', options: ['aggregates', 'structured_signals', 'redacted_logs', 'knowledge_documents', 'public_content'], validationRules: ['nullable', 'array'], sortOrder: 60),
                'knowledge_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Knowledge Assistant', labelAm: 'የዕውቀት ረዳት', descriptionEn: 'Answer questions from approved knowledge documents the viewer may read. Without AI the assistant quotes the matching passages.', descriptionAm: 'ተመልካቹ ማንበብ ከሚችላቸው የጸደቁ የዕውቀት ሰነዶች ጥያቄዎችን ይመልሳል። ያለ ሰው ሠራሽ ብልህነት ረዳቱ የሚመሳሰሉትን ክፍሎች ይጠቅሳል።', validationRules: ['boolean'], sortOrder: 70),
                'forecasting_enabled' => self::field(type: 'boolean', default: false, labelEn: 'Forecasting', labelAm: 'ትንበያ', descriptionEn: 'Compute forecast snapshots where the history is sufficient. Each snapshot states its method, window, confidence and limitations.', descriptionAm: 'ታሪኩ በቂ በሆነበት የትንበያ ቅጽበታዊ ምስሎችን ያሰላል። እያንዳንዱ ዘዴውን፣ መስኮቱን፣ እርግጠኝነቱን እና ገደቡን ይገልጻል።', validationRules: ['boolean'], sortOrder: 80),
                'runbook_execution_enabled' => self::field(type: 'boolean', default: false, labelEn: 'Runbook Execution', labelAm: 'የአሠራር መመሪያ አፈጻጸም', descriptionEn: 'Allow allow-listed, audited runbook actions after explicit confirmation. Off: runbooks are read-only guidance.', descriptionAm: 'ግልጽ ማረጋገጫ ከተሰጠ በኋላ በፈቃድ ዝርዝር ያሉና የሚመዘገቡ የአሠራር እርምጃዎችን ይፈቅዳል። ጠፍቶ፦ መመሪያዎቹ ለንባብ ብቻ ናቸው።', validationRules: ['boolean'], sortOrder: 90),
                'telemetry_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Platform Telemetry', labelAm: 'የመድረክ ምልክት መሰብሰብ', descriptionEn: 'Collect request counts, latency buckets, queue and health samples and error fingerprints for System Health. Off: the technical areas show "unknown".', descriptionAm: 'ለሥርዓት ጤንነት የጥያቄ ብዛትን፣ የመዘግየት ክፍሎችን፣ የወረፋ እና የጤንነት ናሙናዎችን እና የስህተት ፊርማዎችን ይሰበስባል። ጠፍቶ፦ የቴክኒክ ክፍሎች «ያልታወቀ» ያሳያሉ።', validationRules: ['boolean'], sortOrder: 100),
                'cache_seconds' => self::field(type: 'integer', default: 300, labelEn: 'Analysis Cache (seconds)', labelAm: 'የትንተና ማቆያ (ሰከንድ)', descriptionEn: 'How long a computed analysis is reused before it is recomputed (0 to 3,600). Every view shows when it was computed.', descriptionAm: 'የተሰላ ትንተና እንደገና ከመሰላቱ በፊት የሚቆይበት ጊዜ (ከ0 እስከ 3,600)። እያንዳንዱ ገጽ የተሰላበትን ጊዜ ያሳያል።', validationRules: ['required', 'integer', 'min:0', 'max:3600'], sortOrder: 110),
                'baseline_window_days' => self::field(type: 'integer', default: 28, labelEn: 'Baseline Window (days)', labelAm: 'የመነሻ መስኮት (ቀናት)', descriptionEn: 'How many days of history form the expected band a current value is compared with (7 to 365).', descriptionAm: 'የአሁኑ እሴት የሚነጻጸርበትን የሚጠበቅ ክልል የሚያዋቅሩ የታሪክ ቀናት ብዛት (ከ7 እስከ 365)።', validationRules: ['required', 'integer', 'min:7', 'max:365'], sortOrder: 120),
                'anomaly_sigma' => self::field(type: 'select', default: '3', labelEn: 'Anomaly Sensitivity (robust deviations)', labelAm: 'የልዩነት ስሜታዊነት (ጠንካራ ልዩነቶች)', descriptionEn: 'How far from the baseline a value must be, in robust deviations, before it is called abnormal. 3 is conservative.', descriptionAm: 'አንድ እሴት ያልተለመደ ከመባሉ በፊት ከመነሻው ምን ያህል መራቅ እንዳለበት በጠንካራ ልዩነቶች። 3 ጥንቃቄ የተሞላበት ነው።', options: ['2', '3', '4'], validationRules: ['required', 'in:2,3,4'], sortOrder: 130),
                'retention_days' => self::field(type: 'integer', default: 180, labelEn: 'Retention (days)', labelAm: 'የማቆያ ጊዜ (ቀናት)', descriptionEn: 'How long telemetry samples, closed incidents, recommendations and AI run records are kept (30 to 3,650).', descriptionAm: 'የምልክት ናሙናዎች፣ የተዘጉ ክስተቶች፣ ምክረ ሐሳቦች እና የሰው ሠራሽ ብልህነት አሂድ መዝገቦች የሚቆዩበት ጊዜ (ከ30 እስከ 3,650)።', validationRules: ['required', 'integer', 'min:30', 'max:3650'], sortOrder: 140),
                'notify_min_severity' => self::field(type: 'select', default: 'high', labelEn: 'Notify From Severity', labelAm: 'ከዚህ ክብደት ጀምሮ ያሳውቁ', descriptionEn: 'The least incident severity that notifies the authorized technical users. Escalation beyond that is not configured (NEEDS_POLICY_DECISION).', descriptionAm: 'ለተፈቀደላቸው የቴክኒክ ተጠቃሚዎች የሚያሳውቀው ዝቅተኛው የክስተት ክብደት። ከዚያ በላይ ያለው ማሳደግ አልተዋቀረም (NEEDS_POLICY_DECISION)።', options: ['critical', 'high', 'medium', 'none'], validationRules: ['required', 'in:critical,high,medium,none'], sortOrder: 150),
                'http_5xx_rate_percent' => self::field(type: 'integer', default: null, labelEn: 'Limit: HTTP 5xx Rate (%)', labelAm: 'ገደብ፦ የኤችቲቲፒ 5xx መጠን (%)', descriptionEn: 'A five-minute window whose server-error share reaches this percentage opens an incident. Blank: baseline-derived only.', descriptionAm: 'የአገልጋይ ስህተት ድርሻው ይህን መቶኛ የደረሰ የአምስት ደቂቃ መስኮት ክስተት ይከፍታል። ባዶ፦ ከመነሻ የተገኘ ብቻ።', validationRules: ['nullable', 'integer', 'min:1', 'max:100'], sortOrder: 200),
                'http_p95_latency_ms' => self::field(type: 'integer', default: null, labelEn: 'Limit: HTTP p95 Latency (ms)', labelAm: 'ገደብ፦ የኤችቲቲፒ p95 መዘግየት (ሚሴ)', descriptionEn: 'A window whose 95th-percentile response time reaches this many milliseconds counts as degraded. Blank: baseline-derived only.', descriptionAm: '95ኛው መቶኛ የምላሽ ጊዜው ይህን ያህል ሚሊሰከንድ የደረሰ መስኮት እንደ ተዳከመ ይቆጠራል። ባዶ፦ ከመነሻ የተገኘ ብቻ።', validationRules: ['nullable', 'integer', 'min:50', 'max:60000'], sortOrder: 210),
                'queue_backlog_jobs' => self::field(type: 'integer', default: null, labelEn: 'Limit: Queue Backlog (jobs)', labelAm: 'ገደብ፦ የወረፋ ክምችት (ሥራዎች)', descriptionEn: 'Pending jobs on one queue at or above this number count as a backlog. Blank: baseline-derived only.', descriptionAm: 'በአንድ ወረፋ ላይ ይህን ቁጥር የደረሱ ወይም ያለፉ በመጠባበቅ ላይ ያሉ ሥራዎች እንደ ክምችት ይቆጠራሉ። ባዶ፦ ከመነሻ የተገኘ ብቻ።', validationRules: ['nullable', 'integer', 'min:1', 'max:1000000'], sortOrder: 220),
                'queue_oldest_job_minutes' => self::field(type: 'integer', default: null, labelEn: 'Limit: Oldest Waiting Job (minutes)', labelAm: 'ገደብ፦ የቆየው የሚጠብቅ ሥራ (ደቂቃ)', descriptionEn: 'A job waiting longer than this opens an incident. Blank: not configured.', descriptionAm: 'ከዚህ በላይ የሚጠብቅ ሥራ ክስተት ይከፍታል። ባዶ፦ አልተዋቀረም።', validationRules: ['nullable', 'integer', 'min:1', 'max:1440'], sortOrder: 230),
                'integration_outbox_oldest_minutes' => self::field(type: 'integer', default: null, labelEn: 'Limit: Oldest Unpublished Integration Event (minutes)', labelAm: 'ገደብ፦ ያልታተመው የቆየ የውህደት ክስተት (ደቂቃ)', descriptionEn: 'An integration event waiting longer than this to reach the change feed opens an incident. Blank: not configured.', descriptionAm: 'ወደ ለውጥ ዝርዝሩ ለመድረስ ከዚህ በላይ የሚጠብቅ የውህደት ክስተት ክስተት ይከፍታል። ባዶ፦ አልተዋቀረም።', validationRules: ['nullable', 'integer', 'min:1', 'max:1440'], sortOrder: 232),
                'integration_dead_deliveries' => self::field(type: 'integer', default: null, labelEn: 'Limit: Dead Webhook Deliveries', labelAm: 'ገደብ፦ የተተዉ የዌብሁክ አቅርቦቶች', descriptionEn: 'This many dead webhook deliveries open an incident. Blank: not configured.', descriptionAm: 'ይህን ያህል የተተዉ የዌብሁክ አቅርቦቶች ክስተት ይከፍታሉ። ባዶ፦ አልተዋቀረም።', validationRules: ['nullable', 'integer', 'min:1', 'max:1000000'], sortOrder: 234),
                'failed_jobs_per_hour' => self::field(type: 'integer', default: null, labelEn: 'Limit: Failed Jobs per Hour', labelAm: 'ገደብ፦ በሰዓት ያልተሳኩ ሥራዎች', descriptionEn: 'Failed jobs in one hour at or above this number open an incident. Blank: baseline-derived only.', descriptionAm: 'በአንድ ሰዓት ውስጥ ይህን ቁጥር የደረሱ ያልተሳኩ ሥራዎች ክስተት ይከፍታሉ። ባዶ፦ ከመነሻ የተገኘ ብቻ።', validationRules: ['nullable', 'integer', 'min:1', 'max:100000'], sortOrder: 240),
                'exception_repeat_count' => self::field(type: 'integer', default: null, labelEn: 'Limit: Same Error Repeated (count)', labelAm: 'ገደብ፦ ተመሳሳይ ስህተት መደጋገም (ብዛት)', descriptionEn: 'One error signature seen this many times within the baseline window opens an incident. Blank: baseline-derived only.', descriptionAm: 'በመነሻ መስኮቱ ውስጥ ይህን ያህል ጊዜ የታየ አንድ የስህተት ፊርማ ክስተት ይከፍታል። ባዶ፦ ከመነሻ የተገኘ ብቻ።', validationRules: ['nullable', 'integer', 'min:2', 'max:100000'], sortOrder: 250),
                'db_latency_ms' => self::field(type: 'integer', default: null, labelEn: 'Limit: Database Ping (ms)', labelAm: 'ገደብ፦ የመረጃ ቋት ምላሽ (ሚሴ)', descriptionEn: 'A database probe slower than this counts as degraded. Blank: baseline-derived only.', descriptionAm: 'ከዚህ የዘገየ የመረጃ ቋት ፍተሻ እንደ ተዳከመ ይቆጠራል። ባዶ፦ ከመነሻ የተገኘ ብቻ።', validationRules: ['nullable', 'integer', 'min:1', 'max:60000'], sortOrder: 260),
                'cache_latency_ms' => self::field(type: 'integer', default: null, labelEn: 'Limit: Cache Ping (ms)', labelAm: 'ገደብ፦ የመሸጎጫ ምላሽ (ሚሴ)', descriptionEn: 'A cache probe slower than this counts as degraded. Blank: baseline-derived only.', descriptionAm: 'ከዚህ የዘገየ የመሸጎጫ ፍተሻ እንደ ተዳከመ ይቆጠራል። ባዶ፦ ከመነሻ የተገኘ ብቻ።', validationRules: ['nullable', 'integer', 'min:1', 'max:60000'], sortOrder: 270),
            ],
            // Addis One Assistant (docs/assistant/architecture.md). Each capability is its own switch; AI itself is the
            // Intelligence provider above, so the assistant degrades to deterministic help when it is off.
            self::GROUP_ASSISTANT => [
                'enabled' => self::field(type: 'boolean', default: true, labelEn: 'Assistant Enabled', labelAm: 'ረዳቱ በርቷል', descriptionEn: 'Show the floating Addis One Assistant on authenticated pages.', descriptionAm: 'ተንሳፋፊውን የAddis One ረዳት በተመዘገቡ ገጾች ላይ ያሳያል።', validationRules: ['boolean'], sortOrder: 10),
                'knowledge_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Knowledge Answers', labelAm: 'የዕውቀት መልሶች', descriptionEn: 'Answer from the approved knowledge base for people with the knowledge grant.', descriptionAm: 'የዕውቀት የመዳረሻ መብት ላላቸው ሰዎች ከተፈቀደው የዕውቀት ቋት ይመልሳል።', validationRules: ['boolean'], sortOrder: 20),
                'analytics_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Business Questions', labelAm: 'የሥራ ጥያቄዎች', descriptionEn: 'Answer approved business questions from Intelligence figures inside the person\'s scope.', descriptionAm: 'በሰውየው ወሰን ውስጥ ከአስተውሎት አኃዞች የተፈቀዱ የሥራ ጥያቄዎችን ይመልሳል።', validationRules: ['boolean'], sortOrder: 30),
                'diagnostics_enabled' => self::field(type: 'boolean', default: true, labelEn: 'System Diagnostics', labelAm: 'የሥርዓት ምርመራ', descriptionEn: 'Let technical staff ask about system status and incidents through the assistant.', descriptionAm: 'የቴክኒክ ሠራተኞች በረዳቱ በኩል ስለ ሥርዓት ሁኔታ እና ክስተቶች እንዲጠይቁ ይፈቅዳል።', validationRules: ['boolean'], sortOrder: 40),
                'support_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Support Tickets', labelAm: 'የድጋፍ ጥያቄዎች', descriptionEn: 'Offer the support flow and explicit ticket creation from the assistant.', descriptionAm: 'ከረዳቱ የድጋፍ ፍሰት እና ግልጽ የጥያቄ መፍጠርን ያቀርባል።', validationRules: ['boolean'], sortOrder: 50),
                'public_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Public Site Help', labelAm: 'የሕዝብ ገጽ እርዳታ', descriptionEn: 'Show "Addis One Help" to anonymous visitors of the public site and QR pages (docs/public-assistant/architecture.md). Public tools only.', descriptionAm: 'ለሕዝብ ገጽ እና ለQR ገጾች ስም-አልባ ጎብኚዎች «የAddis One እርዳታ»ን ያሳያል። የሕዝብ መሣሪያዎች ብቻ።', validationRules: ['boolean'], sortOrder: 60),
                'public_knowledge_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Public Help: Knowledge Answers', labelAm: 'የሕዝብ እርዳታ፦ የዕውቀት መልሶች', descriptionEn: 'Answer visitors from documents classified public and published FAQs.', descriptionAm: 'ጎብኚዎችን ሕዝባዊ ተብለው ከተመደቡ ሰነዶች እና ከታተሙ ተደጋጋሚ ጥያቄዎች ይመልሳል።', validationRules: ['boolean'], sortOrder: 61),
                'public_service_info_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Public Help: Service and Organization Information', labelAm: 'የሕዝብ እርዳታ፦ የአገልግሎት እና የተቋም መረጃ', descriptionEn: 'Let visitors ask about published services and the public contact of a scanned organization.', descriptionAm: 'ጎብኚዎች ስለ ታተሙ አገልግሎቶች እና ስለ ተቃኘ ተቋም የሕዝብ አድራሻ እንዲጠይቁ ይፈቅዳል።', validationRules: ['boolean'], sortOrder: 62),
                'public_support_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Public Help: Support Handoff', labelAm: 'የሕዝብ እርዳታ፦ የድጋፍ ማስተላለፍ', descriptionEn: 'Offer the Support page and the configured public contacts when the assistant cannot help.', descriptionAm: 'ረዳቱ መርዳት ሳይችል ሲቀር የድጋፍ ገጹን እና የተዋቀሩ የሕዝብ አድራሻዎችን ያቀርባል።', validationRules: ['boolean'], sortOrder: 63),
                'public_status_enabled' => self::field(type: 'boolean', default: false, labelEn: 'Public Help: Service Status Message', labelAm: 'የሕዝብ እርዳታ፦ የአገልግሎት ሁኔታ መልእክት', descriptionEn: 'Let visitors see Available / Degraded / Temporarily unavailable derived from platform health, with no detail. Off until decided (NEEDS_POLICY_DECISION_PUBLIC_STATUS).', descriptionAm: 'ጎብኚዎች ከመድረኩ ጤንነት የተገኘ ይገኛል / ተዳክሟል / ለጊዜው አይገኝም የሚል መልእክት ያለ ዝርዝር እንዲያዩ ይፈቅዳል። እስኪወሰን ድረስ ጠፍቷል።', validationRules: ['boolean'], sortOrder: 64),
                'public_max_message_chars' => self::field(type: 'integer', default: 1000, labelEn: 'Public Help: Message Limit (characters)', labelAm: 'የሕዝብ እርዳታ፦ የመልእክት ገደብ (ፊደላት)', descriptionEn: 'The longest message a visitor may send (100 to 4,000).', descriptionAm: 'አንድ ጎብኚ ሊልክ የሚችለው ረጅሙ መልእክት (ከ100 እስከ 4,000)።', validationRules: ['required', 'integer', 'min:100', 'max:4000'], sortOrder: 65),
                'public_rate_limit_per_minute' => self::field(type: 'integer', default: 10, labelEn: 'Public Help: Messages per Minute', labelAm: 'የሕዝብ እርዳታ፦ በደቂቃ መልእክቶች', descriptionEn: 'Per visitor (address and session); more answers 429 (1 to 60).', descriptionAm: 'በአንድ ጎብኚ (አድራሻ እና ክፍለ ጊዜ)፤ ከዚያ በላይ 429 ይመልሳል (ከ1 እስከ 60)።', validationRules: ['required', 'integer', 'min:1', 'max:60'], sortOrder: 66),
                'public_daily_cap' => self::field(type: 'integer', default: 100, labelEn: 'Public Help: Messages per Day', labelAm: 'የሕዝብ እርዳታ፦ በቀን መልእክቶች', descriptionEn: 'Per address; a cost ceiling (10 to 2,000).', descriptionAm: 'በአንድ አድራሻ፤ የወጪ ጣሪያ (ከ10 እስከ 2,000)።', validationRules: ['required', 'integer', 'min:10', 'max:2000'], sortOrder: 67),
                'public_history_turns' => self::field(type: 'integer', default: 6, labelEn: 'Public Help: Session Turns Kept', labelAm: 'የሕዝብ እርዳታ፦ የሚቆዩ የክፍለ ጊዜ ዙሮች', descriptionEn: 'How many recent turns stay in the visitor session and may reach the AI narrative (0 to 12). Nothing is stored beyond the session (NEEDS_POLICY_DECISION_PUBLIC_CHAT_RETENTION).', descriptionAm: 'በጎብኚው ክፍለ ጊዜ የሚቆዩ እና ወደ ትረካው ሊደርሱ የሚችሉ የቅርብ ዙሮች ብዛት (ከ0 እስከ 12)። ከክፍለ ጊዜው ውጭ ምንም አይቀመጥም።', validationRules: ['required', 'integer', 'min:0', 'max:12'], sortOrder: 68),
                'max_message_chars' => self::field(type: 'integer', default: 2000, labelEn: 'Message Limit (characters)', labelAm: 'የመልእክት ገደብ (ፊደላት)', descriptionEn: 'The longest message a person may send (200 to 8,000).', descriptionAm: 'አንድ ሰው ሊልክ የሚችለው ረጅሙ መልእክት (ከ200 እስከ 8,000)።', validationRules: ['required', 'integer', 'min:200', 'max:8000'], sortOrder: 70),
                'history_window' => self::field(type: 'integer', default: 6, labelEn: 'Context Window (turns)', labelAm: 'የዐውድ መስኮት (ዙሮች)', descriptionEn: 'How many recent turns the AI narrative may see (0 to 20).', descriptionAm: 'የሰው ሠራሽ ብልህነት ትረካ ሊያይ የሚችላቸው የቅርብ ዙሮች ብዛት (ከ0 እስከ 20)።', validationRules: ['required', 'integer', 'min:0', 'max:20'], sortOrder: 80),
                'rate_limit_per_minute' => self::field(type: 'integer', default: 20, labelEn: 'Messages per Minute', labelAm: 'በደቂቃ መልእክቶች', descriptionEn: 'Per person; more answers 429 (1 to 120).', descriptionAm: 'በአንድ ሰው፤ ከዚያ በላይ 429 ይመልሳል (ከ1 እስከ 120)።', validationRules: ['required', 'integer', 'min:1', 'max:120'], sortOrder: 90),
                'daily_message_cap' => self::field(type: 'integer', default: 300, labelEn: 'Messages per Day', labelAm: 'በቀን መልእክቶች', descriptionEn: 'Per person; a cost ceiling (10 to 5,000).', descriptionAm: 'በአንድ ሰው፤ የወጪ ጣሪያ (ከ10 እስከ 5,000)።', validationRules: ['required', 'integer', 'min:10', 'max:5000'], sortOrder: 100),
                'retention_days' => self::field(type: 'integer', default: 30, labelEn: 'Conversation Retention (days)', labelAm: 'የውይይት ማቆያ (ቀናት)', descriptionEn: 'Conversations older than this are deleted nightly (1 to 365). Default pending NEEDS_POLICY_DECISION_ASSISTANT_RETENTION.', descriptionAm: 'ከዚህ የቆዩ ውይይቶች በየምሽቱ ይሰረዛሉ (ከ1 እስከ 365)። ነባሪው የፖሊሲ ውሳኔ ይጠብቃል።', validationRules: ['required', 'integer', 'min:1', 'max:365'], sortOrder: 110),
            ],
            self::GROUP_PUBLIC_SITE => [
                // Off: Home, Announcements, Services and Support show the notice
                // below. Verify ID Cards and the ID checker keep working — they
                // are operational tools, not published content.
                'enabled' => self::field(type: 'boolean', default: true, labelEn: 'Public Site Enabled', labelAm: 'ሕዝባዊ ድረ-ገጽ ነቅቷል', isPublic: true, validationRules: ['required', 'boolean'], sortOrder: 10),
                'maintenance_notice_en' => self::field(type: 'text', default: '', labelEn: 'Maintenance Notice (English)', labelAm: 'የጥገና ማስታወቂያ (እንግሊዝኛ)', isPublic: true, validationRules: ['nullable', 'string', 'max:500'], sortOrder: 20),
                'maintenance_notice_am' => self::field(type: 'text', default: '', labelEn: 'Maintenance Notice (Amharic)', labelAm: 'የጥገና ማስታወቂያ (አማርኛ)', isPublic: true, validationRules: ['nullable', 'string', 'max:500'], sortOrder: 30),
                'announcements_page_size' => self::field(type: 'integer', default: 10, labelEn: 'Announcements Per Page', labelAm: 'በገጽ የሚታዩ ማስታወቂያዎች', isPublic: true, validationRules: ['required', 'integer', 'min:5', 'max:50'], sortOrder: 40),
                'services_page_size' => self::field(type: 'integer', default: 12, labelEn: 'Services Per Page', labelAm: 'በገጽ የሚታዩ አገልግሎቶች', isPublic: true, validationRules: ['required', 'integer', 'min:6', 'max:48'], sortOrder: 50),
                'office_hours_en' => self::field(type: 'string', default: '', labelEn: 'Office Hours (English)', labelAm: 'የሥራ ሰዓት (እንግሊዝኛ)', isPublic: true, validationRules: ['nullable', 'string', 'max:160'], sortOrder: 60),
                'office_hours_am' => self::field(type: 'string', default: '', labelEn: 'Office Hours (Amharic)', labelAm: 'የሥራ ሰዓት (አማርኛ)', isPublic: true, validationRules: ['nullable', 'string', 'max:160'], sortOrder: 70),
                'office_location_en' => self::field(type: 'string', default: '', labelEn: 'Office Location (English)', labelAm: 'የቢሮ አድራሻ (እንግሊዝኛ)', isPublic: true, validationRules: ['nullable', 'string', 'max:255'], sortOrder: 80),
                'office_location_am' => self::field(type: 'string', default: '', labelEn: 'Office Location (Amharic)', labelAm: 'የቢሮ አድራሻ (አማርኛ)', isPublic: true, validationRules: ['nullable', 'string', 'max:255'], sortOrder: 90),
                'footer_description_en' => self::field(type: 'text', default: '', labelEn: 'Footer Description (English)', labelAm: 'የግርጌ መግለጫ (እንግሊዝኛ)', isPublic: true, validationRules: ['nullable', 'string', 'max:300'], sortOrder: 100),
                'footer_description_am' => self::field(type: 'text', default: '', labelEn: 'Footer Description (Amharic)', labelAm: 'የግርጌ መግለጫ (አማርኛ)', isPublic: true, validationRules: ['nullable', 'string', 'max:300'], sortOrder: 110),
                'copyright_text_en' => self::field(type: 'string', default: '', labelEn: 'Copyright Text (English)', labelAm: 'የቅጂ መብት ጽሑፍ (እንግሊዝኛ)', isPublic: true, validationRules: ['nullable', 'string', 'max:160'], sortOrder: 120),
                'copyright_text_am' => self::field(type: 'string', default: '', labelEn: 'Copyright Text (Amharic)', labelAm: 'የቅጂ መብት ጽሑፍ (አማርኛ)', isPublic: true, validationRules: ['nullable', 'string', 'max:160'], sortOrder: 130),
            ],
            self::GROUP_PERFORMANCE => [
                'enabled' => self::field(type: 'boolean', default: true, labelEn: 'Module Enabled', labelAm: 'ሞጁሉ ነቅቷል', descriptionEn: 'When off, performance pages are hidden and no notifications are sent.', descriptionAm: 'ሲጠፋ የአፈጻጸም ገጾች ይደበቃሉ፤ ማሳወቂያም አይላክም።', validationRules: ['required', 'boolean'], sortOrder: 10),
                'results_weight' => self::field(type: 'integer', default: 80, labelEn: 'Results (KPI) Weight %', labelAm: 'የውጤት (KPI) ክብደት %', descriptionEn: 'Share of the final score from KPI results. Results + competency must equal 100.', descriptionAm: 'ከመጨረሻው ውጤት የKPI ውጤቶች ድርሻ። ውጤት + ብቃት 100 መሆን አለበት።', validationRules: ['required', 'integer', 'min:0', 'max:100'], sortOrder: 20),
                'competency_weight' => self::field(type: 'integer', default: 20, labelEn: 'Competency Weight %', labelAm: 'የብቃት ክብደት %', descriptionEn: 'Share of the final score from competency ratings.', descriptionAm: 'ከመጨረሻው ውጤት የብቃት ምዘና ድርሻ።', validationRules: ['required', 'integer', 'min:0', 'max:100'], sortOrder: 30),
                'default_achievement_cap' => self::field(type: 'integer', default: 120, labelEn: 'Default KPI Achievement Cap %', labelAm: 'ነባሪ የKPI ስኬት ጣሪያ %', descriptionEn: 'Maximum achievement a KPI can score unless the KPI or target sets its own (100-200).', descriptionAm: 'KPI ወይም ዒላማው የራሱ ካልሰጠ አንድ KPI ሊያገኝ የሚችለው ከፍተኛ ስኬት (100-200)።', validationRules: ['required', 'integer', 'min:100', 'max:200'], sortOrder: 40),
                'require_employee_acknowledgement' => self::field(type: 'boolean', default: true, labelEn: 'Require Employee Acknowledgement', labelAm: 'የሠራተኛ ማረጋገጫ ያስፈልጋል', descriptionEn: 'Agreements need the employee to acknowledge before manager approval.', descriptionAm: 'ስምምነቶች ከኃላፊ ማጽደቅ በፊት የሠራተኛ ማረጋገጫ ያስፈልጋቸዋል።', validationRules: ['required', 'boolean'], sortOrder: 50),
                'require_midyear_review' => self::field(type: 'boolean', default: true, labelEn: 'Require Mid-Year Review', labelAm: 'የአጋማሽ ዓመት ግምገማ ያስፈልጋል', descriptionEn: 'A completed mid-year review is required before year-end.', descriptionAm: 'ከዓመት መጨረሻ በፊት የተጠናቀቀ የአጋማሽ ዓመት ግምገማ ያስፈልጋል።', validationRules: ['required', 'boolean'], sortOrder: 60),
                'require_yearend_self_assessment' => self::field(type: 'boolean', default: true, labelEn: 'Require Year-End Self-Assessment', labelAm: 'የዓመት መጨረሻ ራስ-ግምገማ ያስፈልጋል', descriptionEn: 'The employee must submit a self-assessment before the manager appraisal.', descriptionAm: 'ከኃላፊው ምዘና በፊት ሠራተኛው ራስ-ግምገማ ማቅረብ አለበት።', validationRules: ['required', 'boolean'], sortOrder: 70),
                'require_calibration' => self::field(type: 'boolean', default: false, labelEn: 'Require Calibration', labelAm: 'የውጤት ማመጣጠን ያስፈልጋል', descriptionEn: 'Results are finalized only through a calibration session.', descriptionAm: 'ውጤቶች የሚጸድቁት በውጤት ማመጣጠን ስብሰባ ብቻ ነው።', validationRules: ['required', 'boolean'], sortOrder: 80),
                'require_result_release' => self::field(type: 'boolean', default: true, labelEn: 'Require Result Release', labelAm: 'ውጤት መልቀቅ ያስፈልጋል', descriptionEn: 'Finalized results reach the employee only after an explicit release.', descriptionAm: 'የጸደቁ ውጤቶች ለሠራተኛው የሚደርሱት በግልጽ ከተለቀቁ በኋላ ነው።', validationRules: ['required', 'boolean'], sortOrder: 90),
                'allow_manual_kpi_actual' => self::field(type: 'boolean', default: true, labelEn: 'Allow Manual KPI Actuals', labelAm: 'በእጅ የሚገባ የKPI ክንውን ይፈቀድ', descriptionEn: 'Off: only daily activity and system sources may supply actuals.', descriptionAm: 'ሲጠፋ፡ ትክክለኛ ውጤቶች ከዕለታዊ እንቅስቃሴ እና ከሥርዓት ብቻ ይመጣሉ።', validationRules: ['required', 'boolean'], sortOrder: 100),
                'allow_score_adjustment' => self::field(type: 'boolean', default: false, labelEn: 'Allow Score Adjustment', labelAm: 'የውጤት ማስተካከያ ይፈቀድ', descriptionEn: 'Managers may request an adjustment with a reason; a different authorized user approves it.', descriptionAm: 'ኃላፊዎች በምክንያት ማስተካከያ መጠየቅ ይችላሉ፤ ሌላ የተፈቀደለት ተጠቃሚ ያጸድቃል።', validationRules: ['required', 'boolean'], sortOrder: 110),
                'appeal_window_days' => self::field(type: 'integer', default: 15, labelEn: 'Appeal Window (days)', labelAm: 'የይግባኝ ጊዜ (ቀናት)', descriptionEn: 'Days after release during which the employee may appeal.', descriptionAm: 'ከተለቀቀ በኋላ ሠራተኛው ይግባኝ ሊል የሚችልባቸው ቀናት።', validationRules: ['required', 'integer', 'min:0', 'max:90'], sortOrder: 120),
                'checkin_frequency' => self::field(type: 'select', default: 'monthly', labelEn: 'Check-in Frequency', labelAm: 'የክትትል ውይይት ድግግሞሽ', descriptionEn: 'How often check-ins are expected.', descriptionAm: 'የክትትል ውይይቶች የሚጠበቁበት ድግግሞሽ።', options: ['monthly', 'quarterly'], validationRules: ['required', 'in:monthly,quarterly'], sortOrder: 130),
                'pip_threshold' => self::field(type: 'integer', default: 60, labelEn: 'Improvement Plan Threshold %', labelAm: 'የማሻሻያ ዕቅድ ገደብ %', descriptionEn: 'Final scores below this recommend (never impose) a performance improvement plan.', descriptionAm: 'ከዚህ በታች ያሉ ውጤቶች የማሻሻያ ዕቅድ ይመክራሉ (አያስገድዱም)።', validationRules: ['required', 'integer', 'min:0', 'max:100'], sortOrder: 140),
                'at_risk_threshold' => self::field(type: 'integer', default: 80, labelEn: 'At-Risk Threshold %', labelAm: 'የስጋት ገደብ %', descriptionEn: 'KPI achievement below this is shown as at risk.', descriptionAm: 'ከዚህ በታች ያለ የKPI ስኬት በስጋት ላይ ተብሎ ይታያል።', validationRules: ['required', 'integer', 'min:1', 'max:100'], sortOrder: 150),
                'off_track_threshold' => self::field(type: 'integer', default: 60, labelEn: 'Off-Track Threshold %', labelAm: 'ከመስመር የወጣ ገደብ %', descriptionEn: 'KPI achievement below this is shown as off track.', descriptionAm: 'ከዚህ በታች ያለ የKPI ስኬት ከመስመር ወጥቷል ተብሎ ይታያል።', validationRules: ['required', 'integer', 'min:0', 'max:100'], sortOrder: 160),
                'amendment_requires_approval' => self::field(type: 'boolean', default: true, labelEn: 'Target Amendments Require Approval', labelAm: 'የዒላማ ማሻሻያ ማጽደቅ ያስፈልገዋል', descriptionEn: 'Target changes after publication go through an approved amendment.', descriptionAm: 'ከታተመ በኋላ የዒላማ ለውጦች በጸደቀ ማሻሻያ ያልፋሉ።', validationRules: ['required', 'boolean'], sortOrder: 170),
                'allow_self_approval' => self::field(type: 'boolean', default: false, labelEn: 'Allow Self-Approval', labelAm: 'ራስን ማጽደቅ ይፈቀድ', descriptionEn: 'Off (recommended): the person who prepared a plan or requested a change cannot also approve it.', descriptionAm: 'ሲጠፋ (ይመከራል)፡ ዕቅድ ያዘጋጀ ወይም ለውጥ የጠየቀ ሰው ራሱ ማጽደቅ አይችልም።', validationRules: ['required', 'boolean'], sortOrder: 180),
                'prorate_transfer_results' => self::field(type: 'boolean', default: true, labelEn: 'Prorate Results Across Transfers', labelAm: 'በዝውውር ውጤቶችን በቀናት አከፋፍል', descriptionEn: 'An employee with several agreements in a cycle gets a day-weighted combined score.', descriptionAm: 'በአንድ ዑደት ብዙ ስምምነት ያለው ሠራተኛ በቀናት የተመዘነ ጥምር ውጤት ያገኛል።', validationRules: ['required', 'boolean'], sortOrder: 190),
                // Plan and Development Bureau Directive 177/2017 (ADR 0064): every figure the directive fixes is a setting.
                'enforce_goal_weight_split' => self::field(type: 'boolean', default: true, labelEn: 'Directive 177: Enforce the Goal Weight Split', labelAm: 'መመሪያ 177፦ የግብ ክብደት ክፍፍልን አስገድድ', descriptionEn: 'A plan built from main strategies can be approved only when institutional work and sector goals carry the weights below (Article 9(6)).', descriptionAm: 'በዋና ስትራቴጂዎች የተዘጋጀ ዕቅድ የሚጸድቀው የተቋም ሥራዎችና የሴክተር ግቦች ከታች ያለውን ክብደት ሲይዙ ብቻ ነው (አንቀጽ 9(6))።', validationRules: ['required', 'boolean'], sortOrder: 300),
                'institutional_goal_weight' => self::field(type: 'integer', default: 15, labelEn: 'Directive 177: Institutional Work Weight %', labelAm: 'መመሪያ 177፦ የተቋም ሥራዎች ክብደት %', descriptionEn: 'Share for plan and report preparation, initiatives, anti-corruption and budget use. The sector goals take the rest (15 and 85 in the directive).', descriptionAm: 'ለዕቅድና ሪፖርት ዝግጅት፣ ለኢኒሼቲቭ ሥራዎች፣ ለፀረ-ሙስና ትግልና ለበጀት አጠቃቀም የሚሰጥ ድርሻ። ቀሪው ለሴክተሩ ዋና ግቦች ነው (በመመሪያው 15 እና 85)።', validationRules: ['required', 'integer', 'min:0', 'max:100'], sortOrder: 310),
                'field_verification_weight' => self::field(type: 'integer', default: 40, labelEn: 'Directive 177: Field Verification Share %', labelAm: 'መመሪያ 177፦ የመስክ ምልከታ ድርሻ %', descriptionEn: 'Share of the sector-goal result that comes from field verification; the rest comes from reported performance (Article 36(4)).', descriptionAm: 'ከሴክተር ግቦች ውጤት ውስጥ ከመስክ ምልከታ የሚመጣው ድርሻ፤ ቀሪው ከሪፖርት አፈጻጸም ነው (አንቀጽ 36(4))።', validationRules: ['required', 'integer', 'min:0', 'max:100'], sortOrder: 320),
                'late_report_penalty_per_day' => self::field(type: 'integer', default: 1, labelEn: 'Directive 177: Points Deducted per Late Day', labelAm: 'መመሪያ 177፦ ለአንድ ቀን መዘግየት የሚቀነስ ነጥብ', descriptionEn: 'Points taken off the assessment for each day a report is late (Article 35(6)).', descriptionAm: 'ሪፖርት ለዘገየበት ለእያንዳንዱ ቀን ከምዘና ውጤት የሚቀነስ ነጥብ (አንቀጽ 35(6))።', validationRules: ['required', 'integer', 'min:0', 'max:20'], sortOrder: 330),
                'late_report_max_days' => self::field(type: 'integer', default: 3, labelEn: 'Directive 177: Late Days Accepted', labelAm: 'መመሪያ 177፦ ተቀባይነት ያለው የመዘግየት ቀን', descriptionEn: 'A report later than this many days is not accepted and counts as not submitted.', descriptionAm: 'ከዚህ ቀን በላይ የዘገየ ሪፖርት ተቀባይነት የለውም፤ እንዳልቀረበ ይቆጠራል።', validationRules: ['required', 'integer', 'min:0', 'max:30'], sortOrder: 340),
                'missing_report_penalty' => self::field(type: 'integer', default: 3, labelEn: 'Directive 177: Points Deducted for a Missing Report', labelAm: 'መመሪያ 177፦ ላልቀረበ ሪፖርት የሚቀነስ ነጥብ', descriptionEn: 'Points taken off for a report that was not submitted or was refused as too late.', descriptionAm: 'ላልቀረበ ወይም በመዘግየቱ ተቀባይነት ላጣ ሪፖርት የሚቀነስ ነጥብ።', validationRules: ['required', 'integer', 'min:0', 'max:20'], sortOrder: 350),
                'monthly_report_from_day' => self::field(type: 'integer', default: 25, labelEn: 'Directive 177: Monthly Report From Day', labelAm: 'መመሪያ 177፦ ወርሃዊ ሪፖርት የሚጀምርበት ቀን', descriptionEn: 'Day of the Ethiopian month from which the monthly report is received (Article 19(3)).', descriptionAm: 'ወርሃዊ ሪፖርት መቅረብ የሚጀምርበት የወሩ ቀን (አንቀጽ 19(3))።', validationRules: ['required', 'integer', 'min:1', 'max:30'], sortOrder: 360),
                'monthly_report_to_day' => self::field(type: 'integer', default: 28, labelEn: 'Directive 177: Monthly Report Last Day', labelAm: 'መመሪያ 177፦ ወርሃዊ ሪፖርት የመጨረሻ ቀን', descriptionEn: 'Last day of the Ethiopian month for the monthly report.', descriptionAm: 'ወርሃዊ ሪፖርት የሚቀርብበት የወሩ የመጨረሻ ቀን።', validationRules: ['required', 'integer', 'min:1', 'max:30'], sortOrder: 370),
                'quarterly_report_from_day' => self::field(type: 'integer', default: 27, labelEn: 'Directive 177: Quarterly Report From Day', labelAm: 'መመሪያ 177፦ የሩብ ዓመት ሪፖርት የሚጀምርበት ቀን', descriptionEn: 'Day of the last month of the quarter (Meskerem, Tahsas, Megabit) from which the report is received.', descriptionAm: 'የሩብ ዓመቱ የመጨረሻ ወር (መስከረም፣ ታኅሣሥ፣ መጋቢት) ሪፖርት መቅረብ የሚጀምርበት ቀን።', validationRules: ['required', 'integer', 'min:1', 'max:30'], sortOrder: 380),
                'quarterly_report_to_day' => self::field(type: 'integer', default: 30, labelEn: 'Directive 177: Quarterly Report Last Day', labelAm: 'መመሪያ 177፦ የሩብ ዓመት ሪፖርት የመጨረሻ ቀን', descriptionEn: 'Last day of the last month of the quarter for the periodic report.', descriptionAm: 'የሩብ ዓመት ሪፖርት የሚቀርብበት የመጨረሻ ቀን።', validationRules: ['required', 'integer', 'min:1', 'max:30'], sortOrder: 390),
                'annual_report_due_day' => self::field(type: 'integer', default: 22, labelEn: 'Directive 177: Annual Report Day in Sene', labelAm: 'መመሪያ 177፦ የዓመታዊ ሪፖርት ቀን (ሰኔ)', descriptionEn: 'Day of Sene by which the annual report is submitted (Sene 22 in the directive).', descriptionAm: 'ዓመታዊ ሪፖርት የሚቀርብበት የሰኔ ወር ቀን (በመመሪያው ሰኔ 22)።', validationRules: ['required', 'integer', 'min:1', 'max:30'], sortOrder: 400),
                'leader_score_from_unit' => self::field(type: 'boolean', default: true, labelEn: 'Directive 177: Leaders Scored on Their Unit', labelAm: 'መመሪያ 177፦ የአመራር ውጤት ከሚመራው የሥራ ክፍል', descriptionEn: 'A director, coordinator or team leader takes the result of the unit they lead as their results score (Article 36(10)(d)).', descriptionAm: 'ዳይሬክተር፣ አስተባባሪ ወይም ቡድን መሪ የሚመራው የሥራ ክፍል ውጤት የራሱ የውጤት ነጥብ ይሆናል (አንቀጽ 36(10)(መ))።', validationRules: ['required', 'boolean'], sortOrder: 410),
                'leader_unit_result_weight' => self::field(type: 'integer', default: 80, labelEn: 'Directive 177: Leader Unit Result Weight %', labelAm: 'መመሪያ 177፦ የአመራር የሥራ ክፍል ውጤት ክብደት %', descriptionEn: 'Share of a leader\'s final score from the unit result; the rest follows the Public Service Bureau criteria (80 and 20 in the directive).', descriptionAm: 'ከአመራሩ የመጨረሻ ውጤት ውስጥ የሥራ ክፍሉ ውጤት ድርሻ፤ ቀሪው በፐብሊክ ሰርቪስ ቢሮ መስፈርት ነው (በመመሪያው 80 እና 20)።', validationRules: ['required', 'integer', 'min:0', 'max:100'], sortOrder: 420),
                'head_score_from_institution' => self::field(type: 'boolean', default: true, labelEn: 'Directive 177: Head of Institution Scored on the Institution Plan', labelAm: 'መመሪያ 177፦ የተቋም ኃላፊ ውጤት ከተቋሙ ዕቅድ', descriptionEn: 'The head of the institution takes the result of the institution\'s plan, which adds up the sectors they are responsible for, as their results score (Article 36(10)(a)).', descriptionAm: 'የተቋሙ ኃላፊ የሚመራቸው ዘርፎች ድምር የሆነው የተቋሙ ዕቅድ ውጤት የራሱ የውጤት ነጥብ ይሆናል (አንቀጽ 36(10)(ሀ))።', validationRules: ['required', 'boolean'], sortOrder: 425),
                'forbid_target_reduction' => self::field(type: 'boolean', default: true, labelEn: 'Directive 177: A Revision Cannot Lower a Target', labelAm: 'መመሪያ 177፦ ክለሳ ዒላማን አይቀንስም', descriptionEn: 'A target amendment that makes the year\'s target easier is refused (Article 10(2)).', descriptionAm: 'የበጀት ዓመቱን ዒላማ የሚቀንስ የዒላማ ማሻሻያ ተቀባይነት የለውም (አንቀጽ 10(2))።', validationRules: ['required', 'boolean'], sortOrder: 430),
                'complaint_decision_days' => self::field(type: 'integer', default: 3, labelEn: 'Directive 177: Days to Decide a Complaint', labelAm: 'መመሪያ 177፦ ቅሬታ የሚወሰንበት ቀን ብዛት', descriptionEn: 'Days within which an institution\'s complaint about its assessment is decided in writing (Article 40).', descriptionAm: 'ተቋም በምዘናው ላይ ያቀረበው ቅሬታ በጽሑፍ የሚወሰንበት የቀን ብዛት (አንቀጽ 40)።', validationRules: ['required', 'integer', 'min:1', 'max:60'], sortOrder: 440),
                'recognized_top_ranks' => self::field(type: 'integer', default: 3, labelEn: 'Directive 177: Institutions Recognized', labelAm: 'መመሪያ 177፦ ዕውቅና የሚሰጣቸው ተቋማት ብዛት', descriptionEn: 'How many of the best institutions are ranked for recognition (first to third in the directive).', descriptionAm: 'በደረጃ ተለይተው ዕውቅና የሚሰጣቸው ከፍተኛ ውጤት ያመጡ ተቋማት ብዛት (በመመሪያው ከ1ኛ እስከ 3ኛ)።', validationRules: ['required', 'integer', 'min:1', 'max:20'], sortOrder: 450),
                'unit_report_from_day' => self::field(type: 'integer', default: 20, labelEn: 'Work Unit Monthly Report From Day', labelAm: 'የሥራ ክፍል ወርሃዊ ሪፖርት የሚጀምርበት ቀን', descriptionEn: 'Day of the Ethiopian month from which a work unit hands its monthly report to the institution. Keep it before the institution\'s own report days.', descriptionAm: 'የሥራ ክፍል ወርሃዊ ሪፖርቱን ለተቋሙ ማቅረብ የሚጀምርበት የወሩ ቀን። ተቋሙ ለቢሮው ሪፖርት ከሚያቀርብበት ቀን በፊት ይሁን።', validationRules: ['required', 'integer', 'min:1', 'max:30'], sortOrder: 460),
                'unit_report_to_day' => self::field(type: 'integer', default: 23, labelEn: 'Work Unit Monthly Report Last Day', labelAm: 'የሥራ ክፍል ወርሃዊ ሪፖርት የመጨረሻ ቀን', descriptionEn: 'Last day of the Ethiopian month for the work unit report. A later report is still received and marked late.', descriptionAm: 'የሥራ ክፍል ወርሃዊ ሪፖርት የሚቀርብበት የወሩ የመጨረሻ ቀን። ከዚህ በኋላ የቀረበ ሪፖርት ይቀበላል፤ የዘገየ ተብሎ ይመዘገባል።', validationRules: ['required', 'integer', 'min:1', 'max:30'], sortOrder: 470),
            ],
            self::GROUP_FIELD_WORK_GPS => [
                'require_check_in' => self::field(type: 'boolean', default: false, labelEn: 'Require check-in before completion', labelAm: 'ከማጠናቀቅ በፊት መግቢያ ይጠየቅ', descriptionEn: 'When enabled, the primary requester cannot complete field work without a recorded check-in. Disabled until policy is formally configured.', descriptionAm: 'ሲበራ ዋናው ጠያቂ የተመዘገበ የGPS መግቢያ ሳይኖር የመስክ ሥራውን ማጠናቀቅ አይችልም። ፖሊሲው በይፋ እስኪዋቀር ድረስ ጠፍቶ ይቆያል።', validationRules: ['required', 'boolean'], sortOrder: 10),
                'require_check_out' => self::field(type: 'boolean', default: false, labelEn: 'Require check-out before completion', labelAm: 'ከማጠናቀቅ በፊት መውጫ ይጠየቅ', descriptionEn: 'When enabled, the primary requester cannot complete field work without a recorded check-out. Check-out always requires a prior check-in.', descriptionAm: 'ሲበራ ዋናው ጠያቂ የተመዘገበ የGPS መውጫ ሳይኖር የመስክ ሥራውን ማጠናቀቅ አይችልም። መውጫ ሁልጊዜ ቀድሞ የተመዘገበ መግቢያ ይፈልጋል።', validationRules: ['required', 'boolean'], sortOrder: 20),
                'max_accuracy_meters' => self::field(type: 'integer', default: null, labelEn: 'Maximum GPS accuracy (metres)', labelAm: 'ከፍተኛ የGPS ትክክለኛነት (ሜትር)', descriptionEn: 'Optional. Readings above this accuracy estimate follow the low-accuracy action; blank means not configured.', descriptionAm: 'አማራጭ። የትክክለኛነት ግምታቸው ከዚህ በላይ የሆኑ ንባቦች የዝቅተኛ ትክክለኛነት እርምጃውን ይከተላሉ፤ ባዶ ከሆነ አልተዋቀረም ማለት ነው።', validationRules: ['nullable', 'integer', 'min:1', 'max:10000'], sortOrder: 30),
                'low_accuracy_action' => self::field(type: 'select', default: 'not_configured', labelEn: 'Low-accuracy action', labelAm: 'ለዝቅተኛ ትክክለኛነት የሚወሰድ እርምጃ', descriptionEn: 'Record only, require supervisor review, or refuse the reading (it is not stored and the employee can retry). Not configured enforces nothing.', descriptionAm: '«መመዝገብ ብቻ»፣ «የኃላፊ ግምገማ ይጠየቅ» ወይም «ንባቡ ውድቅ ይደረግ» (ንባቡ አይመዘገብም፤ ሠራተኛው እንደገና መሞከር ይችላል)። «አልተዋቀረም» ከተመረጠ ምንም ገደብ አይጣልም።', options: ['not_configured', 'record_only', 'require_review', 'block'], validationRules: ['required', 'in:not_configured,record_only,require_review,block'], sortOrder: 40),
                'outside_geofence_action' => self::field(type: 'select', default: 'not_configured', labelEn: 'Outside-geofence action', labelAm: 'ከተፈቀደው ቦታ ውጭ ሲሆን የሚወሰድ እርምጃ', descriptionEn: 'Applies only where the field-work request has a destination coordinate and radius. Not configured records the observation without enforcement.', descriptionAm: 'የመስክ ሥራ ጥያቄው የመድረሻ መጋጠሚያ እና ራዲየስ ሲኖረው ብቻ ተፈጻሚ ይሆናል። ያልተዋቀረ ከሆነ ንባቡ ይመዘገባል እንጂ ምንም አይገደብም።', options: ['not_configured', 'record_only', 'require_review', 'block'], validationRules: ['required', 'in:not_configured,record_only,require_review,block'], sortOrder: 50),
                'location_retention_days' => self::field(type: 'integer', default: null, labelEn: 'Location retention (days)', labelAm: 'የቦታ መረጃ ቆይታ (ቀናት)', descriptionEn: 'Required before an automated retention job may be enabled. This release records the policy but does not delete location evidence automatically.', descriptionAm: 'ራስ-ሰር የማስወገጃ ሥራ ከመንቃቱ በፊት ያስፈልጋል። ይህ ስሪት ፖሊሲውን ይመዘግባል እንጂ የቦታ ማስረጃዎችን በራሱ አይሰርዝም።', validationRules: ['nullable', 'integer', 'min:1', 'max:3650'], sortOrder: 60),
                'offline_capture_policy' => self::field(type: 'select', default: 'not_configured', labelEn: 'Offline capture policy', labelAm: 'ከመስመር ውጭ የመመዝገብ ፖሊሲ', descriptionEn: 'Documented policy state for offline use. Browser captures in this release require a live submission and are not queued.', descriptionAm: 'ከመስመር ውጭ ለሚደረግ አጠቃቀም የተመዘገበ የፖሊሲ ሁኔታ። በዚህ ስሪት የአሳሽ ምዝገባዎች በቀጥታ መላክ አለባቸው፤ ለኋላ ተጠብቀው አይላኩም።', options: ['not_configured', 'disallow', 'allow_with_review'], validationRules: ['required', 'in:not_configured,disallow,allow_with_review'], sortOrder: 70),
                'team_capture_policy' => self::field(type: 'select', default: 'not_configured', labelEn: 'Team location-capture policy', labelAm: 'የቡድን ቦታ መመዝገቢያ ፖሊሲ', descriptionEn: 'Documented policy state for multi-person field work. Each participant currently records their own explicit event; proxy capture is not available.', descriptionAm: 'ብዙ ሰዎች ለሚሳተፉበት የመስክ ሥራ የተመዘገበ የፖሊሲ ሁኔታ። በአሁኑ ጊዜ እያንዳንዱ ተሳታፊ የራሱን መግቢያ እና መውጫ ይመዘግባል፤ በሌላ ሰው ስም መመዝገብ አይቻልም።', options: ['not_configured', 'individual_only'], validationRules: ['required', 'in:not_configured,individual_only'], sortOrder: 80),
            ],
            self::GROUP_GRIEVANCES => [
                'enabled' => self::field(type: 'boolean', default: true, labelEn: 'Module Enabled', labelAm: 'ሞጁሉ ነቅቷል', descriptionEn: 'When off, employees cannot submit new grievances and no notifications are sent. Existing cases stay readable.', descriptionAm: 'ሲጠፋ ሠራተኞች አዲስ ቅሬታ ማቅረብ አይችሉም፤ ማሳወቂያም አይላክም። ነባር ጉዳዮች መታየታቸውን ይቀጥላሉ።', validationRules: ['required', 'boolean'], sortOrder: 10),
                'intake_review_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Intake Review Before Routing', labelAm: 'ከመምራቱ በፊት የመቀበያ ግምገማ', descriptionEn: 'Submitted grievances wait for an intake officer to accept, return or reject them. Off: they route to the first handler immediately.', descriptionAm: 'የቀረቡ ቅሬታዎች የመቀበያ ኃላፊ እስኪቀበል፣ እስኪመልስ ወይም እስኪውድቅ ይጠብቃሉ። ሲጠፋ፡ ወዲያውኑ ወደ መጀመሪያው አካል ይመራሉ።', validationRules: ['required', 'boolean'], sortOrder: 20),
                'allow_rejection_at_intake' => self::field(type: 'boolean', default: false, labelEn: 'Allow Rejection at Intake', labelAm: 'በመቀበያ ላይ ውድቅ ማድረግ ይፈቀድ', descriptionEn: 'Only turn on where policy allows a grievance to be rejected before a handler reviews it. Rejection always needs a configured reason code.', descriptionAm: 'ፖሊሲው ቅሬታ ሳይገመገም ውድቅ እንዲደረግ ሲፈቅድ ብቻ ያብሩ። ውድቅ ማድረግ ሁልጊዜ የተዋቀረ የምክንያት ኮድ ይፈልጋል።', validationRules: ['required', 'boolean'], sortOrder: 30),
                'withdrawal_requires_approval_after_review' => self::field(type: 'boolean', default: true, labelEn: 'Withdrawal After Review Needs Approval', labelAm: 'ከግምገማ በኋላ ማንሳት ማጽደቅ ይፈልጋል', descriptionEn: 'Once a handler has started review, an employee withdrawal is a request the handler must approve.', descriptionAm: 'ግምገማ ከተጀመረ በኋላ የሠራተኛ ቅሬታ ማንሳት በአካሉ መጽደቅ ያለበት ጥያቄ ነው።', validationRules: ['required', 'boolean'], sortOrder: 40),
                'committee_min_members' => self::field(type: 'integer', default: 3, labelEn: 'Committee Minimum Members', labelAm: 'የኮሚቴ ዝቅተኛ አባላት', descriptionEn: 'Active members a grievance committee needs to handle cases (first-module baseline: 3).', descriptionAm: 'የቅሬታ ኮሚቴ ጉዳዮችን ለማየት የሚያስፈልጉት ንቁ አባላት (የመጀመሪያው ሞጁል መነሻ፡ 3)።', validationRules: ['required', 'integer', 'min:1', 'max:25'], sortOrder: 50),
                'committee_max_members' => self::field(type: 'integer', default: 5, labelEn: 'Committee Maximum Members', labelAm: 'የኮሚቴ ከፍተኛ አባላት', descriptionEn: 'Upper limit of active members (first-module baseline: 5).', descriptionAm: 'የንቁ አባላት ከፍተኛ ገደብ (የመጀመሪያው ሞጁል መነሻ፡ 5)።', validationRules: ['required', 'integer', 'min:1', 'max:25'], sortOrder: 60),
                'committee_require_writer' => self::field(type: 'boolean', default: true, labelEn: 'Committee Requires a Writer', labelAm: 'ኮሚቴ ጸሐፊ ያስፈልገዋል', descriptionEn: 'Exactly one Chairperson is always required; this also requires exactly one Writer.', descriptionAm: 'በትክክል አንድ ሰብሳቢ ሁልጊዜ ያስፈልጋል፤ ይህ ደግሞ በትክክል አንድ ጸሐፊ ይጠይቃል።', validationRules: ['required', 'boolean'], sortOrder: 70),
                'quorum_rule' => self::field(type: 'select', default: 'none', labelEn: 'Committee Quorum Rule', labelAm: 'የኮሚቴ ምልዓተ ጉባኤ ደንብ', descriptionEn: 'Blocks committee decisions when not met. "none" until policy defines a quorum.', descriptionAm: 'ካልተሟላ የኮሚቴ ውሳኔ ይታገዳል። ፖሊሲ እስኪወስን "none"።', options: ['none', 'majority', 'all', 'fixed_count'], validationRules: ['required', 'in:none,majority,all,fixed_count'], sortOrder: 80),
                'quorum_fixed_count' => self::field(type: 'integer', default: 0, labelEn: 'Quorum Member Count', labelAm: 'የምልዓተ ጉባኤ አባላት ብዛት', descriptionEn: 'Used when the quorum rule is fixed_count.', descriptionAm: 'ደንቡ fixed_count ሲሆን ጥቅም ላይ ይውላል።', validationRules: ['required', 'integer', 'min:0', 'max:25'], sortOrder: 90),
                'voting_enabled' => self::field(type: 'boolean', default: false, labelEn: 'Committee Voting', labelAm: 'የኮሚቴ ድምጽ አሰጣጥ', descriptionEn: 'Members record concur/dissent/abstain votes on a decision draft. Off unless the process uses voting.', descriptionAm: 'አባላት በውሳኔ ረቂቅ ላይ ድምጽ ይሰጣሉ። ሂደቱ ድምጽ ካልተጠቀመ ጠፍቶ ይቆያል።', validationRules: ['required', 'boolean'], sortOrder: 100),
                'dissent_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Allow Dissenting Opinions', labelAm: 'የተለየ ሀሳብ መመዝገብ ይፈቀድ', descriptionEn: 'A member may record a dissenting remark; it never changes the outcome.', descriptionAm: 'አባል የተለየ ሀሳብ መመዝገብ ይችላል፤ ውጤቱን አይቀይርም።', validationRules: ['required', 'boolean'], sortOrder: 110),
                'unit_staff_see_all_cases' => self::field(type: 'boolean', default: false, labelEn: 'Team Staff See All Team Cases', labelAm: 'የቡድን ሠራተኞች ሁሉንም ጉዳዮች ያያሉ', descriptionEn: 'Off (recommended): at a Team/Directorate stage only the assigning officer and case officers see the case.', descriptionAm: 'ሲጠፋ (ይመከራል)፡ በቡድን/ዳይሬክቶሬት ደረጃ መዳቢው እና የጉዳዩ ኃላፊዎች ብቻ ያያሉ።', validationRules: ['required', 'boolean'], sortOrder: 120),
                'due_soon_days' => self::field(type: 'integer', default: 1, labelEn: 'Due-Soon Window (working days)', labelAm: 'የቀረበ ጊዜ መስኮት (የሥራ ቀናት)', descriptionEn: 'A stage is shown as due soon this many working days before its deadline.', descriptionAm: 'ደረጃው ከጊዜ ገደቡ ይህን ያህል የሥራ ቀናት ቀደም ብሎ "ጊዜው ቀርቧል" ይባላል።', validationRules: ['required', 'integer', 'min:0', 'max:30'], sortOrder: 140),
                'appeal_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Employee Appeal Allowed', labelAm: 'የሠራተኛ ይግባኝ ተፈቅዷል', descriptionEn: 'An employee may appeal an issued decision to the next configured level within the appeal window.', descriptionAm: 'ሠራተኛ በወጣ ውሳኔ ላይ በይግባኝ ጊዜ ውስጥ ወደሚቀጥለው አካል ይግባኝ ማለት ይችላል።', validationRules: ['required', 'boolean'], sortOrder: 150),
                'auto_close_after_appeal_window' => self::field(type: 'boolean', default: false, labelEn: 'Close When Appeal Window Expires', labelAm: 'የይግባኝ ጊዜ ሲያበቃ ጉዳዩ ይዘጋ', descriptionEn: 'Cases with an issued decision close automatically once the appeal window passes without an appeal.', descriptionAm: 'ውሳኔ የወጣላቸው ጉዳዮች ይግባኝ ሳይቀርብ የይግባኝ ጊዜው ሲያልፍ ራሳቸው ይዘጋሉ።', validationRules: ['required', 'boolean'], sortOrder: 160),
                'allow_self_approval' => self::field(type: 'boolean', default: false, labelEn: 'Allow Self-Approval', labelAm: 'ራስን ማጽደቅ ይፈቀድ', descriptionEn: 'Off (recommended): whoever prepared a decision cannot also approve it.', descriptionAm: 'ሲጠፋ (ይመከራል)፡ ውሳኔ ያዘጋጀ ሰው ራሱ ማጽደቅ አይችልም።', validationRules: ['required', 'boolean'], sortOrder: 170),
                'evidence_max_size_kb' => self::field(type: 'integer', default: 10240, labelEn: 'Evidence Max File Size (KB)', labelAm: 'የማስረጃ ፋይል ከፍተኛ መጠን (KB)', validationRules: ['required', 'integer', 'min:256', 'max:51200'], sortOrder: 180),
                'evidence_allowed_extensions' => self::field(type: 'multiselect', default: ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'mp3', 'm4a', 'mp4', 'eml'], labelEn: 'Evidence File Types', labelAm: 'የማስረጃ ፋይል ዓይነቶች', descriptionEn: 'The detected MIME type must also match; the extension alone is never trusted.', descriptionAm: 'የተገኘው MIME ዓይነትም መዛመድ አለበት፤ ቅጥያው ብቻ አይታመንም።', options: ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'csv', 'mp3', 'm4a', 'wav', 'mp4', 'eml'], validationRules: ['required', 'array', 'min:1'], sortOrder: 190),
                'retention_years' => self::field(type: 'integer', default: 0, labelEn: 'Retention Period (years)', labelAm: 'የማቆያ ጊዜ (ዓመታት)', descriptionEn: 'Years a closed case is retained before it becomes eligible for archive. 0 = not set by policy (never auto-eligible). Legal holds always prevent archive.', descriptionAm: 'የተዘጋ ጉዳይ ለማህደር ብቁ ከመሆኑ በፊት የሚቆይባቸው ዓመታት። 0 = በፖሊሲ አልተወሰነም። የሕግ እገዳ ሁልጊዜ ማህደርን ይከለክላል።', validationRules: ['required', 'integer', 'min:0', 'max:100'], sortOrder: 200),
                'report_min_group_size' => self::field(type: 'integer', default: 5, labelEn: 'Report Privacy Threshold', labelAm: 'የሪፖርት ግላዊነት ገደብ', descriptionEn: 'Aggregate report rows with fewer cases than this are suppressed so individuals cannot be singled out.', descriptionAm: 'ከዚህ ያነሰ ጉዳይ ያላቸው የሪፖርት ረድፎች ግለሰቦች እንዳይለዩ ይደበቃሉ።', validationRules: ['required', 'integer', 'min:1', 'max:50'], sortOrder: 210),
                'sms_notices_enabled' => self::field(type: 'boolean', default: false, labelEn: 'SMS Notices', labelAm: 'የSMS ማሳወቂያዎች', descriptionEn: 'Send a short SMS notice (case number and "action required" only, never content) through the configured SMS gateway.', descriptionAm: 'በተዋቀረው የSMS መግቢያ አጭር ማሳወቂያ ይላኩ (የጉዳይ ቁጥር እና "እርምጃ ያስፈልጋል" ብቻ፤ ይዘት በፍጹም አይላክም)።', validationRules: ['required', 'boolean'], sortOrder: 220),
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function groups(): array
    {
        return array_keys(self::definitions());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function group(string $group): array
    {
        return self::definitions()[$group] ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function definition(string $group, string $key): ?array
    {
        return self::definitions()[$group][$key] ?? null;
    }

    public static function exists(string $group, string $key): bool
    {
        return self::definition($group, $key) !== null;
    }

    /**
     * @return array<int, string>
     */
    public static function publicShareableKeys(): array
    {
        return [
            'app.name',
            'app.name_am',
            'app.short_name',
            'app.official_name_en',
            'app.official_name_am',
            'general.organization_name',
            'general.city_name_en',
            'general.city_name_am',
            'general.bureau_name_en',
            'general.bureau_name_am',
            'general.support_email',
            'general.support_phone',
            'general.system_environment_label',
            'general.help_center_url',
            'general.privacy_policy_url',
            'general.terms_url',
            'general.login_page_message_en',
            'general.login_page_message_am',
            'general.login_card_photo_urls',
            'general.identity_system_logo_url',
            'general.favicon_url',
            'general.seal_url',
            'localization.default_locale',
            'localization.fallback_locale',
            'localization.supported_locales',
            'localization.timezone',
            'localization.date_format',
            'localization.datetime_format',
            'appearance.ui_style',
            'appearance.default_theme',
            'appearance.primary_color',
            'appearance.secondary_color',
            'appearance.accent_color',
            'appearance.table_density',
            'appearance.button_style',
            'appearance.card_radius',
            'appearance.allow_user_theme_switching',
            'appearance.sidebar_compact_default',
            'appearance.show_language_switcher',
            'appearance.enable_ui_animations',
            'appearance.default_page_size',
            'security.maintenance_banner_enabled',
            'security.maintenance_banner_message_en',
            'security.maintenance_banner_message_am',
            // ID Cards
            'id_cards.template',
            'id_cards.front_bg_from',
            'id_cards.front_bg_to',
            'id_cards.front_text_primary',
            'id_cards.front_text_secondary',
            'id_cards.front_name_font_size',
            'id_cards.front_label_font_size',
            'id_cards.show_photo',
            'id_cards.show_card_number',
            'id_cards.show_qr',
            'id_cards.show_return_notice',
            'id_cards.back_bg_from',
            'id_cards.back_bg_to',
            'id_cards.back_text_color',
            'id_cards.back_notice_am',
            'id_cards.back_notice_en',
            'id_cards.show_magnetic_stripe',
            'id_cards.qr_size',
            'id_cards.card_padding',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function secretKeys(): array
    {
        $secretKeys = [];

        foreach (self::definitions() as $group => $fields) {
            foreach ($fields as $key => $definition) {
                if (($definition['is_encrypted'] ?? false) === true) {
                    $secretKeys[] = "{$group}.{$key}";
                }
            }
        }

        return $secretKeys;
    }

    /** @return array<string, array<string, mixed>> */
    private static function transportFields(): array
    {
        return [
            'require_pass_for_scan' => self::field(type: 'boolean', default: true, labelEn: 'Require a route assignment to board', labelAm: 'ለመሳፈር የመስመር ምደባ ያስፈልጋል', validationRules: ['required', 'boolean'], sortOrder: 10),
            'allow_pay_as_you_go' => self::field(type: 'boolean', default: false, labelEn: 'Accept boarding without an assignment as pay-as-you-go', labelAm: 'ያለ ምደባ የሚሳፈሩ ሠራተኞች በተጠቀሙበት ልክ ከፍለው እንዲሳፈሩ ይፈቀድ', validationRules: ['required', 'boolean'], sortOrder: 20),
            'organization_grants_board_without_pass' => self::field(type: 'boolean', default: true, labelEn: 'Organization-level eligibility boards without an individual assignment', labelAm: 'የተቋም ደረጃ ብቁነት ያለ ግለሰብ ምደባ ያሳፍራል', validationRules: ['required', 'boolean'], sortOrder: 30),
            'alternative_route_policy' => self::field(type: 'select', default: 'deny', labelEn: 'Boarding a route other than the assigned one', labelAm: 'ከተመደበው ውጭ ባለ መስመር መሳፈር', options: ['deny', 'allow_same_provider', 'allow_any_eligible'], validationRules: ['required', 'in:deny,allow_same_provider,allow_any_eligible'], sortOrder: 40),
            'qr_enabled' => self::field(type: 'boolean', default: true, labelEn: 'QR boarding enabled', labelAm: 'የQR መሳፈር ነቅቷል', validationRules: ['required', 'boolean'], sortOrder: 50),
            'nfc_enabled' => self::field(type: 'boolean', default: false, labelEn: 'NFC boarding enabled', labelAm: 'የNFC መሳፈር ነቅቷል', validationRules: ['required', 'boolean'], sortOrder: 60),
            'scan_nonce_required' => self::field(type: 'boolean', default: true, labelEn: 'Require a scan reference on every scan', labelAm: 'በእያንዳንዱ ቅኝት የቅኝት ማጣቀሻ ያስፈልጋል', validationRules: ['required', 'boolean'], sortOrder: 70),
            'require_trip_for_boarding' => self::field(type: 'boolean', default: true, labelEn: 'Every boarding needs an active trip', labelAm: 'እያንዳንዱ መሳፈር ንቁ ጉዞ ያስፈልገዋል', validationRules: ['required', 'boolean'], sortOrder: 80),
            'duplicate_boarding_policy' => self::field(type: 'select', default: 'one_per_direction_per_day', labelEn: 'Duplicate boarding policy', labelAm: 'የድግግሞሽ መሳፈር ፖሊሲ', options: ['one_per_trip', 'one_per_direction_per_day'], validationRules: ['required', 'in:one_per_trip,one_per_direction_per_day'], sortOrder: 90),
            'capacity_enforcement' => self::field(type: 'select', default: 'block', labelEn: 'When a vehicle is full', labelAm: 'ተሽከርካሪ ሲሞላ', options: ['block', 'warn'], validationRules: ['required', 'in:block,warn'], sortOrder: 100),
            'manual_exception_enabled' => self::field(type: 'boolean', default: true, labelEn: 'Manual boarding exceptions allowed', labelAm: 'በእጅ የመሳፈር ልዩ ሁኔታዎች ተፈቅደዋል', validationRules: ['required', 'boolean'], sortOrder: 110),
            'manual_exceptions_alert_threshold' => self::field(type: 'integer', default: 5, labelEn: 'Manual exceptions per trip before an alert', labelAm: 'ማስጠንቀቂያ በፊት በአንድ ጉዞ የሚፈቀዱ በእጅ ልዩ ሁኔታዎች', validationRules: ['required', 'integer', 'min:1', 'max:100'], sortOrder: 120),
            'offline_enabled' => self::field(type: 'boolean', default: false, labelEn: 'Offline boarding sync enabled', labelAm: 'ከመስመር ውጭ የመሳፈር ማመሳሰል ነቅቷል', validationRules: ['required', 'boolean'], sortOrder: 130),
            'offline_grace_minutes' => self::field(type: 'integer', default: 240, labelEn: 'Minutes an offline boarding may wait before sync', labelAm: 'ከመስመር ውጭ መሳፈር ከማመሳሰል በፊት የሚጠብቀው ደቂቃዎች', validationRules: ['required', 'integer', 'min:5', 'max:4320'], sortOrder: 140),
            'device_inactivity_timeout_minutes' => self::field(type: 'integer', default: 1440, labelEn: 'Minutes without contact before a device counts as inactive', labelAm: 'መሣሪያ እንደ ቦዝኗል ከመቆጠሩ በፊት ያለ ግንኙነት ደቂቃዎች', validationRules: ['required', 'integer', 'min:5', 'max:43200'], sortOrder: 150),
            'settlement_requires_distinct_approver' => self::field(type: 'boolean', default: true, labelEn: 'A statement must be approved by someone other than its computer', labelAm: 'መግለጫ ከሰላው ሰው በተለየ ሰው መጽደቅ አለበት', validationRules: ['required', 'boolean'], sortOrder: 160),
            'gps_retention_days' => self::field(type: 'integer', default: 90, labelEn: 'Days vehicle positions are kept', labelAm: 'የተሽከርካሪ አቀማመጦች የሚቆዩበት ቀናት', validationRules: ['required', 'integer', 'min:1', 'max:3650'], sortOrder: 170),
        ];
    }

    /** Sample photos for the sign-in page's animated ID card, in display order. */
    public const LOGIN_CARD_PHOTO_KEYS = ['login_card_photo_1', 'login_card_photo_2', 'login_card_photo_3'];

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function loginCardPhotoFields(): array
    {
        $fields = [];
        foreach (self::LOGIN_CARD_PHOTO_KEYS as $index => $key) {
            $number = $index + 1;
            $fields[$key] = self::field(
                type: 'image',
                default: null,
                labelEn: "Sign-in card photo {$number}",
                labelAm: "የመግቢያ ካርድ ፎቶ {$number}",
                descriptionEn: 'Shown on the ID card animated on the public sign-in page, to everyone who opens it. Use a photo of someone who has agreed, or a model photo, never one taken from employee records.',
                descriptionAm: 'በይፋዊው የመግቢያ ገጽ ላይ በሚንቀሳቀሰው መታወቂያ ካርድ ላይ ገጹን ለሚከፍት ሁሉ ይታያል። የተስማማ ሰው ፎቶ ወይም የናሙና ፎቶ ብቻ ይጠቀሙ፤ ከሠራተኛ መዝገብ የተወሰደ ፎቶ በፍጹም አይጠቀሙ።',
                isPublic: true,
                validationRules: ['nullable', 'file', 'mimes:jpg,jpeg,png,webp'],
                sortOrder: 150 + $number,
            );
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private static function field(
        string $type,
        mixed $default,
        string $labelEn,
        string $labelAm,
        ?string $descriptionEn = null,
        ?string $descriptionAm = null,
        bool $isPublic = false,
        bool $isEncrypted = false,
        bool $isRequired = false,
        ?array $options = null,
        array $validationRules = [],
        int $sortOrder = 0,
        bool $templateManaged = false,
    ): array {
        return [
            'type' => $type,
            'default' => $default,
            'label_en' => $labelEn,
            'label_am' => $labelAm,
            'description_en' => $descriptionEn,
            'description_am' => $descriptionAm,
            'is_public' => $isPublic,
            'is_encrypted' => $isEncrypted,
            'is_required' => $isRequired,
            'options' => $options,
            'validation_rules' => $validationRules,
            'sort_order' => $sortOrder,
            // Design now lives on each ID card template. These stay readable as
            // the fallback for templates that override nothing, but are hidden
            // from System Settings so the two places cannot disagree.
            'template_managed' => $templateManaged,
        ];
    }
}
