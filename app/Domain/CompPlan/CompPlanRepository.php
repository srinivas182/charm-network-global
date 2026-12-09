<?php

declare(strict_types=1);

namespace App\Domain\CompPlan;

use DateTimeInterface;
use RuntimeException;

/**
 * Finds the comp plan version that applies at a given moment. The engine asks
 * for the plan at the TRANSACTION time, so later plan changes never alter
 * commissions already earned.
 */
final class CompPlanRepository
{
    public function at(DateTimeInterface $moment): CompPlan
    {
        $version = CompPlanVersion::query()
            ->whereIn('status', [CompPlanVersion::STATUS_LIVE, CompPlanVersion::STATUS_RETIRED])
            ->where('effective_at', '<=', $moment)
            ->orderByDesc('effective_at')
            ->first();

        if ($version === null) {
            throw new RuntimeException('No comp plan is in effect at '.$moment->format(DATE_ATOM).'. Run the CompPlanSeeder.');
        }

        return $version->toPlan();
    }

    public function current(): CompPlan
    {
        return $this->at(now());
    }
}
