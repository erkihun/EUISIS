<?php

declare(strict_types=1);

namespace Modules\FaceVerification\Application\Services;

/** Cosine similarity and averaging of unit-length face features. */
final class FaceMath
{
    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public static function similarity(array $a, array $b): float
    {
        if (count($a) !== count($b) || $a === []) {
            return -1.0;
        }
        $dot = 0.0;
        $na = 0.0;
        $nb = 0.0;
        foreach ($a as $i => $value) {
            $dot += $value * $b[$i];
            $na += $value * $value;
            $nb += $b[$i] * $b[$i];
        }
        if ($na <= 0.0 || $nb <= 0.0) {
            return -1.0;
        }

        return $dot / (sqrt($na) * sqrt($nb));
    }

    /**
     * @param  list<list<float>>  $features
     * @return list<float> the mean, scaled back to unit length
     */
    public static function mean(array $features): array
    {
        $sum = array_fill(0, count($features[0]), 0.0);
        foreach ($features as $feature) {
            foreach ($feature as $i => $value) {
                $sum[$i] += $value;
            }
        }
        $norm = sqrt(array_sum(array_map(static fn (float $v): float => $v * $v, $sum)));

        return $norm > 0.0 ? array_map(static fn (float $v): float => $v / $norm, $sum) : $sum;
    }
}
