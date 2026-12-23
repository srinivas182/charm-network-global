<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Shopify\ShopifyOrder;
use App\Http\Presenters\MemberStatusPresenter;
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
            'retailOrders' => ShopifyOrder::query()->where('credited_member_id', $member->id)->where('attribution', '!=', ShopifyOrder::BY_MEMBER_EMAIL)->latest('ordered_at')->limit(20)->get()
                ->map(fn (ShopifyOrder $o): array => ['name' => $o->name, 'orderedAt' => $o->ordered_at->toIso8601String(), 'volumeCents' => $o->volume_cents, 'status' => $o->status])->all(),
        ]);
    }
}
