<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Common allowance types of the civil service, with no figures (ADR 0054,
 * decision 5): the institutions enter the amounts. The codes are stable for
 * the exporter of phase 2.
 */
return new class extends Migration
{
    /** @var array<int, array{code: string, en: string, am: string, calc: string, taxable: bool, pensionable: bool}> */
    private const TYPES = [
        ['code' => 'housing', 'en' => 'Housing allowance', 'am' => 'የቤት አበል', 'calc' => 'fixed', 'taxable' => true, 'pensionable' => false],
        ['code' => 'transport', 'en' => 'Transport allowance', 'am' => 'የትራንስፖርት አበል', 'calc' => 'fixed', 'taxable' => true, 'pensionable' => false],
        ['code' => 'position', 'en' => 'Position allowance', 'am' => 'የኃላፊነት አበል', 'calc' => 'fixed', 'taxable' => true, 'pensionable' => false],
        ['code' => 'hardship', 'en' => 'Hardship allowance', 'am' => 'የአስቸጋሪ ሁኔታ አበል', 'calc' => 'percent', 'taxable' => true, 'pensionable' => false],
        ['code' => 'telephone', 'en' => 'Telephone allowance', 'am' => 'የስልክ አበል', 'calc' => 'fixed', 'taxable' => true, 'pensionable' => false],
        ['code' => 'representation', 'en' => 'Representation allowance', 'am' => 'የውክልና አበል', 'calc' => 'fixed', 'taxable' => true, 'pensionable' => false],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::TYPES as $order => $type) {
            $exists = DB::table('pay_allowance_types')->where('code', $type['code'])->exists();
            if ($exists) {
                continue;
            }
            DB::table('pay_allowance_types')->insert([
                'id' => (string) Str::uuid(),
                'code' => $type['code'],
                'name_en' => $type['en'],
                'name_am' => $type['am'],
                'calc_method' => $type['calc'],
                'default_amount' => null,
                'default_percent' => null,
                'is_taxable' => $type['taxable'],
                'is_pensionable' => $type['pensionable'],
                'is_active' => true,
                'is_system' => true,
                'sort_order' => ($order + 1) * 10,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('pay_allowance_types')->whereIn('code', array_column(self::TYPES, 'code'))->where('is_system', true)->delete();
    }
};
