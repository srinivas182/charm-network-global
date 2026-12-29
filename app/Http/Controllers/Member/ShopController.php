<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\RetailBonusTracker;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Shopify\ShopifyCustomers;
use App\Domain\Shopify\ShopifyOrder;
use App\Http\Presenters\MemberStatusPresenter;
use App\Support\Clock\PlatformClock;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D7 · Shop clothing and share the collection.
 */
final class ShopController
{
    use CurrentMember;

    public function __invoke(Request $request, MemberStatusPresenter $status, CompPlanRepository $plans): Response
    {
        $member = $this->member($request);
        $me = $status->present($member);
        $cycle = $member->openCycle();

        return Inertia::render('shop', [
            'me' => $me,
            // Sprint 25h · the member's customer account in the store (signs in with Shopify's email code).
            'store' => ['account' => rtrim((string) config('cng.shop_url'), '/').'/account', 'email' => $request->user()?->email, 'ready' => $member->shopify_customer_id !== null && $member->shopify_tagged],
            'brackets' => array_map(fn (array $b): array => ['rank' => $b['rank'], 'minCents' => $b['min_cents'], 'maxCents' => $b['max_cents']], $plans->current()->toArray()['clothing']['brackets']),
            'ownOrders' => $cycle === null ? [] : ShopifyOrder::query()->where('cycle_id', $cycle->id)->latest('ordered_at')->get()
                ->map(fn (ShopifyOrder $o): array => ['name' => $o->name, 'orderedAt' => $o->ordered_at->toIso8601String(), 'volumeCents' => $o->volume_cents, 'status' => $o->status])->all(),
            'retailBonus' => $this->retailBonus($member->id, $plans),
            // Sprint 29d · customer sales through the member's link and the month-end bonus, month by month.
            'retailTracker' => app(RetailBonusTracker::class)->for($member),
            'discount' => ['code' => $member->shopify_discount_active ? $member->shopify_discount_code : null, 'percent' => ShopifyCustomers::DISCOUNT_PERCENT],
            'retailOrders' => ShopifyOrder::query()->where('credited_member_id', $member->id)->where('attribution', '!=', ShopifyOrder::BY_MEMBER_EMAIL)->latest('ordered_at')->limit(20)->get()
                ->map(fn (ShopifyOrder $o): array => ['name' => $o->name, 'orderedAt' => $o->ordered_at->toIso8601String(), 'volumeCents' => $o->volume_cents, 'status' => $o->status])->all(),
        ]);
    }

    /**
     * Sprint 25d · The member's month-end retail bonus: what waits for the next month-end, and what
     * has already been added to the wallet.
     *
     * @return array{percent: float, pendingCents: int, nextReleaseOn: string|null, paidCents: int}
     */
    private function retailBonus(int $memberId, CompPlanRepository $plans): array
    {
        $lines = CommissionEntry::query()->where('member_id', $memberId)->where('rule_code', 'like', 'retail.bonus%')->get(['net_cents', 'release_at']);
        $pending = $lines->filter(fn (CommissionEntry $e): bool => $e->release_at->isFuture());
        $next = $pending->where('net_cents', '>', 0)->min('release_at');

        return [
            'percent' => (int) $plans->current()->rule('retail_bonus_bps') / 100,
            'pendingCents' => (int) $pending->sum('net_cents'),
            'nextReleaseOn' => $next === null ? null : app(PlatformClock::class)->local($next)->toDateString(),
            'paidCents' => (int) $lines->reject(fn (CommissionEntry $e): bool => $e->release_at->isFuture())->sum('net_cents'),
        ];
    }
}
