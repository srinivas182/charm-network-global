<?php

declare(strict_types=1);

namespace App\Domain\Commissions\Calculators;

use App\Domain\CompPlan\CompPlan;
use App\Support\Money\Money;

/**
 * Levels 2-5 deflation (checklist 4.2).
 *
 * Within a member's cycle, the first bracket of Lower-Level earnings
 * ($8,333.33 in v30) pays 100%; each further bracket pays half the previous
 * rate (50%, 25%, 12.5%, ...) with no limit. A commission that crosses a
 * bracket boundary is split to the cent and each part is rounded down.
 * Deflation is applied in real time, never retroactively.
 */
final class DeflationCalculator
{
    /** Beyond this bracket the rate is below 1/2^40 and every amount rounds to zero. */
    private const MAX_HALVINGS = 40;

    public function __construct(private readonly CompPlan $plan) {}

    /**
     * Net amount payable for a new Lower-Level commission.
     *
     * @param  Money  $grossAlreadyEarned  Lower-Level gross (pre-deflation) earned earlier in this cycle
     * @param  Money  $gross  the new commission's gross amount
     */
    public function net(Money $grossAlreadyEarned, Money $gross): Money
    {
        return array_reduce(
            $this->split($grossAlreadyEarned, $gross),
            static fn (Money $total, array $part): Money => $total->plus($part['net']),
            Money::zero(),
        );
    }

    /**
     * The commission split by bracket, for the ledger's "rule applied" detail.
     *
     * @return list<array{bracket: int, gross: Money, numerator: int, denominator: int, net: Money}>
     */
    public function split(Money $grossAlreadyEarned, Money $gross): array
    {
        $size = $this->plan->deflationBracket()->cents;
        $position = max(0, $grossAlreadyEarned->cents);
        $remaining = max(0, $gross->cents);
        $parts = [];

        while ($remaining > 0) {
            $index = intdiv($position, $size);                  // 0-based bracket
            $roomInBracket = ($index + 1) * $size - $position;
            $portion = min($remaining, $roomInBracket);
            $halvings = min($index, self::MAX_HALVINGS);
            $denominator = 2 ** $halvings;

            $parts[] = [
                'bracket' => $index + 1,
                'gross' => Money::cents($portion),
                'numerator' => 1,
                'denominator' => $denominator,
                'net' => Money::cents($portion)->times(1, $denominator),
            ];

            $position += $portion;
            $remaining -= $portion;
        }

        return $parts;
    }

    /** "100", "50", "12.5", "6.25" … for 1/denominator, without floats. */
    public static function percentText(int $denominator): string
    {
        $scaled = intdiv(1_000_000, max(1, $denominator)); // percent × 10,000
        $fraction = rtrim(str_pad((string) ($scaled % 10_000), 4, '0', STR_PAD_LEFT), '0');

        return intdiv($scaled, 10_000).($fraction === '' ? '' : '.'.$fraction);
    }
}
