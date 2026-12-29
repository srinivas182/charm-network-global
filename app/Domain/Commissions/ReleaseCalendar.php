<?php

declare(strict_types=1);

namespace App\Domain\Commissions;

use App\Domain\Members\Member;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;

/**
 * Sprint 29d · The member's next 14 days of releases (William, 27 Dec 2026: "a calculator tracking 14 days, as some
 * members will receive payments every day"). Every commission is held 13 days, so the next 14 days hold every
 * commission not yet released. For each business day (platform time zone): what releases that day, which purchases
 * it comes from, and the running total of withdrawable money if nothing else changes.
 */
final class ReleaseCalendar
{
    public const DAYS = 14;

    public function __construct(private readonly Wallet $wallet, private readonly PlatformClock $clock) {}

    /**
     * @return array{availableCents: int, totalCents: int, days: list<array{day: string, cents: int, runningCents: int, lines: list<array{label: string, ref: string|null, buyer: string|null, cents: int}>, more: int}>}
     */
    public function for(Member $member, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $today = $this->clock->local($now)->startOfDay();
        $end = $today->addDays(self::DAYS);
        $available = $this->wallet->balances($member, $now)['available']->cents;

        $entries = CommissionEntry::query()->with('buyer.user:id,name')->where('member_id', $member->id)
            ->where('release_at', '>', $now)->where('release_at', '<', $end->utc())
            ->orderBy('release_at')->orderBy('id')->get(['id', 'buyer_member_id', 'rule_code', 'source_ref', 'net_cents', 'release_at', 'kind']);
        $byDay = $entries->groupBy(fn (CommissionEntry $e): string => $this->clock->local($e->release_at)->toDateString());

        $days = [];
        $running = $available;
        for ($i = 0; $i < self::DAYS; $i++) {
            $day = $today->addDays($i)->toDateString();
            $rows = $byDay->get($day, collect());
            $cents = (int) $rows->sum('net_cents');
            $running += $cents;
            $days[] = [
                'day' => $day,
                'cents' => $cents,
                'runningCents' => $running,
                'lines' => array_values($rows->take(8)->map(fn (CommissionEntry $e): array => [
                    'label' => self::label($e),
                    'ref' => $e->source_ref,
                    'buyer' => $e->buyer?->user->name,
                    'cents' => $e->net_cents,
                ])->all()),
                'more' => max(0, $rows->count() - 8),
            ];
        }

        return ['availableCents' => $available, 'totalCents' => $running - $available, 'days' => $days];
    }

    private static function label(CommissionEntry $e): string
    {
        return match (true) {
            str_starts_with($e->rule_code, 'retail.bonus') => 'Retail bonus',
            $e->net_cents < 0 => 'Reversal (refund or cancellation)',
            $e->kind === CommissionEntry::CLOTHING => 'Clothing commission',
            $e->kind === CommissionEntry::BOOKS => 'Books commission',
            default => 'Wallet adjustment',
        };
    }
}
