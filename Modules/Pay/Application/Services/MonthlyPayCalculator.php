<?php

declare(strict_types=1);

namespace Modules\Pay\Application\Services;

use Illuminate\Support\Collection;
use Modules\Pay\Domain\Models\EmployeeAllowance;
use Modules\Pay\Domain\Models\PayAllowanceType;

/**
 * The monthly figure of one employee (ADR 0054, decision 7), an estimate
 * until the pay run of phase 2 exists:
 *
 *   gross        = basic + allowances (percent types on the basic)
 *   pension base = basic + pensionable allowances
 *   taxable      = basic + taxable allowances
 *   tax          = by the brackets in force (rate on the taxable, minus the bracket's deduction)
 *   net          = gross − employee pension − tax
 *
 * With no rates entered the deductions are null and `rates_set` is false.
 */
class MonthlyPayCalculator
{
    public function __construct(private readonly PaySettings $settings) {}

    /**
     * @param  Collection<int, EmployeeAllowance>  $allowances  with their `type` loaded
     * @return array{basic: string, allowances: array<int, array{type_id: string, code: string, name_en: string, name_am: string, amount: string, taxable: bool, pensionable: bool}>, allowances_total: string, gross: string, pension_base: string, taxable: string, pension_employee: string|null, pension_employer: string|null, tax: string|null, net: string|null, rates_set: bool}
     */
    public function estimate(string|float $basic, Collection $allowances): array
    {
        $basic = round((float) $basic, 2);
        $lines = [];
        $total = 0.0;
        $pensionable = 0.0;
        $taxable = 0.0;
        foreach ($allowances as $allowance) {
            $type = $allowance->type;
            if (! $type instanceof PayAllowanceType) {
                continue;
            }
            $amount = self::amountOf($allowance, $type, $basic);
            $lines[] = [
                'type_id' => $type->id, 'code' => $type->code, 'name_en' => $type->name_en, 'name_am' => $type->name_am,
                'amount' => self::money($amount), 'taxable' => $type->is_taxable, 'pensionable' => $type->is_pensionable,
            ];
            $total += $amount;
            if ($type->is_pensionable) {
                $pensionable += $amount;
            }
            if ($type->is_taxable) {
                $taxable += $amount;
            }
        }

        $gross = $basic + $total;
        $pensionBase = $basic + $pensionable;
        $taxableIncome = $basic + $taxable;
        $rates = $this->settings->all();
        $ratesSet = $this->settings->ratesSet();

        $pensionEmployee = $rates[PaySettings::PENSION_EMPLOYEE] === null ? null : round($pensionBase * $rates[PaySettings::PENSION_EMPLOYEE] / 100, 2);
        $pensionEmployer = $rates[PaySettings::PENSION_EMPLOYER] === null ? null : round($pensionBase * $rates[PaySettings::PENSION_EMPLOYER] / 100, 2);
        $tax = $rates[PaySettings::TAX_BRACKETS] === [] ? null : self::taxOn($taxableIncome, $rates[PaySettings::TAX_BRACKETS]);
        $net = $ratesSet && $pensionEmployee !== null && $tax !== null ? round($gross - $pensionEmployee - $tax, 2) : null;

        return [
            'basic' => self::money($basic),
            'allowances' => $lines,
            'allowances_total' => self::money($total),
            'gross' => self::money($gross),
            'pension_base' => self::money($pensionBase),
            'taxable' => self::money($taxableIncome),
            'pension_employee' => $pensionEmployee === null ? null : self::money($pensionEmployee),
            'pension_employer' => $pensionEmployer === null ? null : self::money($pensionEmployer),
            'tax' => $tax === null ? null : self::money($tax),
            'net' => $net === null ? null : self::money($net),
            'rates_set' => $ratesSet,
        ];
    }

    /** A percent type is a share of the basic; a fixed type is its amount; each falls back to the type's default. */
    public static function amountOf(EmployeeAllowance $allowance, PayAllowanceType $type, float $basic): float
    {
        if ($type->isPercent()) {
            $percent = $allowance->percent ?? $type->default_percent;

            return $percent === null ? 0.0 : round($basic * (float) $percent / 100, 2);
        }
        $amount = $allowance->amount ?? $type->default_amount;

        return $amount === null ? 0.0 : round((float) $amount, 2);
    }

    /**
     * @param  array<int, array{from: float, to: float|null, rate: float, deduction: float}>  $brackets  sorted by `from`
     */
    public static function taxOn(float $taxable, array $brackets): float
    {
        $match = null;
        foreach ($brackets as $bracket) {
            if ($taxable >= $bracket['from'] && ($bracket['to'] === null || $taxable <= $bracket['to'])) {
                $match = $bracket;
            }
        }
        if ($match === null) {
            // Below the first bracket: no tax.
            return 0.0;
        }

        return max(0.0, round($taxable * $match['rate'] / 100 - $match['deduction'], 2));
    }

    public static function money(float $value): string
    {
        return number_format(round($value, 2), 2, '.', '');
    }
}
