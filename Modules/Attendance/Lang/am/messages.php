<?php

declare(strict_types=1);

return [
    'no_employee' => 'መለያዎ ከሠራተኛ መዝገብ ጋር አልተገናኘም።',

    'fields' => [
        'work_date' => 'ቀን',
        'check_in' => 'የመግቢያ ሰዓት',
        'check_out' => 'የመውጫ ሰዓት',
        'reason' => 'ምክንያት',
        'decision_note' => 'የውሳኔው ምክንያት',
        'device_name' => 'የመሣሪያው ስም',
        'location' => 'የተተከለበት ቦታ',
        'methods' => 'ሠራተኛን የሚለይበት መንገድ',
        'organization' => 'ተቋም',
        'starts_on' => 'የሚጀመርበት ቀን',
        'late_grace_minutes' => 'የማርፈድ መታገሻ ደቂቃ',
        'early_grace_minutes' => 'ቀድሞ የመውጣት መታገሻ ደቂቃ',
        'correction_window_days' => 'እርማት የሚጠየቅበት የጊዜ ገደብ',
        'check_in_pattern' => 'በቀን የሚጠበቀው የምዝገባ ብዛት',
        'duplicate_window_minutes' => 'እንደ አንድ የሚቆጠሩ ተደጋጋሚ ምዝገባዎች',
        'correction_route' => 'እርማቱን የሚወስነው አካል',
        'settings_reason' => 'ተቋሙ የራሱ ቅንብር የሚያስፈልገው ምክንያት',
    ],

    'correction' => [
        'already_pending' => 'ለዚህ ቀን የቀረበ እርማት ውሳኔ እየጠበቀ ነው።',
        'not_pending' => 'ይህ እርማት ቀደም ብሎ ተወስኗል።',
        'not_tracked' => 'በዚህ ቀን በተቋሙ የሰዓት ቁጥጥር አልተጀመረም።',
        'future' => 'ገና ያልደረሰ ሰዓት መመዝገብ አይቻልም።',
        'too_old' => 'እርማት መጠየቅ የሚቻለው በ:days ቀናት ውስጥ ብቻ ነው።',
        'time_required' => 'የመግቢያ ሰዓቱን፣ የመውጫ ሰዓቱን ወይም ሁለቱንም ያስገቡ።',
        'out_before_in' => 'የመውጫ ሰዓቱ ከመግቢያ ሰዓቱ በኋላ መሆን አለበት።',
    ],

    'flash' => [
        'correction_sent' => 'የእርማት ጥያቄዎ ለውሳኔ ተልኳል።',
        'correction_cancelled' => 'የእርማት ጥያቄው ተመልሷል።',
        'correction_recorded' => 'እርማቱ ተመዝግቦ የቀኑ ሂሳብ እንደገና ተሠርቷል።',
        'correction_approved' => 'እርማቱ ጸድቆ የቀኑ ሂሳብ እንደገና ተሠርቷል።',
        'correction_rejected' => 'እርማቱ ተቀባይነት አላገኘም።',
        'device_registered' => 'መሣሪያው ተመዝግቧል። ቁልፉን አሁኑኑ ይቅዱ፤ የሚታየው አንድ ጊዜ ብቻ ነው።',
        'device_saved' => 'የመሣሪያው መረጃ ተቀምጧል።',
        'device_key_renewed' => 'አዲስ ቁልፍ ተሠርቷል። የቀድሞው ቁልፍ ከእንግዲህ አይሠራም። አዲሱን አሁኑኑ ይቅዱ።',
        'device_suspended' => 'መሣሪያው ቆሟል። እስኪቀጥል ድረስ የሚልካቸው ምዝገባዎች አይቀበሉም።',
        'device_resumed' => 'መሣሪያው ሥራውን ቀጥሏል።',
        'device_revoked' => 'መሣሪያው ተሰርዟል። ቁልፉ ከእንግዲህ አይሠራም።',
        'settings_saved' => 'የሰዓት መቆጣጠሪያ ቅንብሮች ተቀምጠዋል።',
        'settings_follow_city' => 'ተቋሙ ወደ ከተማ አቀፉ ቅንብር ተመልሷል።',
    ],

    'report' => [
        'employee_number' => 'የሠራተኛ ቁጥር',
        'employee' => 'ሠራተኛ',
        'working_days' => 'የሥራ ቀናት',
        'present' => 'በሰዓቱ የገቡበት',
        'late' => 'ያረፈዱበት',
        'incomplete' => 'ያልተሟላ',
        'absent' => 'የቀሩበት',
        'on_leave' => 'በፈቃድ ላይ',
        'late_minutes' => 'ያረፈዱበት ደቂቃ',
        'early_leave_minutes' => 'ቀድመው የወጡበት ደቂቃ',
        'worked_hours' => 'የሠሩበት ሰዓት',
    ],

    'notifications' => [
        'action' => 'ይክፈቱ',
        'submitted_subject' => 'ውሳኔ የሚጠብቅ የሰዓት እርማት',
        'submitted_body' => 'አንድ ሠራተኛ በ:date ያለውን የሰዓት መዝገብ እንዲታረም ጠይቀዋል።',
        'approved_subject' => 'የሰዓት እርማትዎ ጸድቋል',
        'approved_body' => 'የ:date የሰዓት እርማት ጥያቄዎ ጸድቋል።',
        'rejected_subject' => 'የሰዓት እርማትዎ ተቀባይነት አላገኘም',
        'rejected_body' => 'የ:date የሰዓት እርማት ጥያቄዎ ተቀባይነት አላገኘም። ምክንያቱን ለማንበብ ይክፈቱት።',
        'recorded_subject' => 'የሰው ሀብት የሰዓት መዝገብዎን አርሟል',
        'recorded_body' => 'የሰው ሀብት ክፍል የ:date የሰዓት መዝገብዎን አርሟል።',
    ],
];
