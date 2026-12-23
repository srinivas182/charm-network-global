<?php

declare(strict_types=1);

namespace App\Domain\Commissions;

use App\Domain\CompPlan\CompPlan;
use App\Domain\Members\Member;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;

/**
 * Sprint 25d · When a month-end retail bonus becomes withdrawable.
 *
 * CNG pays it "on the final day of the month". To stay safe against refunds, an order only counts
 * in a month once its 13-day hold has passed by that day; otherwise it moves to the next month-end.
 * First-month rule: a member who joined after the cutoff day (10th) is paid from the end of the
 * following month (amounts are kept, never lost).
 */
final class RetailBonusSchedule
{
    public function __construct(private readonly PlatformClock $clock) {}

    public function releaseAt(CompPlan $plan, Member $seller, CarbonImmutable $orderedAt): CarbonImmutable
    {
        $held = $this->clock->local($orderedAt->addDays($plan->holdDays()));
        $earliest = $held;

        $joined = $this->clock->local($seller->joined_at);
        if ($joined->day > (int) $plan->rule('retail_bonus_first_month_cutoff_day')) {
            $firstMonthEnd = $this->lastDay($joined->startOfMonth()->addMonthNoOverflow());
            $earliest = $earliest->max($firstMonthEnd);
        }

        $candidate = $this->lastDay($earliest);

        return ($candidate->lessThan($earliest) ? $this->lastDay($earliest->startOfMonth()->addMonthNoOverflow()) : $candidate)->utc();
    }

    /** The start (00:00, platform time) of the last day of the month that contains $day. */
    private function lastDay(CarbonImmutable $day): CarbonImmutable
    {
        return $day->endOfMonth()->startOfDay();
    }
}
