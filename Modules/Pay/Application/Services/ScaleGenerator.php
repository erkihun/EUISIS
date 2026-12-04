<?php

declare(strict_types=1);

namespace Modules\Pay\Application\Services;

use App\Models\GradeLevel;
use Illuminate\Validation\ValidationException;

/**
 * Builds the steps of a salary scale from its formula: a starting salary, how
 * much each step adds to the one before it, and how each grade starts relative
 * to the grade before it. Every figure is rounded as it is produced, so the
 * table reads as a chain of rounded figures (each step = the previous one plus
 * the increase, rounded), the way a published scale does.
 *
 * A scale may run in segments (the 2018 city scale restarts at grade VIII from
 * a new base): each extra segment names the grade it starts at, its base
 * salary and its own step increase; the grade rule does not apply across the
 * boundary.
 *
 * @phpstan-type Segment array{start_grade:int, base_salary:float, step_value:float}
 * @phpstan-type Formula array{grade_count:int, steps_per_grade:int, first_step_no:int, base_salary:float, step_mode:string, step_value:float, grade_mode:string, grade_value:float, round_to:float, segments:list<Segment>}
 */
final class ScaleGenerator
{
    public const MODE_PERCENT = 'percent';

    public const MODE_AMOUNT = 'amount';

    /** The next grade's first step equals step N of the grade before it. */
    public const MODE_STEP_OF_PREVIOUS = 'step_of_previous';

    public const STEP_MODES = [self::MODE_PERCENT, self::MODE_AMOUNT];

    public const GRADE_MODES = [self::MODE_PERCENT, self::MODE_AMOUNT, self::MODE_STEP_OF_PREVIOUS];

    public const ROUND_UNITS = [0.01, 1, 5, 10];

    public const KEYS = ['grade_count', 'steps_per_grade', 'first_step_no', 'base_salary', 'step_mode', 'step_value', 'grade_mode', 'grade_value', 'round_to', 'segments'];

    /**
     * The grade labels as the registry knows them, lowest first. Roman numerals
     * sort by value; anything else keeps the order it was entered in.
     *
     * @return list<string>
     */
    public static function gradeLabels(): array
    {
        $names = GradeLevel::query()->orderBy('created_at')->pluck('name')->map(fn ($n) => trim((string) $n))->filter()->values();
        $values = $names->map(fn (string $n) => self::roman($n));
        if ($names->isNotEmpty() && $values->every(fn (?int $v) => $v !== null)) {
            return $names->sortBy(fn (string $n) => self::roman($n))->values()->all();
        }

        return $names->all();
    }

    /**
     * @param  array<string, mixed>  $formula
     * @param  list<string>  $labels  grade labels lowest first; the first grade_count are used
     * @return list<array{grade:string, step_no:int, basic_salary:float}>
     */
    public function generate(array $formula, array $labels): array
    {
        $f = self::normalize($formula);
        if (count($labels) < $f['grade_count']) {
            throw ValidationException::withMessages(['grade_count' => __('pay::messages.errors.generator_grades', ['count' => count($labels)])]);
        }
        if ($f['grade_mode'] === self::MODE_STEP_OF_PREVIOUS) {
            $last = $f['first_step_no'] + $f['steps_per_grade'] - 1;
            if ($f['grade_value'] < $f['first_step_no'] || $f['grade_value'] > $last || floor($f['grade_value']) !== $f['grade_value']) {
                throw ValidationException::withMessages(['grade_value' => __('pay::messages.errors.generator_step_of_previous', ['first' => $f['first_step_no'], 'last' => $last])]);
            }
        }

        $segments = [];
        foreach ($f['segments'] as $segment) {
            if ($segment['start_grade'] > $f['grade_count']) {
                throw ValidationException::withMessages(['segments' => __('pay::messages.errors.generator_segment_grade', ['grade' => $segment['start_grade'], 'count' => $f['grade_count']])]);
            }
            if (isset($segments[$segment['start_grade']])) {
                throw ValidationException::withMessages(['segments' => __('pay::messages.errors.generator_segment_twice', ['grade' => $segment['start_grade']])]);
            }
            $segments[$segment['start_grade']] = $segment;
        }

        $rows = [];
        $previous = [];
        $stepValue = $f['step_value'];
        $first = $this->round($f['base_salary'], $f['round_to']);
        for ($g = 0; $g < $f['grade_count']; $g++) {
            if (isset($segments[$g + 1])) {
                // A new segment: its own base and step increase; the grade before it does not carry over.
                $first = $this->round($segments[$g + 1]['base_salary'], $f['round_to']);
                $stepValue = $segments[$g + 1]['step_value'];
            } elseif ($g > 0) {
                $first = match ($f['grade_mode']) {
                    self::MODE_PERCENT => $this->round($previous[0] * (1 + $f['grade_value'] / 100), $f['round_to']),
                    self::MODE_AMOUNT => $this->round($previous[0] + $f['grade_value'], $f['round_to']),
                    default => $previous[(int) $f['grade_value'] - $f['first_step_no']],
                };
            }
            $current = [];
            $salary = $first;
            for ($s = 0; $s < $f['steps_per_grade']; $s++) {
                if ($s > 0) {
                    $salary = $f['step_mode'] === self::MODE_PERCENT
                        ? $this->round($salary * (1 + $stepValue / 100), $f['round_to'])
                        : $this->round($salary + $stepValue, $f['round_to']);
                }
                $current[] = $salary;
                $rows[] = ['grade' => $labels[$g], 'step_no' => $f['first_step_no'] + $s, 'basic_salary' => $salary];
            }
            $previous = $current;
        }

        return $rows;
    }

