<?php

/**
 * Prepares the scratch copy used for the user manual screenshots.
 *
 * Run only against the scratch database:
 *   DB_DATABASE=agelgay_manual_scratch CACHE_STORE=array php reports/user-manual/tools/prepare_scratch.php <credentials-file>
 *
 * It gives every employee a made-up name (no real person appears in a
 * screenshot), removes photos and contact details, and creates three demo
 * accounts: an employee, the head of that employee's work unit, and an HR
 * officer. The sign-in details are written to the file given as argument.
 */

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

const SCRATCH = 'agelgay_manual_scratch';
const BUREAU = '01a0429d-5228-700a-ab68-83b818e4b185';
const UNIT = '01a04e60-f313-7223-af57-cf2dc9cf2240';

if (DB::connection()->getDatabaseName() !== SCRATCH) {
    fwrite(STDERR, 'Refusing to run: connected to '.DB::connection()->getDatabaseName()."\n");
    exit(1);
}
if (empty($argv[1])) {
    fwrite(STDERR, "Give the credentials file path.\n");
    exit(1);
}

// Nothing may leave the scratch copy: the copied queue is emptied, outgoing
// mail goes to the log, SMS and Telegram are off, phone numbers are removed.
DB::table('jobs')->delete();
DB::table('system_settings')->where('key', 'mail_mailer')->update(['value' => 'log']);
DB::table('system_settings')->whereIn('key', [
    'email_notifications_enabled', 'email_urgent_announcements', 'sms_notifications_enabled',
    'sms_emergency_announcements', 'sms_notices_enabled', 'telegram_notifications_enabled',
])->update(['value' => 'false']);
DB::table('users')->update(['phone_number' => null]);

$female = [['ሰላማዊት', 'Selamawit'], ['ትዕግሥት', 'Tigist'], ['ሐና', 'Hana'], ['ብርቱካን', 'Birtukan'], ['መሠረት', 'Meseret'], ['አልማዝ', 'Almaz'], ['ዘነበች', 'Zenebech'], ['ሮማን', 'Roman'], ['ገነት', 'Genet'], ['ሙሉነሽ', 'Mulunesh'], ['ፀሐይ', 'Tsehay'], ['ወይንሸት', 'Woinshet'], ['አስቴር', 'Aster'], ['ሊዲያ', 'Lidiya'], ['ማርታ', 'Marta'], ['እመቤት', 'Emebet'], ['ራሔል', 'Rahel'], ['ስንታየሁ', 'Sintayehu'], ['ቤተልሔም', 'Betelhem'], ['የሺ', 'Yeshi']];
$male = [['ዳዊት', 'Dawit'], ['ሳሙኤል', 'Samuel'], ['ተስፋዬ', 'Tesfaye'], ['ግርማ', 'Girma'], ['መላኩ', 'Melaku'], ['ሰለሞን', 'Solomon'], ['ዮሐንስ', 'Yohannes'], ['አበበ', 'Abebe'], ['ታደሰ', 'Tadesse'], ['ብርሃኑ', 'Berhanu'], ['ኤልያስ', 'Elias'], ['ፍቅሩ', 'Fikru'], ['ሙሉጌታ', 'Mulugeta'], ['ነጋሽ', 'Negash'], ['ወንድወሰን', 'Wondwosen'], ['ያሬድ', 'Yared'], ['ዘላለም', 'Zelalem'], ['ሀብታሙ', 'Habtamu'], ['እንዳለ', 'Endale'], ['ከበደ', 'Kebede']];
$fathers = [['መኮንን', 'Mekonnen'], ['ተክሌ', 'Tekle'], ['ደምሴ', 'Demissie'], ['ወልዴ', 'Wolde'], ['አየለ', 'Ayele'], ['በቀለ', 'Bekele'], ['ገብሬ', 'Gebre'], ['ሽፈራው', 'Shiferaw'], ['ለማ', 'Lemma'], ['አስፋው', 'Asfaw'], ['ንጉሤ', 'Nigussie'], ['ደስታ', 'Desta'], ['ታምራት', 'Tamrat'], ['ዓለሙ', 'Alemu'], ['መንግሥቱ', 'Mengistu'], ['ጥላሁን', 'Tilahun'], ['ወርቁ', 'Worku']];
$grand = [['ኃይሌ', 'Haile'], ['ተሰማ', 'Tessema'], ['ዘውዴ', 'Zewde'], ['አበራ', 'Abera'], ['ገመቹ', 'Gemechu'], ['ይማም', 'Yimam'], ['ባዩ', 'Bayu'], ['ረታ', 'Reta'], ['ክንፈ', 'Kinfe'], ['ጌታቸው', 'Getachew'], ['ሞላ', 'Molla'], ['ፈለቀ', 'Feleke'], ['አድማሱ', 'Admasu']];

