<?php

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\RetailBonusSchedule;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\CompPlan\RetailFocusUpdate;
use App\Domain\Members\Member;
use App\Domain\Shopify\ShopifyOrder;
use App\Domain\Shopify\ShopifyOrderSync;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-01-05 12:00', 'America/New_York'));
});

/** A paid clothing order from an outside customer through a member's link (cart ref) or personal code. */
function customerOrder(string $subtotal, ?string $ref = null, ?string $code = null, string $email = 'shopper@example.com'): ShopifyOrder
{
    static $id = 900000;
    $id++;

    return app(ShopifyOrderSync::class)->apply([
        'id' => $id, 'name' => '#R'.$id, 'email' => $email, 'financial_status' => 'paid', 'created_at' => now()->toIso8601String(),
        'current_subtotal_price' => $subtotal,
        'note_attributes' => $ref === null ? [] : [['name' => 'cng_ref', 'value' => $ref]],
        'discount_codes' => $code === null ? [] : [['code' => $code, 'amount' => '20.00', 'type' => 'percentage']],
    ]);
}

function bonusLines(int $orderId): Collection
{
    return CommissionEntry::query()->where(['source_type' => 'shopify_order', 'source_id' => $orderId])->where('rule_code', 'retail.bonus')->get();
}

it('pays the member 10% of a customer\'s clothing order through their link, at month end, and nobody else (Sprint 25d)', function () {
    RetailFocusUpdate::apply(now()->subMinute()->toImmutable());
    [$sponsor, $seller] = sponsorLine(2);

    // $100 of clothes with the 20% code: Shopify's subtotal is $80 (after discount, before tax and shipping).
    $order = customerOrder('80.00', ref: (string) $seller->id);

    $lines = bonusLines($order->id);
    expect($lines)->toHaveCount(1)
        ->and($lines[0]->member_id)->toBe($seller->id)
        ->and($lines[0]->net_cents)->toBe(800)
        ->and($lines[0]->plan_version)->toBe('v30.1')
        ->and($lines[0]->rule_detail)->toContain('Retail bonus 10%')
        ->and(app(PlatformClock::class)->local($lines[0]->release_at)->toDateString())->toBe('2027-01-31')
        ->and(CommissionEntry::query()->where('source_id', $order->id)->where('member_id', $sponsor->id)->exists())->toBeFalse(); // tree off until CNG confirms
});

it('rounds down to the cent and credits orders by personal code when no link was remembered', function () {
    RetailFocusUpdate::apply(now()->subMinute()->toImmutable());
    $seller = activeMember();

    $order = customerOrder('79.99', code: 'CNG-'.$seller->id);

    expect($order->credited_member_id)->toBe($seller->id)
        ->and(bonusLines($order->id)->sole()->net_cents)->toBe(799); // $7.999 → $7.99
});

it('moves an order to the next month end when its 13-day hold has not passed, and applies the first-month cutoff', function () {
    $plan = app(CompPlanRepository::class);
    RetailFocusUpdate::apply(now()->subMinute()->toImmutable());
    $schedule = app(RetailBonusSchedule::class);
    $tz = 'America/New_York';
    $early = new Member(['joined_at' => CarbonImmutable::parse('2026-11-03', $tz)]);
    $late = new Member(['joined_at' => CarbonImmutable::parse('2027-01-12', $tz)]);
    $at = fn (string $d) => CarbonImmutable::parse($d, $tz);
    $day = fn (CarbonImmutable $r) => $r->setTimezone($tz)->toDateString();

    expect($day($schedule->releaseAt($plan->current(), $early, $at('2027-01-10 09:00'))))->toBe('2027-01-31') // hold ends 23rd
        ->and($day($schedule->releaseAt($plan->current(), $early, $at('2027-01-25 09:00'))))->toBe('2027-02-28') // hold ends 7 Feb
        ->and($day($schedule->releaseAt($plan->current(), $late, $at('2027-01-13 09:00'))))->toBe('2027-02-28'); // joined after the 10th
});

it('claws the bonus back when the customer\'s order is refunded or cancelled', function () {
    RetailFocusUpdate::apply(now()->subMinute()->toImmutable());
    $seller = activeMember();
    $order = customerOrder('150.00', ref: (string) $seller->id);
    expect(bonusLines($order->id)->sole()->net_cents)->toBe(1500);

    app(ShopifyOrderSync::class)->apply(['id' => $order->shopify_order_id, 'name' => $order->name, 'email' => 'shopper@example.com',
        'financial_status' => 'paid', 'created_at' => $order->ordered_at->toIso8601String(), 'current_subtotal_price' => '0.00',
        'note_attributes' => [['name' => 'cng_ref', 'value' => (string) $seller->id]]]);

    expect((int) CommissionEntry::query()->where(['source_type' => 'shopify_order', 'source_id' => $order->id, 'member_id' => $seller->id])->sum('net_cents'))->toBe(0);
});

it('pays no retail bonus on a member\'s own purchase through their own link', function () {
    RetailFocusUpdate::apply(now()->subMinute()->toImmutable());
    $seller = activeMember();

    $order = customerOrder('200.00', ref: (string) $seller->id, email: $seller->user->email);

    expect($order->buyer_member_id)->toBe($seller->id)->and(bonusLines($order->id))->toHaveCount(0);
});

it('pays nothing on customer orders under the earlier plan', function () {
    $seller = activeMember();
    expect(bonusLines(customerOrder('100.00', ref: (string) $seller->id)->id))->toHaveCount(0);
});

it('also pays the tree on customer orders once CNG switches it on, with the seller in the buyer\'s place', function () {
    RetailFocusUpdate::apply(now()->subMinute()->toImmutable());
    [$upline, $seller] = sponsorLine(2);
    wearOrder($upline, '650.00');
    wearOrder($seller, '650.00');
    setPlanRules(['retail_orders_pay_upline' => true]);

    $order = customerOrder('650.00', ref: (string) $seller->id);

    expect(bonusLines($order->id)->sole()->net_cents)->toBe(6500)
        ->and(paidBy('shopify_order', $order->id))->toHaveKey($upline->id)
        ->and(CommissionEntry::query()->where(['source_id' => $order->id, 'member_id' => $upline->id])->value('rule_detail'))->toStartWith('Customer order · seller CP6');

    // The seller's own next purchase is still priced against their own purchases only.
    expect(CommissionEntry::query()->where(['source_id' => $order->id, 'member_id' => $upline->id])->value('buyer_cycle_id'))->toBeNull();
});

it('shows the member their bonus and personal code on Shop clothing', function () {
    RetailFocusUpdate::apply(now()->subMinute()->toImmutable());
    $seller = activeMember();
    $seller->forceFill(['shopify_discount_code' => 'CNG-'.$seller->id, 'shopify_discount_active' => true])->save();
    customerOrder('80.00', ref: (string) $seller->id);

    $this->actingAs($seller->user)->get('/shop')->assertInertia(fn (Assert $p) => $p
        ->where('retailBonus.percent', 10)->where('retailBonus.pendingCents', 800)->where('retailBonus.nextReleaseOn', '2027-01-31')
        ->where('discount.code', 'CNG-'.$seller->id)
        ->where('me.shopLink', 'https://billyisaac.shop/discount/CNG-'.$seller->id.'?redirect=%2F%3Fref%3D'.$seller->linkSlug()));
});
