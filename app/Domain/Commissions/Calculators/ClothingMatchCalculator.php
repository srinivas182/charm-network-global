<?php

declare(strict_types=1);

namespace App\Domain\Commissions\Calculators;

use App\Domain\CompPlan\CompPlan;
use App\Support\Money\Money;

/**
 * Clothing CP 1-13 lesser-of-two matching (checklist 3.2c).
 *
 * An upline is paid at the LOWER of their own CP rank and the buyer's CP rank
 * in the same cycle. If either side is unqualified (no Books auto-ship, or
 * $0.00 clothing spend / no rank) the commission is $0.00.
 *
 * How a mid-cycle upgrade is paid is still to be confirmed by CNG, so that
 * rule is NOT implemented here yet.
 */
final class ClothingMatchCalculator
{
    public function __construct(private readonly CompPlan $plan) {}

    public function amount(int $level, ?int $uplineRank, ?int $buyerRank, bool $uplineQualified = true, bool $buyerQualified = true): Money
    {
        if (! $uplineQualified || ! $buyerQualified || $uplineRank === null || $buyerRank === null) {
            return Money::zero();
        }

        return $this->plan->clothingAmountFor(min($uplineRank, $buyerRank), $level);
    }

    /** Human-readable rule for the ledger, e.g. "CP3 vs CP6 → CP3". */
    public function ruleText(?int $uplineRank, ?int $buyerRank): string
    {
        if ($uplineRank === null || $buyerRank === null) {
            return 'Unqualified → $0.00';
        }

        return sprintf('CP%d vs CP%d → CP%d', $buyerRank, $uplineRank, min($uplineRank, $buyerRank));
    }
}
