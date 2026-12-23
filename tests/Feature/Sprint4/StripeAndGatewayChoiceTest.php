<?php

use App\Domain\Commerce\Address;
use App\Domain\Commerce\BooksCheckout;
use App\Domain\Commerce\CardDetails;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\PaymentMethod;
use App\Domain\Payments\PaymentGateways;
use App\Domain\Payments\Stripe\StripeGateway;
use App\Support\Money\Money;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function saveStripe(): void
{
    test()->actingAs(owner())->put('/admin/integrations/stripe/sandbox', ['values' => [
        'publishable_key' => 'pk_test_abc', 'secret_key' => 'sk_test_abc', 'webhook_secret' => 'whsec_x',
    ]])->assertSessionHasNoErrors();
}

it('lets the owner switch card payments to Stripe only after its keys are saved, with a reason and SMS code', function () {
    Http::fake(['api.stripe.com/*' => Http::response(['livemode' => false])]);
    $owner = owner();
    $this->actingAs($owner);

    $this->post('/admin/integrations/choose', ['what' => 'card_gateway', 'value' => 'stripe', 'reason' => 'Testing with Stripe', 'code' => smsCodeFor($owner)])
        ->assertSessionHasErrors('value');
    expect(app(PaymentGateways::class)->chosen())->toBe('nmi');

    saveStripe();
    $this->post('/admin/integrations/choose', ['what' => 'card_gateway', 'value' => 'stripe', 'reason' => 'Testing with Stripe', 'code' => smsCodeFor($owner)])
        ->assertSessionHasNoErrors();

    expect(app(PaymentGateways::class)->chosen())->toBe('stripe')
        ->and(app(PaymentGateways::class)->clientConfig())->toBe(['gateway' => 'stripe', 'publicKey' => 'pk_test_abc', 'ready' => true])
        ->and(DB::table('audit_logs')->where('action', 'payments.gateway_chosen')->exists())->toBeTrue();

    $this->get('/admin/integrations')->assertInertia(fn (Assert $p) => $p->where('choices.cardGateway', 'stripe')->where('choices.payoutProvider', 'paymenture'));
});

it('charges, saves and refunds cards through Stripe with idempotency keys', function () {
    Http::fake([
        'api.stripe.com/v1/balance' => Http::response(['livemode' => false]),
        'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_1']),
        'api.stripe.com/v1/payment_intents' => Http::response(['id' => 'pi_1', 'status' => 'succeeded']),
        'api.stripe.com/v1/refunds' => Http::response(['id' => 're_1', 'status' => 'succeeded']),
    ]);
    saveStripe();
    $owner = owner();
    app(PaymentGateways::class)->choose('stripe', 'test', $owner);

    $member = makeMember();
    [$order, $result] = app(BooksCheckout::class)->buy($member, Address::fromArray(shipToUs()), new CardDetails('pm_card_visa', 'visa', '4242', '12/30'), (string) Str::uuid());

    expect($result->approved())->toBeTrue()
        ->and($order->fresh()->gateway)->toBe('stripe')
        ->and($order->fresh()->provider_transaction_id)->toBe('pi_1')
        ->and(PaymentMethod::query()->where('member_id', $member->id)->value('gateway'))->toBe('stripe');

    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payment_intents') && $r->hasHeader('Idempotency-Key') && $r['customer'] === 'cus_1' && (int) $r['amount'] === $order->total_cents);

    $refund = app(StripeGateway::class)->refund('pi_1', Money::cents(1000), $order->reference);
    expect($refund->approved())->toBeTrue();
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/refunds') && $r['payment_intent'] === 'pi_1' && (int) $r['amount'] === 1000);
});

it('keeps charging a saved card on the gateway that saved it after the choice changes', function () {
    $member = activeMember();
    expect(PaymentMethod::query()->where('member_id', $member->id)->value('gateway'))->toBe('test');

    Http::fake(['api.stripe.com/*' => Http::response(['livemode' => false])]);
    saveStripe();
    app(PaymentGateways::class)->choose('stripe', 'test', owner());

    $this->actingAs($member->user)->post('/books/buy', ['ship_to' => shipToUs(), 'checkout_key' => (string) Str::uuid(), 'use_saved_card' => true, 'autoship' => false, 'certify_retail_customer' => true])
        ->assertSessionHasNoErrors();
    expect(Order::query()->where('member_id', $member->id)->latest('id')->value('gateway'))->toBe('test');
    Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'payment_intents'));
});
