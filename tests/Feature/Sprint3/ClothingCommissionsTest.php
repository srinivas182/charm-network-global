<?php

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\Wallet;
use App\Domain\Shopify\ShopifyOrder;
use App\Domain\Shopify\ShopifyOrderSync;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('Scenario A: upline CP8, Level 1 buyer CP3 → $30.00 (lesser of the two ranks)', function () {
    [$upline, $buyer] = sponsorLine(2);
    wearOrder($upline, '850.00');
    $order = wearOrder($buyer, '320.00');

    expect(paidBy('shopify_order', $order->id))->toBe([$upline->id => 3000])
        ->and(CommissionEntry::query()->where(['source_type' => 'shopify_order', 'source_id' => $order->id])->where('kind', 'clothing')->value('rule_detail'))->toStartWith('Clothing · CP3 buyer vs CP8 upline → CP3 · Level 1');
});

it('Scenario B: upline CP1, buyer CP11 → $10.00', function () {
    [$upline, $buyer] = sponsorLine(2);
    wearOrder($upline, '150.00');
    $order = wearOrder($buyer, '1150.00');

    expect(paidBy('shopify_order', $order->id))->toBe([$upline->id => 1000]);
});

it('Scenario C: everyone CP6 → $60 / $12 / $10 / $8 / $6 across Levels 1–5', function () {
    $line = sponsorLine(6);
    foreach ($line as $m) {
        wearOrder($m, '650.00');
    }
    [$l5, $l4, $l3, $l2, $l1, $buyer] = $line;
    $order = wearOrder($buyer, '10.00'); // buyer stays CP6 ($660): Method A pays nothing more…

    expect(paidBy('shopify_order', $order->id))->toBe([]);

    // …so check the buyer's first order, which reached CP6.
    $first = ShopifyOrder::query()->where('buyer_member_id', $buyer->id)->orderBy('id')->firstOrFail();
    expect(paidBy('shopify_order', $first->id))->toBe([$l1->id => 6000, $l2->id => 1200, $l3->id => 1000, $l4->id => 800, $l5->id => 600]);
});

it('Scenario D: an upline without auto-ship or own clothing gets $0.00, and the level rolls up', function () {
    [$top, $noAutoship, $buyer] = sponsorLine(3);
    wearOrder($top, '650.00');
    wearOrder($noAutoship, '650.00');
    $noAutoship->subscription->forceFill(['status' => 'cancelled'])->save();

    $order = wearOrder($buyer, '650.00');

    expect(paidBy('shopify_order', $order->id))->toBe([$top->id => 6000])
        ->and(CommissionEntry::query()->where(['source_type' => 'shopify_order', 'source_id' => $order->id, 'member_id' => $noAutoship->id])->value('rule_detail'))->toContain('no Books auto-ship');

    // With "CNG keeps it", the unqualified member's level is used up: the top member is paid as Level 2.
    setPlanRules(['clothing_unqualified_upline' => 'company']);
    $second = activeMember($noAutoship);
    expect(paidBy('shopify_order', wearOrder($second, '650.00')->id))->toBe([$top->id => 1200]);
});

it('pays a buyer with no auto-ship nothing at all', function () {
    [$upline, $buyer] = sponsorLine(2);
    wearOrder($upline, '650.00');
    $buyer->subscription->forceFill(['status' => 'cancelled'])->save();

    $order = wearOrder($buyer, '650.00');
    expect(paidBy('shopify_order', $order->id))->toBe([])
        ->and(DB::table('commission_runs')->where(['source_type' => 'shopify_order', 'source_id' => $order->id])->value('outcome'))->toBe('buyer_unqualified');
});

dataset('mid-cycle methods', [
    'A · pay the difference (recommended)' => ['difference', 7000, 26333, 33333],
    'B · full new-bracket rate again' => ['full', 7000, 33333, 40333],
    'C · price the purchase on its own' => ['standalone', 7000, 6000, 13000],
]);

it('pays mid-cycle upgrades by the plan\'s method: $700 then $640 more (spec 3.5.1)', function (string $method, int $first, int $second, int $total) {
    setPlanRules(['clothing_mid_cycle_method' => $method]);
    [$upline, $buyer] = sponsorLine(2);
    wearOrder($upline, '1400.00'); // CP13
    $cycle = $buyer->openCycle();

    $a = wearOrder($buyer, '700.00');
    $b = wearOrder($buyer, '640.00');

    expect(paidBy('shopify_order', $a->id)[$upline->id])->toBe($first)
        ->and(paidBy('shopify_order', $b->id)[$upline->id])->toBe($second)
        ->and($first + $second)->toBe($total)
        ->and($cycle->fresh()->cp_rank)->toBe(13)
        ->and($buyer->fresh()->openCycle()->id)->toBe($cycle->id); // the cycle never resets
})->with('mid-cycle methods');

it('reverses 100% of an order\'s clothing commissions on cancellation', function () {
    [$upline, $buyer] = sponsorLine(2);
    wearOrder($upline, '650.00');
    $order = wearOrder($buyer, '650.00');
    $held = app(Wallet::class)->balances($upline)['held'];

    app(ShopifyOrderSync::class)->apply([
        'id' => $order->shopify_order_id, 'name' => $order->name, 'email' => $buyer->user->email, 'financial_status' => 'paid',
        'created_at' => $order->ordered_at->toIso8601String(), 'current_subtotal_price' => '650.00', 'cancelled_at' => now()->toIso8601String(),
    ]);

    $reversal = CommissionEntry::query()->where(['source_type' => 'shopify_order', 'source_id' => $order->id, 'kind' => 'reversal'])->firstOrFail();
    expect($reversal->net_cents)->toBe(-6000)
        ->and(app(Wallet::class)->balances($upline)['held']->cents)->toBe($held->cents - 6000);
});
