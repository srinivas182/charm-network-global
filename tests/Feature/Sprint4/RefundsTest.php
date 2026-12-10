<?php

use App\Domain\Commerce\Chargeback;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Refunds;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\Wallet;
use App\Domain\Members\Member;
use App\Domain\Payouts\PayoutService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function booksOrderOf(Member $member): Order
{
    return Order::query()->where('member_id', $member->id)->latest('id')->firstOrFail();
}

it('refunds a Books order in one action: money, every level of commission, and an audit record', function () {
    [$l3, $l2, $l1] = sponsorLine(3);
    $buyer = activeMember($l1);
    $order = booksOrderOf($buyer);
    expect(array_sum(paidBy('books_order', $order->id)))->toBe(13333 + 1333 + 333);

    $owner = owner();
    $this->actingAs($owner)->post("/admin/refunds/{$order->id}/refund", ['reason' => 'Customer changed their mind', 'code' => smsCodeFor($owner)])
        ->assertSessionHasNoErrors();

    $order->refresh();
    $net = (int) CommissionEntry::query()->where(['source_type' => 'books_order', 'source_id' => $order->id])->sum('net_cents');
    expect($order->status)->toBe(Order::STATUS_REFUNDED)
        ->and($order->refunded_at)->not->toBeNull()
        ->and($net)->toBe(0)
        ->and(CommissionEntry::query()->where(['source_type' => 'books_order', 'source_id' => $order->id, 'kind' => CommissionEntry::REVERSAL])->count())->toBe(3)
        ->and(DB::table('audit_logs')->where('action', 'order.refunded')->exists())->toBeTrue();
});

it('needs the SMS code and the refund capability', function () {
    $order = booksOrderOf(activeMember());

    $owner = owner();
    $this->actingAs($owner)->post("/admin/refunds/{$order->id}/refund", ['reason' => 'Customer changed their mind', 'code' => '000000'])
        ->assertSessionHasErrors('code');
    expect($order->fresh()->status)->toBe(Order::STATUS_PAID);

    $this->actingAs(staff('compliance'))->get('/admin/refunds')->assertForbidden();
    $this->actingAs(staff('support'))->get('/admin/refunds')->assertOk();
});

it('cancels the membership when a join order is refunded inside the cancellation window', function () {
    $member = activeMember();
    $join = booksOrderOf($member);
    $join->forceFill(['source' => Order::SOURCE_JOIN])->save();
    $owner = owner();

    $this->actingAs($owner)->post("/admin/refunds/{$join->id}/refund", ['reason' => 'Three-day cancellation', 'cancel_membership' => true, 'code' => smsCodeFor($owner)])
        ->assertSessionHasNoErrors();

    expect($member->fresh()->status)->toBe(Member::STATUS_CANCELLED);
});

it('records a chargeback with its $50 fee, drives the balance negative and freezes payouts until recovered', function () {
    [$upline, $buyer] = sponsorLine(2);
    $this->travel(14)->days();
    $order = booksOrderOf($buyer);

    $this->actingAs(owner())->post("/admin/refunds/{$order->id}/chargeback", ['reason' => 'Card holder disputed the charge', 'provider_ref' => 'CB-1'])
        ->assertSessionHasNoErrors();

    $wallet = app(Wallet::class);
    expect($order->fresh()->status)->toBe(Order::STATUS_CHARGED_BACK)
        ->and(Chargeback::query()->where('order_id', $order->id)->value('fee_cents'))->toBe(5000)
        ->and(CommissionEntry::query()->where(['member_id' => $buyer->id, 'kind' => CommissionEntry::CHARGEBACK_FEE])->value('net_cents'))->toBe(-5000)
        ->and($wallet->isFrozen($buyer))->toBeTrue()
        ->and(app(PayoutService::class)->blockers($buyer))->toContain('Negative balance: withdrawals frozen until recovered');

    // The same dispute arriving twice is recorded once.
    app(Refunds::class)->chargeback($order->fresh(), 'test', 'CB-1', 'again');
    expect(Chargeback::query()->count())->toBe(1);

    $this->actingAs(owner())->get('/admin/refunds?ref='.$order->reference)->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/refunds')->where('order.reference', $order->reference)->has('chargebacks', 1)->where('negativeBalances.0.memberId', $buyer->id));
});
