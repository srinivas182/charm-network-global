<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Commissions\CommissionEntry;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;

/**
 * Sprint 24d · The 14-day liabilities report (A7): what CNG owes members now, and what the 13-day
 * hold releases on each of the next 14 days (platform dates), so Finance can fund the payout
 * provider ahead of time.
 */
final class Liabilities
{
    public const DAYS = 14;

    public function __construct(private readonly PlatformClock $clock) {}

    /**
     * @return array{availableCents: int, releasingCents: int, totalCents: int, days: list<array{day: string, cents: int, runningCents: int}>}
     */
    public function nextDays(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $today = $this->clock->local($now)->startOfDay();
        $end = $today->addDays(self::DAYS)->setTimezone('UTC');
        $available = (int) CommissionEntry::query()->where('release_at', '<=', $now)->sum('net_cents');

        $byDay = [];
        CommissionEntry::query()->where('release_at', '>', $now)->where('release_at', '<', $end)->orderBy('release_at')
            ->select(['release_at', 'net_cents'])->each(function (CommissionEntry $e) use (&$byDay): void {
                $day = $this->clock->local($e->release_at)->toDateString();
                $byDay[$day] = ($byDay[$day] ?? 0) + $e->net_cents;
            });

        $running = max(0, $available);
        $days = [];
        for ($i = 0; $i < self::DAYS; $i++) {
            $day = $today->addDays($i)->toDateString();
            $cents = $byDay[$day] ?? 0;
            $running += $cents;
            $days[] = ['day' => $day, 'cents' => $cents, 'runningCents' => $running];
        }

        $releasing = array_sum(array_column($days, 'cents'));

        return ['availableCents' => $available, 'releasingCents' => $releasing, 'totalCents' => max(0, $available) + $releasing, 'days' => $days];
    }
}
