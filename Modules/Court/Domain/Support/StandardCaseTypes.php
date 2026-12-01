<?php

declare(strict_types=1);

namespace Modules\Court\Domain\Support;

use Illuminate\Support\Facades\DB;

/**
 * The court's three services, as its approved structure study (Megabit 2017 E.C.,
 * parts three and five) names them, offered as case types: a petition or direct
 * suit, an appeal, and an application for leave to appeal out of time. The appeal
 * matters are those of Proclamation 86/2017 as the study quotes them.
 *
 * The names are the study's own Amharic wording: a case type has one name, and
 * the court's files are kept in Amharic. The prefixes start the case numbers
 * (CaseNumbers); they are a suggestion the court can change on the Case Types page.
 */
final class StandardCaseTypes
{
    /** @var list<array{name: string, prefix: string, description: string}> */
    public const TYPES = [
        [
            'name' => 'አቤቱታ ወይም ቀጥታ ክስ',
            'prefix' => 'አቤ',
            'description' => 'አቤቱታ ወይም ቀጥታ ክስ መቀበልና መርምሮ ውሳኔ መስጠት፤ ለምሳሌ የሥራ መልቀቂያ እና የአገልግሎት ማስረጃ ለማግኘት የሚቀርብ ጥያቄ።',
        ],
        [
            'name' => 'የይግባኝ አቤቱታ',
            'prefix' => 'ይግ',
            'description' => 'በመንግሥት ሠራተኞች የሚቀርብ ይግባኝ (አዋጅ ቁጥር 86/2017)፦ ከሕግ ውጪ ከሥራ መታገድ ወይም አገልግሎት መቋረጥ፣ በከባድ የዲሲፕሊን ቅጣት ውሳኔ የተሰጠባቸው ጉዳዮች፣ ከሕግ ውጪ የደመወዝ ወይም ሌሎች ክፍያዎች መያዝ ወይም መቆረጥ፣ በሥራ ምክንያት ከደረሰ ጉዳት የመነጨ መብት መጓደል፣ በቅሬታ አጣሪ ኮሚቴ ታይተው ውሳኔ የተሰጠባቸው ጉዳዮች።',
        ],
        [
            'name' => 'በወቅቱ ያልቀረበ የይግባኝ ማስፈቀጃ አቤቱታ',
            'prefix' => 'ይማ',
            'description' => 'ይግባኙ በወቅቱ ያልቀረበበትን ምክንያት መርምሮ ይግባኙ እንዲቀርብ መፍቀድ ወይም አለመፍቀድ።',
        ],
    ];

    /**
     * The standard types the court does not have yet (matched by name).
     *
     * @return list<array{name: string, prefix: string, description: string}>
     */
    public static function missing(): array
    {
        $present = DB::table('court_case_types')->whereIn('name', array_column(self::TYPES, 'name'))->pluck('name')->all();

        return array_values(array_filter(self::TYPES, fn (array $type): bool => ! in_array($type['name'], $present, true)));
    }

    /** Adds the standard types that are missing; the others are left as the court has them. Returns how many were added. */
    public static function load(): int
    {
        $missing = self::missing();
        foreach ($missing as $type) {
            DB::table('court_case_types')->insert([...$type, 'created_at' => now(), 'updated_at' => now()]);
        }

        return count($missing);
    }
}