$employees = DB::table('employees')->orderBy('id')->get(['id', 'gender']);
foreach ($employees as $i => $employee) {
    $firsts = $employee->gender === 'male' ? $male : $female;
    $f = $firsts[$i % count($firsts)];
    $m = $fathers[intdiv($i, 3) % count($fathers)];
    $l = $grand[intdiv($i, 7) % count($grand)];
    DB::table('employees')->where('id', $employee->id)->update([
        'first_name' => $f[0],
        'middle_name' => $m[0],
        'last_name' => $l[0],
        'full_name' => "{$f[0]} {$m[0]} {$l[0]}",
        'name_en' => "{$f[1]} {$m[1]} {$l[1]}",
        'photo_path' => null,
        'signature_path' => null,
        'phone' => null,
        'email' => null,
        'address' => null,
        'emergency_contact_name' => null,
        'emergency_contact_name_en' => null,
        'emergency_contact_phone' => null,
        'is_demo' => 1,
    ]);
}

$unit = DB::table('employee_assignments as a')
    ->join('positions as p', 'p.id', '=', 'a.position_id')
    ->where('a.organization_unit_id', UNIT)->where('a.is_current', 1)
    ->orderByDesc('p.is_unit_head')->orderBy('a.employee_id')
    ->get(['a.employee_id', 'p.is_unit_head']);
$head = $unit->firstWhere('is_unit_head', 1)->employee_id;
$member = $unit->where('is_unit_head', 0)->last()->employee_id;
$hrEmployee = DB::table('employees')->whereNotIn('id', $unit->pluck('employee_id'))
    ->whereNotIn('id', DB::table('users')->whereNotNull('employee_id')->pluck('employee_id'))
    ->orderBy('id')->value('id');

$password = Str::password(16, true, true, false).'aA1!';
$accounts = [
    'manual.employee@example.test' => [$member, ['Employee']],
    'manual.head@example.test' => [$head, ['Employee']],
    'manual.hr@example.test' => [$hrEmployee, ['Employee', 'HR Officer']],
];
$lines = ["password for all three: {$password}"];
foreach ($accounts as $email => [$employeeId, $roles]) {
    $employee = DB::table('employees')->where('id', $employeeId)->first();
    $user = User::where('email', $email)->first() ?? new User;
    $user->forceFill([
        'name' => $employee->full_name,
        'email' => $email,
        'password' => Hash::make($password),
        'status' => 'active',
        'user_type' => 'staff',
        'employee_id' => $employee->id,
        'employee_reference' => $employee->employee_number,
        'default_organization_id' => BUREAU,
        'must_change_password' => false,
        'password_changed_at' => now(),
        'email_verified_at' => now(),
        'is_demo' => true,
    ])->save();
    $user->syncRoles($roles);
    if (! DB::table('user_organization_scopes')->where('user_id', $user->id)->exists()) {
        DB::table('user_organization_scopes')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'organization_id' => BUREAU,
            'scope_type' => 'self',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
    $lines[] = "{$email} | user {$user->id} | {$employee->full_name} | ".implode(', ', $roles);
}
file_put_contents($argv[1], implode("\n", $lines)."\n");
echo 'renamed '.count($employees).' employees, wrote '.count($accounts)." accounts\n";
