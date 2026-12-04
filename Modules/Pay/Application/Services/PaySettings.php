<?php

declare(strict_types=1);

namespace Modules\Pay\Application\Services;

use Modules\Pay\Domain\Models\PaySetting;

/**
 * The rates the monthly figure needs (ADR 0054, decision 6): the pension
 * contribution percentages and the income-tax brackets. They start empty and
 * are entered on the settings page; the module never invents a legal figure.
 */
class PaySettings
{
    public const PENSION_EMPLOYEE = 'pension_employee_percent';

    public const PENSION_EMPLOYER = 'pension_employer_percent';

    public const TAX_BRACKETS = 'tax_brackets';

    /** @var array<int, string> */
    public const KEYS = [self::PENSION_EMPLOYEE, self::PENSION_EMPLOYER, self::TAX_BRACKETS];

    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    /** @return array{pension_employee_percent: float|null, pension_employer_percent: float|null, tax_brackets: array<int, array{from: float, to: float|null, rate: float, deduction: float}>} */
    public function all(): array
    {
        if ($this->cache === null) {
            $stored = PaySetting::query()->whereIn('key', self::KEYS)->get()->keyBy('key');
            $value = static fn (string $key): mixed => $stored->get($key)?->value['value'] ?? null;
            $this->cache = [
                self::PENSION_EMPLOYEE => is_numeric($value(self::PENSION_EMPLOYEE)) ? (float) $value(self::PENSION_EMPLOYEE) : null,
                self::PENSION_EMPLOYER => is_numeric($value(self::PENSION_EMPLOYER)) ? (float) $value(self::PENSION_EMPLOYER) : null,
                self::TAX_BRACKETS => self::normalizeBrackets(is_array($value(self::TAX_BRACKETS)) ? $value(self::TAX_BRACKETS) : []),
            ];
        }

        return $this->cache;
    }

    /** The monthly figure can show deductions only once the employee pension rate and the tax brackets are entered. */
    public function ratesSet(): bool
    {
        $all = $this->all();

        return $all[self::PENSION_EMPLOYEE] !== null && $all[self::TAX_BRACKETS] !== [];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{before: array<string, mixed>, after: array<string, mixed>}
     */
    public function update(array $values, int $userId): array
    {
        $before = $this->all();
        foreach (self::KEYS as $key) {
            if (! array_key_exists($key, $values)) {
                continue;
            }
            $value = $values[$key];
            if ($key === self::TAX_BRACKETS) {
                $value = self::normalizeBrackets(is_array($value) ? $value : []);
            } else {
                $value = is_numeric($value) ? (float) $value : null;
            }
            PaySetting::query()->updateOrCreate(['key' => $key], ['value' => ['value' => $value], 'updated_by' => $userId]);
        }
        $this->forget();

        return ['before' => $before, 'after' => $this->all()];
    }

    public function forget(): void
    {
        $this->cache = null;
    }

    /**
     * Brackets sorted by their lower bound; an open last bracket has no upper bound.
     *
     * @param  array<int, mixed>  $brackets
     * @return array<int, array{from: float, to: float|null, rate: float, deduction: float}>
     */
    public static function normalizeBrackets(array $brackets): array
    {
        $clean = [];
        foreach ($brackets as $bracket) {
            if (! is_array($bracket) || ! is_numeric($bracket['from'] ?? null) || ! is_numeric($bracket['rate'] ?? null)) {
                continue;
            }
            $clean[] = [
                'from' => round((float) $bracket['from'], 2),
                'to' => is_numeric($bracket['to'] ?? null) ? round((float) $bracket['to'], 2) : null,
                'rate' => round((float) $bracket['rate'], 2),
                'deduction' => is_numeric($bracket['deduction'] ?? null) ? round((float) $bracket['deduction'], 2) : 0.0,
            ];
        }
        usort($clean, static fn (array $a, array $b): int => $a['from'] <=> $b['from']);

        return $clean;
    }
}
