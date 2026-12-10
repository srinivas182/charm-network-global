<?php

use App\Domain\Commerce\Chargeback;
use App\Domain\Commerce\Order;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\Shopify\ShopifyOrderSync;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function stripeEvent(array $event, string $secret = 'whsec_test_secret'): TestResponse
{
    $body = (string) json_encode($event);
    $t = time();

    return test()->call('POST', '/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', $t.'.'.$body, $secret),
    ], $body);
}

function nmiEvent(array $event, string $key = 'nmi-signing-key'): TestResponse
{
    $body = (string) json_encode($event);
    $nonce = 'abc123';

    return test()->call('POST', '/webhooks/nmi', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_SIGNATURE' => "t={$nonce},s=".hash_hmac('sha256', $nonce.'.'.$body, $key),
    ], $body);
}

function orderOnGateway(string $gateway, string $transaction): Order
{
    $order = Order::query()->where('member_id', activeMember()->id)->latest('id')->firstOrFail();
    $order->forceFill(['gateway' => $gateway, 'provider_transaction_id' => $transaction])->save();

    return $order;
}

it('takes Stripe disputes and dashboard refunds automatically, signature-checked and once only', function () {
    Http::fake(['*' => Http::response(['livemode' => false, 'available' => []])]);
    $disputed = orderOnGateway('stripe', 'pi_dispute');
    $refunded = orderOnGateway('stripe', 'pi_refund');
    $this->actingAs(owner())->put('/admin/integrations/stripe/sandbox', ['values' => [
        'publishable_key' => 'pk_test_abc', 'secret_key' => 'sk_test_abc', 'webhook_secret' => 'whsec_test_secret',
    ]])->assertSessionHasNoErrors();
    auth()->logout();

    $dispute = ['id' => 'evt_1', 'type' => 'charge.dispute.created', 'data' => ['object' => ['id' => 'dp_1', 'payment_intent' => 'pi_dispute', 'reason' => 'fraudulent']]];

    stripeEvent($dispute, 'wrong-secret')->assertStatus(401);
    stripeEvent($dispute)->assertOk();
    stripeEvent($dispute)->assertOk();
    expect(Chargeback::query()->where('order_id', $disputed->id)->count())->toBe(1)
        ->and($disputed->fresh()->status)->toBe(Order::STATUS_CHARGED_BACK);

    stripeEvent(['id' => 'evt_2', 'type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => 'pi_refund', 'refunded' => true]]])->assertOk();
    expect($refunded->fresh()->status)->toBe(Order::STATUS_REFUNDED);
});

it('takes NMI chargebacks and portal refunds automatically, signature-checked', function () {
    Http::fake(['*' => Http::response('response=1&responsetext=OK&response_code=100')]);
    $order = orderOnGateway('nmi', '9001');
    $other = orderOnGateway('nmi', '9002');
    $this->actingAs(owner())->put('/admin/integrations/nmi/sandbox', ['values' => [
        'security_key' => 'my-sandbox-key-5678', 'tokenization_key' => 'my-public-key', 'webhook_signing_key' => 'nmi-signing-key',
    ]])->assertSessionHasNoErrors();
    auth()->logout();

    nmiEvent(['event_id' => 'e1', 'event_type' => 'transaction.chargeback.batch.complete', 'event_body' => ['transaction_id' => '9001']], 'bad')->assertStatus(401);
    nmiEvent(['event_id' => 'e1', 'event_type' => 'transaction.chargeback.batch.complete', 'event_body' => ['transaction_id' => '9001']])->assertOk();
    expect($order->fresh()->status)->toBe(Order::STATUS_CHARGED_BACK);

    nmiEvent(['event_id' => 'e2', 'event_type' => 'transaction.refund.success', 'event_body' => ['transaction_id' => '9002']])->assertOk();
    expect($other->fresh()->status)->toBe(Order::STATUS_REFUNDED);
});

it('reverses clothing commissions when Shopify reports a partial refund', function () {
    [$upline, $buyer] = sponsorLine(2);
    $order = wearOrder($buyer, '650.00');
    $before = (int) CommissionEntry::query()->where(['source_type' => 'shopify_order', 'source_id' => $order->id])->sum('net_cents');
    expect($before)->toBeGreaterThan(0);

    app(ShopifyOrderSync::class)->sync(array_merge($order->payload ?? [], [
        'id' => $order->shopify_id, 'email' => $buyer->user->email, 'financial_status' => 'partially_refunded', 'current_subtotal_price' => '300.00',
    ]));

    $after = (int) CommissionEntry::query()->where(['source_type' => 'shopify_order', 'source_id' => $order->id])->sum('net_cents');
    expect($after)->toBeLessThan($before);
})->todo('Confirm with William how partial clothing refunds are paid (full reversal now; re-post on the lower amount?) — TO BE CONFIRMED');