    /**
     * The validated, typed formula; the shape stored on the scale.
     *
     * @param  array<string, mixed>  $formula
     * @return Formula
     */
    public static function normalize(array $formula): array
    {
        return [
            'grade_count' => (int) $formula['grade_count'],
            'steps_per_grade' => (int) $formula['steps_per_grade'],
            'first_step_no' => (int) ($formula['first_step_no'] ?? 1),
            'base_salary' => round((float) $formula['base_salary'], 2),
            'step_mode' => (string) $formula['step_mode'],
            'step_value' => round((float) $formula['step_value'], 4),
            'grade_mode' => (string) $formula['grade_mode'],
            'grade_value' => round((float) $formula['grade_value'], 4),
            'round_to' => (float) ($formula['round_to'] ?? 1),
            'segments' => collect($formula['segments'] ?? [])->map(fn (array $segment) => [
                'start_grade' => (int) $segment['start_grade'],
                'base_salary' => round((float) $segment['base_salary'], 2),
                'step_value' => round((float) $segment['step_value'], 4),
            ])->sortBy('start_grade')->values()->all(),
        ];
    }

    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        return [
            'grade_count' => ['required', 'integer', 'min:1', 'max:60'],
            'steps_per_grade' => ['required', 'integer', 'min:1', 'max:30'],
            'first_step_no' => ['required', 'integer', 'in:0,1'],
            'base_salary' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'step_mode' => ['required', 'in:'.implode(',', self::STEP_MODES)],
            'step_value' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'grade_mode' => ['required', 'in:'.implode(',', self::GRADE_MODES)],
            'grade_value' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'round_to' => ['required', 'numeric', 'in:'.implode(',', self::ROUND_UNITS)],
            'segments' => ['nullable', 'array', 'max:10'],
            'segments.*.start_grade' => ['required', 'integer', 'min:2', 'max:60'],
            'segments.*.base_salary' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'segments.*.step_value' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ];
    }

    private function round(float $value, float $unit): float
    {
        if ($unit < 1) {
            return round($value, 2);
        }

        return round(round($value / $unit) * $unit, 2);
    }

    /** The value of a Roman-numeral grade label (I → 1, XXII → 22), or null when the label is not one. */
    public static function roman(string $value): ?int
    {
        $value = strtoupper($value);
        if ($value === '' || preg_match('/^M{0,4}(CM|CD|D?C{0,3})(XC|XL|L?X{0,3})(IX|IV|V?I{0,3})$/', $value) !== 1) {
            return null;
        }
        $map = ['M' => 1000, 'D' => 500, 'C' => 100, 'L' => 50, 'X' => 10, 'V' => 5, 'I' => 1];
        $total = 0;
        $length = strlen($value);
        for ($i = 0; $i < $length; $i++) {
            $current = $map[$value[$i]];
            $next = $i + 1 < $length ? $map[$value[$i + 1]] : 0;
            $total += $current < $next ? -$current : $current;
        }

        return $total;
    }
}
