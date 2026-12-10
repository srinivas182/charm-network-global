<?php

declare(strict_types=1);

namespace App\Domain\Disclosure;

/**
 * Statistics for one group of members, in integer cents. Percentages are basis points
 * (1% = 100). Percentiles use the nearest-rank method; the median of an even group is
 * the mean of the two middle values, rounded down.
 */
final class EarningsStats
{
    /**
     * @param  list<int>  $earnings  one value per member, in cents (may be 0 or negative after reversals)
     * @param  list<int>  $purchases  one value per member, same order, in cents
     * @return array{members: int, earners: int, earners_bp: int, total: int, average: int, median: int, p25: int, p75: int, min: int, max: int, purchases_average: int, net_median: int}
     */
    public static function of(array $earnings, array $purchases): array
    {
        $n = count($earnings);

        if ($n === 0) {
            return ['members' => 0, 'earners' => 0, 'earners_bp' => 0, 'total' => 0, 'average' => 0, 'median' => 0,
                'p25' => 0, 'p75' => 0, 'min' => 0, 'max' => 0, 'purchases_average' => 0, 'net_median' => 0];
        }

        $net = [];
        foreach ($earnings as $i => $e) {
            $net[] = $e - ($purchases[$i] ?? 0);
        }

        $sorted = $earnings;
        sort($sorted);
        sort($net);
        $earners = count(array_filter($earnings, fn (int $e): bool => $e > 0));
        $total = array_sum($sorted);

        return [
            'members' => $n,
            'earners' => $earners,
            'earners_bp' => intdiv($earners * 10000, $n),
            'total' => $total,
            'average' => self::floorDiv($total, $n),
            'median' => self::median($sorted),
            'p25' => self::percentile($sorted, 25),
            'p75' => self::percentile($sorted, 75),
            'min' => $sorted[0],
            'max' => $sorted[$n - 1],
            'purchases_average' => self::floorDiv(array_sum($purchases), $n),
            'net_median' => self::median($net),
        ];
    }

    /** @param  list<int>  $sorted */
    public static function median(array $sorted): int
    {
        $n = count($sorted);
        if ($n === 0) {
            return 0;
        }
        $mid = intdiv($n, 2);

        return $n % 2 === 1 ? $sorted[$mid] : self::floorDiv($sorted[$mid - 1] + $sorted[$mid], 2);
    }

    /** @param  list<int>  $sorted */
    public static function percentile(array $sorted, int $p): int
    {
        $n = count($sorted);
        if ($n === 0) {
            return 0;
        }
        $rank = intdiv($p * $n + 99, 100); // ceil(p/100 * n)

        return $sorted[max(0, min($n - 1, $rank - 1))];
    }

    private static function floorDiv(int $a, int $b): int
    {
        return intdiv($a, $b) - (($a % $b !== 0 && ($a < 0) !== ($b < 0)) ? 1 : 0);
    }
}
