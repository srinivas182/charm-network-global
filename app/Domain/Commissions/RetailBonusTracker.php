<?php

declare(strict_types=1);

namespace App\Domain\Commissions;

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Domain\Shopify\ShopifyOrder;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;

/**
 * Sprint 29d · Month by month, the clothing customers bought through the member's own link or website and the
 * month-end retail bonus it earns (William, 27 Dec 2026: "members will receive a once per month payment based on all
 * transactions performed regarding clothing relative to their own direct link … there should be tracking for that").
 */
final class RetailBonusTracker
{
    public function __construct(private readonly PlatformClock $clock, private readonly CompPlanRepository $plans) {}

    /**
     * @return array{percent: float, months: list<array{month: string, orders: int, salesCents: int, bonusCents: int, releaseOn: string|null, paid: bool}>,
     *     thisMonth: array{orders: list<array{name: string, orderedAt: string, salesCents: int, bonusCents: int, status: string}>}}
     */
    public function for(Member $member, int $months = 12, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $start = $this->clock->local($now)->startOfMonth()->subMonthsNoOverflow($months - 1);

        $orders = ShopifyOrder::query()->where('credited_member_id', $member->id)->where('attribution', '!=', ShopifyOrder::BY_MEMBER_EMAIL)
            ->where('ordered_at', '>=', $start->utc())->orderByDesc('ordered_at')->get(['id', 'name', 'ordered_at', 'volume_cents', 'status']);
        $entries = CommissionEntry::query()->where('member_id', $member->id)->where('rule_code', 'like', 'retail.bonus%')
            ->where('earned_at', '>=', $start->utc())->get(['source_id', 'net_cents', 'earned_at', 'release_at']);

        $month = fn (CarbonImmutable $at): string => $this->clock->local($at)->format('Y-m');
        $rows = [];
        for ($m = $start; $m->lessThanOrEqualTo($this->clock->local($now)); $m = $m->addMonthNoOverflow()) {
            $rows[$m->format('Y-m')] = ['month' => $m->format('Y-m'), 'orders' => 0, 'salesCents' => 0, 'bonusCents' => 0, 'releaseOn' => null, 'paid' => false];
        }

        foreach ($orders as $order) {
            $key = $month($order->ordered_at);
            if (isset($rows[$key]) && $order->status === ShopifyOrder::PAID) {
                $rows[$key]['orders']++;
                $rows[$key]['salesCents'] += $order->volume_cents;
            }
        }

        $latestRelease = [];
        foreach ($entries as $entry) {
            $key = $month($entry->earned_at);
            if (! isset($rows[$key])) {
                continue;
            }
            $rows[$key]['bonusCents'] += $entry->net_cents;
            $latestRelease[$key] = isset($latestRelease[$key]) ? $entry->release_at->max($latestRelease[$key]) : $entry->release_at;
        }
        foreach ($latestRelease as $key => $release) {
            if (! isset($rows[$key])) {
                continue;
            }
            $rows[$key]['releaseOn'] = $this->clock->local($release)->toDateString();
            $rows[$key]['paid'] = $release->lessThanOrEqualTo($now);
        }

        $bonusByOrder = $entries->groupBy('source_id')->map(fn ($e): int => (int) $e->sum('net_cents'));
        $thisMonth = $this->clock->local($now)->format('Y-m');

        return [
            'percent' => (float) ((int) $this->plans->current()->rule('retail_bonus_bps') / 100),
            'months' => array_reverse(array_values($rows)),
            'thisMonth' => ['orders' => array_values($orders->filter(fn (ShopifyOrder $o): bool => $month($o->ordered_at) === $thisMonth)
                ->map(fn (ShopifyOrder $o): array => [
                    'name' => $o->name,
                    'orderedAt' => $o->ordered_at->toIso8601String(),
                    'salesCents' => $o->volume_cents,
                    'bonusCents' => (int) ($bonusByOrder[$o->id] ?? 0),
                    'status' => $o->status,
                ])->all())],
        ];
    }
}
