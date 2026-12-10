<?php

declare(strict_types=1);

namespace App\Domain\Commissions;

use App\Domain\Commissions\Calculators\DeflationCalculator;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Wallet balances (D8), always summed from the ledger: nothing is stored that could drift.
 *
 * - In hold: credits whose 13-day release date has not come yet.
 * - Available: released credits minus reversals and deductions. It can be negative after a
 *   clawback of money already released; then withdrawals are frozen until it recovers (Week 4).
 */
final class Wallet
{
    public function __construct(private readonly CompPlanRepository $plans) {}

    /** @return array{available: Money, held: Money, earned: Money, nextRelease: array{at: CarbonImmutable, amount: Money}|null} */
    public function balances(Member $member, ?CarbonImmutable $at = null): array
    {
        $at ??= CarbonImmutable::now();
        $base = CommissionEntry::query()->where('member_id', $member->id);

        $available = (int) (clone $base)->where('release_at', '<=', $at)->sum('net_cents');
        $held = (int) (clone $base)->where('release_at', '>', $at)->sum('net_cents');
        $earned = (int) (clone $base)->whereIn('kind', [CommissionEntry::BOOKS, CommissionEntry::CLOTHING, CommissionEntry::REVERSAL])->sum('net_cents');

        $next = (clone $base)->where('release_at', '>', $at)->where('net_cents', '>', 0)->min('release_at');
        $nextRelease = null;

        if ($next !== null) {
            $day = CarbonImmutable::parse((string) $next);
            $nextRelease = [
                'at' => $day,
                'amount' => Money::cents((int) (clone $base)->where('release_at', '>', $at)->where('release_at', '<=', $day->endOfDay())->sum('net_cents')),
            ];
        }

        return [
            'available' => Money::cents($available),
            'held' => Money::cents($held),
            'earned' => Money::cents($earned),
            'nextRelease' => $nextRelease,
        ];
    }

    /** Withdrawals are frozen while released money is negative (after a clawback), until recovered. */
    public function isFrozen(Member $member): bool
    {
        return $this->balances($member)['available']->isNegative();
    }

    public function paidOut(Member $member): Money
    {
        return Money::cents(-(int) CommissionEntry::query()->where('member_id', $member->id)
            ->whereIn('kind', [CommissionEntry::PAYOUT, CommissionEntry::PAYOUT_RETURN])->sum('net_cents'));
    }

    /**
     * The Levels 2–5 deflation meter for the member's current cycle.
     *
     * @return array{grossCents: int, netCents: int, bracket: int, ratePercent: string, bracketCents: int, nextBoundaryCents: int}
     */
    public function deflationMeter(Member $member): array
    {
        $plan = $this->plans->current();
        $size = $plan->deflationBracket()->cents;
        $cycle = $member->openCycle();
        $gross = 0;
        $net = 0;

        if ($cycle !== null) {
            $sums = CommissionEntry::query()->toBase()
                ->where('member_cycle_id', $cycle->id)->where('bucket', CommissionEntry::BUCKET_L2_5)
                ->whereIn('kind', [CommissionEntry::BOOKS, CommissionEntry::CLOTHING, CommissionEntry::REVERSAL])
                ->selectRaw('COALESCE(SUM(gross_cents), 0) as gross, COALESCE(SUM(net_cents), 0) as net')->first();
            $gross = (int) ($sums->gross ?? 0);
            $net = (int) ($sums->net ?? 0);
        }

        $index = intdiv(max(0, $gross), $size);

        return [
            'grossCents' => $gross,
            'netCents' => $net,
            'bracket' => $index + 1,
            'ratePercent' => DeflationCalculator::percentText(2 ** min($index, 40)),
            'bracketCents' => $size,
            'nextBoundaryCents' => ($index + 1) * $size,
        ];
    }
}
