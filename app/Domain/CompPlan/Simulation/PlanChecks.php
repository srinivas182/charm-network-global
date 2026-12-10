<?php

declare(strict_types=1);

namespace App\Domain\CompPlan\Simulation;

use App\Domain\CompPlan\CompPlan;
use App\Domain\CompPlan\CompPlanRepository;
use App\Support\Money\Money;

/**
 * Sense checks on a draft, compared with the plan in force today: things the validator allows
 * but that are usually mistakes or need a second look. Shown with the results; never blocking.
 */
final class PlanChecks
{
    public function __construct(private readonly CompPlanRepository $plans) {}

    /** @return list<string> */
    public function for(CompPlan $plan): array
    {
        $live = $this->plans->current();
        $warnings = [];
        $levels = $plan->payableLevels();

        for ($level = 2; $level <= $levels; $level++) {
            if ($plan->booksAmountForLevel($level)->cents > $plan->booksAmountForLevel(1)->cents) {
                $warnings[] = "Books Level {$level} pays more than Level 1.";
                break;
            }
        }

        $perPackage = fn (CompPlan $p): int => array_sum(array_map(fn (int $l): int => $p->booksAmountForLevel($l)->cents, range(1, $p->payableLevels())));
        $now = $perPackage($live);
        $draft = $perPackage($plan);

        if ($now > 0 && $draft * 10 > $now * 11) {
            $warnings[] = 'Books commissions per package rise from '.Money::cents($now)->format().' to '.Money::cents($draft)->format().' (more than 10%).';
        }

        if ($draft > $plan->booksPrice()->cents) {
            $warnings[] = 'Books commissions per package are more than the Books price.';
        }

        $previous = null;
        foreach ($plan->toArray()['clothing']['brackets'] as $bracket) {
            if ($previous !== null && ($bracket['level_cents'][0] ?? 0) < ($previous['level_cents'][0] ?? 0)) {
                $warnings[] = "Clothing CP{$bracket['rank']} pays less on Level 1 than CP{$previous['rank']}.";
            }
            $previous = $bracket;
        }

        if ($plan->holdDays() < $live->holdDays()) {
            $warnings[] = "The hold drops from {$live->holdDays()} to {$plan->holdDays()} days: refunds and chargebacks may arrive after commissions are paid.";
        }

        if ($plan->clothingQualifyingMinimum()->cents < $live->clothingQualifyingMinimum()->cents) {
            $warnings[] = 'The clothing qualifying spend is lower than today: more members earn on clothing.';
        }

        return $warnings;
    }
}
