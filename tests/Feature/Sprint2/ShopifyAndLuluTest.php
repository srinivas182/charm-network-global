<?php

use App\Domain\Commerce\Address;
use App\Domain\Commerce\BooksCheckout;
use App\Domain\Commerce\CardDetails;
use App\Domain\Commerce\Fulfilment;
use App\Domain\Commerce\Order;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Shopify\ShopifyOrder;
use App\Notifications\BookShipped;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    installPlatform();
    Notification::fake();
    Http::fake([
        'api.sandbox.lulu.com/auth/*' => Http::response(['access_token' => 'lulu', 'expires_in' => 3600]),
        'api.sandbox.lulu.com/print-jobs/' => Http::response(['id' => 98765], 201),
    ]);
    $vault = app(IntegrationVault::class);
    $vault->save(Provider::Shopify, Mode::Sandbox, ['shop_domain' => 'billy-isaac.myshopify.com', 'client_id' => 'cid', 'client_secret' => 'shop-secret'], owner());
    $vault->save(Provider::Lulu, Mode::Sandbox, ['client_key' => 'ck', 'client_secret' => 'lulu-secret', 'contact_email' => 'ops@cng.test'], owner());
});

function shopifyOrder(array $overrides = []): array
{
    return array_merge([
        'id' => 5550001, 'name' => '#1001', 'email' => 'buyer@example.com', 'created_at' => now()->toIso8601String(),
        'cancelled_at' => null, 'financial_status' => 'paid', 'current_subtotal_price' => '120.00', 'note_attributes' => [],
    ], $overrides);
}

function sendShopify(array $payload, string $eventId = 'evt-1', ?string $secret = 'shop-secret'): TestResponse
{
    $body = json_encode($payload);
    $hmac = base64_encode(hash_hmac('sha256', $body, (string) $secret, true));

    return test()->call('POST', '/webhooks/shopify', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_SHOPIFY_HMAC_SHA256' => $hmac,
        'HTTP_X_SHOPIFY_EVENT_ID' => $eventId,
        'HTTP_X_SHOPIFY_TOPIC' => 'orders/paid',
    ], $body);
}

it('rejects Shopify webhooks without a valid signature', function () {
    sendShopify(shopifyOrder(), secret: 'wrong')->assertStatus(401);
    expect(ShopifyOrder::query()->count())->toBe(0);
});

it('credits a member\'s own clothing order to their cycle and moves the CP rank up mid-cycle without resetting it', function () {
    $member = activeMember(user: ['email' => 'buyer@example.com', 'email_verified_at' => now()]);
    $cycle = $member->openCycle();

    sendShopify(shopifyOrder())->assertOk();
    sendShopify(shopifyOrder())->assertOk(); // same event delivered twice

    $cycle->refresh();
    expect(ShopifyOrder::query()->count())->toBe(1)
        ->and(ShopifyOrder::query()->value('attribution'))->toBe(ShopifyOrder::BY_MEMBER_EMAIL)
        ->and($cycle->clothing_cents)->toBe(12000)
        ->and($cycle->cp_rank)->toBe(1);

    $this->travel(10)->days();
    sendShopify(shopifyOrder(['id' => 5550002, 'name' => '#1002', 'current_subtotal_price' => '300.00', 'created_at' => now()->toIso8601String()]), 'evt-2');

    $cycle->refresh();
    expect($cycle->clothing_cents)->toBe(42000)
        ->and($cycle->cp_rank)->toBe(4)
        ->and($cycle->number)->toBe(1)
        ->and($member->fresh()->openCycle()->id)->toBe($cycle->id);

    // A cancellation takes the volume back out.
    sendShopify(shopifyOrder(['id' => 5550002, 'name' => '#1002', 'current_subtotal_price' => '300.00', 'cancelled_at' => now()->toIso8601String()]), 'evt-3');
    expect($cycle->fresh()->clothing_cents)->toBe(12000);
});

it('credits retail orders to the member whose link was on the cart, and lets staff assign unlinked orders within 14 days', function () {
    $jane = activeMember(user: ['email' => 'jane@example.com']);
    $jane->forceFill(['username' => 'jane'])->save();

    sendShopify(shopifyOrder(['note_attributes' => [['name' => 'cng_ref', 'value' => 'jane']]]))->assertOk();
    expect(ShopifyOrder::query()->first())->credited_member_id->toBe($jane->id)->attribution->toBe(ShopifyOrder::BY_CART_REF);

    sendShopify(shopifyOrder(['id' => 5550003, 'name' => '#1003', 'email' => 'stranger@example.com']), 'evt-9');
    $unlinked = ShopifyOrder::query()->where('name', '#1003')->firstOrFail();
    expect($unlinked->credited_member_id)->toBeNull();

    $this->actingAs(staff('support'))->post("/admin/shopify-orders/{$unlinked->id}/assign", ['member_id' => $jane->id, 'reason' => 'Customer emailed the receipt'])->assertSessionHasNoErrors();
    expect($unlinked->fresh()->credited_member_id)->toBe($jane->id)
        ->and(AuditLog::query()->where('action', 'shopify.order_assigned')->value('reason'))->toBe('Customer emailed the receipt');

    $this->travel(15)->days();
    $this->post("/admin/shopify-orders/{$unlinked->id}/assign", ['member_id' => $jane->id, 'reason' => 'Late request'])->assertSessionHasErrors('member_id');
});

