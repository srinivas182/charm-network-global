<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Commissions\CommissionEntry;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;

/**
 * Sprint 24b · What the member sees on Wallet & payouts: the next automatic payout day, an
 * estimate (released money plus money that releases before that day), and anything that will
 * stop it, in plain words.
 */
final class NextPayout
{
    public function __construct(
        private readonly AutoPayoutSettings $settings,
        private readonly PayoutService $payouts,
        private readonly CompPlanRepository $plans,
        private readonly PlatformClock $clock,
    ) {}

    /**
     * @return array{on: string|null, estimatedCents: int, automatic: bool, notes: list<string>}
     */
    public function for(Member $member): array
    {
        $s = $this->settings->get();
        $minimum = (int) $this->plans->current()->rule('payout_minimum_cents');
        $automatic = $s['enabled'] && ! $s['paused'];
        $today = $this->clock->today();
        $on = $this->settings->nextRunOn($s['last_run_on'] === $today->toDateString() ? $today->addDay() : $today);
        $cutoff = $on->endOfDay()->setTimezone('UTC');

        $estimated = (int) CommissionEntry::query()->where('member_id', $member->id)->where('release_at', '<=', $cutoff)->sum('net_cents');
        $notes = $this->payouts->blockers($member);

        if ($estimated < $minimum) {
            $notes[] = $this->say('Under the :minimum payout minimum', ['minimum' => Money::cents($minimum)->format()]);
        }

        if ($automatic && $estimated > $s['auto_limit_cents']) {
            $notes[] = $this->say('Over :limit: Finance approves it by hand', ['limit' => Money::cents($s['auto_limit_cents'])->format()]);
        }

        if (! $automatic) {
            $notes[] = $this->say('Automatic payouts are paused: Finance pays released money by hand');
        }

        return [
            'on' => $automatic ? $on->toDateString() : null,
            'estimatedCents' => max(0, $estimated),
            'automatic' => $automatic,
            'notes' => $notes,
        ];
    }

    /** @param array<string, string> $replace */
    private function say(string $text, array $replace = []): string
    {
        $line = __($text, $replace);

        return is_string($line) ? $line : $text;
    }
}
