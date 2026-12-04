<?php

declare(strict_types=1);

namespace Modules\Pay\Application\Services;

use Illuminate\Validation\ValidationException;

/**
 * Reads a salary scale pasted as text, the way it is published: one line per
 * grade, the grade's label first (optional), then its figures from the lowest
 * step to the ceiling. Cells may be separated by tabs, spaces, commas,
 * semicolons or bars; a figure may carry thousands separators (6,000) and
 * decimals (6000.50). Lines without at least two figures (headings) are
 * skipped. A line with figures only takes the next grade label of the
 * registry.
 */
final class ScaleTableParser
{
    /**
     * @param  list<string>  $labels  the grade registry's labels, lowest first
     * @return array{steps: list<array{grade:string, step_no:int, basic_salary:float}>, grades:int, columns:int, warnings:list<string>}
     */
    public function parse(string $text, int $firstStepNo, array $labels): array
    {
        $steps = [];
        $warnings = [];
        $columns = null;
        $grades = 0;
        $seen = [];
        $nextLabel = 0;

        foreach (preg_split('/\R/u', trim($text)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            [$label, $figures] = $this->splitLine($line);
            // A heading line carries the step numbers (0, 1 … 9); a salary is never under 100.
            if (count($figures) < 2 || max($figures) < 100) {
                continue;
            }
            if ($label === null) {
                $label = $labels[$nextLabel] ?? null;
                if ($label === null) {
                    throw ValidationException::withMessages(['table' => __('pay::messages.errors.table_no_label', ['line' => $grades + 1])]);
                }
            }
            // The registry's position after this label, so unlabeled lines continue from it.
            $position = array_search($label, $labels, true);
            $nextLabel = $position === false ? $nextLabel + 1 : $position + 1;
            if (isset($seen[$label])) {
                throw ValidationException::withMessages(['table' => __('pay::messages.errors.table_duplicate_grade', ['grade' => $label])]);
            }
            $seen[$label] = true;

            $columns ??= count($figures);
            if (count($figures) !== $columns) {
                $warnings[] = __('pay::messages.errors.table_columns', ['grade' => $label, 'count' => count($figures), 'expected' => $columns]);
            }
            foreach ($figures as $index => $figure) {
                $steps[] = ['grade' => $label, 'step_no' => $firstStepNo + $index, 'basic_salary' => $figure];
            }
            $grades++;
        }

        if ($steps === []) {
            throw ValidationException::withMessages(['table' => __('pay::messages.errors.table_empty')]);
        }

        return ['steps' => $steps, 'grades' => $grades, 'columns' => (int) $columns, 'warnings' => $warnings];
    }

    /**
     * The grade label (null when the line has figures only) and the figures of one line.
     *
     * @return array{0: ?string, 1: list<float>}
     */
    private function splitLine(string $line): array
    {
        // Tabs, bars, semicolons and runs of spaces separate cells; a comma does too,
        // unless it is a thousands separator inside a figure (6,000 is one cell).
        $cells = [];
        foreach (preg_split('/[\t;|]+|\s+/u', $line) ?: [] as $piece) {
            $piece = trim($piece);
            if ($piece === '') {
                continue;
            }
            if (str_contains($piece, ',') && preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $piece) !== 1) {
                foreach (explode(',', $piece) as $part) {
                    if (trim($part) !== '') {
                        $cells[] = trim($part);
                    }
                }
            } else {
                $cells[] = $piece;
            }
        }

        $label = null;
        $figures = [];
        foreach ($cells as $cell) {
            $number = $this->figure($cell);
            if ($number !== null) {
                $figures[] = $number;
            } elseif ($label === null && $figures === []) {
                $label = $cell;
            }
            // Any other text (a note after the figures) is ignored.
        }

        return [$label, $figures];
    }

    private function figure(string $cell): ?float
    {
        $clean = str_replace(['ብር', 'ETB', 'Br'], '', $cell);
        $clean = preg_replace('/[,\s]/u', '', $clean) ?? '';
        if ($clean === '' || preg_match('/^\d+(\.\d{1,2})?$/', $clean) !== 1) {
            return null;
        }

        return round((float) $clean, 2);
    }
}