it('treats an order with the member\'s own link and own account email as their own order, even before the email is verified', function () {
    $member = activeMember(user: ['email' => 'Muskan@Example.com', 'email_verified_at' => null]);
    $member->forceFill(['username' => 'muskan'])->save();
    $cycle = $member->openCycle();

    sendShopify(shopifyOrder(['email' => 'muskan@example.com', 'note_attributes' => [['name' => 'cng_ref', 'value' => 'muskan']]]))->assertOk();

    expect(ShopifyOrder::query()->first())->buyer_member_id->toBe($member->id)->attribution->toBe(ShopifyOrder::BY_MEMBER_EMAIL)
        ->and($cycle->fresh()->clothing_cents)->toBe(12000);
});

it('counts an order with only the account email (no link) as the member\'s own in pre-launch test mode, but needs a verified email otherwise', function () {
    $member = activeMember(user: ['email' => 'pavan@example.com', 'email_verified_at' => null]);

    sendShopify(shopifyOrder(['id' => 9101, 'email' => 'pavan@example.com']), 'evt-9101')->assertOk();
    expect(ShopifyOrder::query()->where('shopify_order_id', 9101)->sole()->buyer_member_id)->toBeNull();

    config(['cng.test_mode' => true]);
    sendShopify(shopifyOrder(['id' => 9102, 'email' => 'pavan@example.com']), 'evt-9102')->assertOk();
    expect(ShopifyOrder::query()->where('shopify_order_id', 9102)->value('buyer_member_id'))->toBe($member->id);
});

it('repairs missed webhooks in the nightly reconciliation', function () {
    Http::fake([
        'billy-isaac.myshopify.com/admin/oauth/access_token' => Http::response(['access_token' => 'shp', 'expires_in' => 86399]),
        'billy-isaac.myshopify.com/admin/api/*' => Http::response(['data' => ['orders' => [
            'pageInfo' => ['hasNextPage' => false, 'endCursor' => null],
            'nodes' => [['legacyResourceId' => '777', 'name' => '#1777', 'email' => 'x@example.com', 'createdAt' => now()->toIso8601String(), 'cancelledAt' => null, 'displayFinancialStatus' => 'PAID', 'customAttributes' => [], 'currentSubtotalPriceSet' => ['shopMoney' => ['amount' => '55.50']], 'customer' => null]],
        ]]]),
    ]);

    $this->artisan('cng:shopify-reconcile')->assertSuccessful();

    expect(ShopifyOrder::query()->where('shopify_order_id', 777)->value('volume_cents'))->toBe(5550);
});

it('updates the print status and tracking from signed Lulu webhooks and emails the member', function () {
    $member = activeMember();
    $order = Order::query()->where('member_id', $member->id)->firstOrFail();
    $order->fulfilment->forceFill(['lulu_job_id' => '98765'])->save();

    $body = json_encode(['topic' => 'PRINT_JOB_STATUS_CHANGED', 'data' => ['id' => 98765, 'status' => ['name' => 'SHIPPED', 'changed' => now()->toIso8601String()], 'line_items' => [['tracking_urls' => ['https://track.example/1Z']]]]]);
    $call = fn (string $secret) => $this->call('POST', '/webhooks/lulu', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_LULU_HMAC_SHA256' => hash_hmac('sha256', $body, $secret)], $body);

    $call('wrong')->assertStatus(401);
    $call('lulu-secret')->assertOk();
    $call('lulu-secret')->assertOk();

    expect($order->fulfilment->fresh())->status->toBe(Fulfilment::SHIPPED)->tracking_url->toBe('https://track.example/1Z');
    Notification::assertSentToTimes($member->user, BookShipped::class, 1);
});

it('matches the member by their Shopify account email when the order email is a Google Pay email (round 3)', function () {
    config(['cng.test_mode' => true]);
    $member = activeMember(user: ['email' => 'harejer562@diycharm.com', 'email_verified_at' => null]);

    sendShopify(shopifyOrder(['id' => 9201, 'email' => 'someone.gpay@gmail.com', 'customer' => ['id' => 77, 'email' => 'harejer562@diycharm.com']]), 'evt-9201')->assertOk();

    expect(ShopifyOrder::query()->where('shopify_order_id', 9201)->sole()->buyer_member_id)->toBe($member->id);
});

it('attaches a clothing order bought before the first Books payment to the new cycle (round 3: missing from the Shop page)', function () {
    config(['cng.test_mode' => true]);
    $member = makeMember(user: ['email' => 'sona@example.com']);
    sendShopify(shopifyOrder(['id' => 9301, 'email' => 'sona@example.com']), 'evt-9301')->assertOk();
    expect(ShopifyOrder::query()->where('shopify_order_id', 9301)->sole())->buyer_member_id->toBe($member->id)->cycle_id->toBeNull();

    app(BooksCheckout::class)->buy($member, Address::fromArray(shipToUs()),
        new CardDetails('fake-ok', 'visa', '4242', '12/30'), (string) Str::uuid());

    $cycle = $member->refresh()->openCycle();
    expect(ShopifyOrder::query()->where('shopify_order_id', 9301)->sole()->cycle_id)->toBe($cycle->id)
        ->and($cycle->fresh()->clothing_cents)->toBe(12000);
});
