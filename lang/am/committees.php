<?php

// የሠራተኛ የኮሚቴ አባልነት (ADR 0043)፦ ማሳወቂያዎችና የሚና ስሞች።
return [
    'roles' => [
        'chairperson' => 'ሰብሳቢ',
        'writer' => 'ጸሐፊ',
        'member' => 'አባል',
    ],
    'notifications' => [
        'title' => 'የኮሚቴ አባልነት',
        'named_pending' => 'የ:committee :role ሆነው ተመድበዋል። ኮሚቴው ሲጸድቅ በድጋሚ ይነገርዎታል።',
        'appointed' => 'አሁን የ:committee :role ነዎት። የኮሚቴ ሥራዎ «የእኔ ኮሚቴዎች» ገጽ ላይ ይገኛል።',
        'committee_approved' => ':committee ጸድቋል። በኮሚቴው ውስጥ :role ሆነው ያገለግላሉ፤ የኮሚቴ ሥራዎ «የእኔ ኮሚቴዎች» ገጽ ላይ ይገኛል።',
        'term_ended' => 'የ:committee :role ሆነው ያገለገሉበት የሥራ ዘመን አብቅቷል።',
        'open' => 'የእኔ ኮሚቴዎችን ይክፈቱ',
    ],
];
