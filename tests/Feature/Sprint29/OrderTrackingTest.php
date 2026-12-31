<?php

use App\Domain\Commerce\Fulfilment;
use App\Domain\Commerce\Order;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Shopify\OrderTracking;
use App\Domain\Shopify\ShopifyClient;
use App\Domain\Shopify\ShopifyOrder;
use App\Domain\Shopify\ShopifyShipment;
use App\Notifications\ClothingShipped;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 29g · Clothing package tracking from Shopify, My orders, the Seel exclusion and A5 late shipments.
 */

beforeEach(function () {
    installPlatform();
    Notification::fake();
    app(IntegrationVault::class)->save(Provider::Shopify, Mode::Sandbox, ['shop_domain' => 'billy-isaac.myshopify.com', 'client_id' => 'cid', 'client_secret' => 'shop-secret'], owner());
});

function trackedOrder(array $overrides = []): array
{
    return array_merge([
        'id' => 7770001, 'name' => '#2001', 'email' => 'ana@example.com', 'created_at' => now()->toIso8601String(),
        'cancelled_at' => null, 'financial_status' => 'paid', 'fulfillment_status' => null, 'current_subtotal_price' => '150.00',
        'note_attributes' => [],
        'line_items' => [
            ['title' => 'Logo tee', 'vendor' => 'Tapstitch', 'price' => '60.00', 'quantity' => 1, 'current_quantity' => 1, 'total_discount' => '0.00'],
            ['title' => 'Linen shirt', 'vendor' => 'Trendsi', 'price' => '87.50', 'quantity' => 1, 'current_quantity' => 1, 'total_discount' => '0.00'],
            ['title' => 'Worry-Free Purchase', 'vendor' => 'Seel', 'price' => '2.50', 'quantity' => 1, 'current_quantity' => 1, 'total_discount' => '0.00'],
        ],
    ], $overrides);
}

function package(array $overrides = []): array
{
    return array_merge([
        'id' => 880001, 'order_id' => 7770001, 'status' => 'success', 'shipment_status' => null,
        'created_at' => now()->toIso8601String(), 'updated_at' => now()->toIso8601String(),
        'tracking_company' => 'USPS', 'tracking_number' => '9400100000000000000001', 'tracking_url' => 'https://tools.usps.com/go/TrackConfirmAction?tLabels=9400100000000000000001',
        'service' => 'tapstitch', 'line_items' => [['vendor' => 'Tapstitch', 'quantity' => 1]],
    ], $overrides);
}

function sendTracked(array $payload, string $eventId, string $topic = 'orders/updated'): TestResponse
{
    $body = json_encode($payload);

    return test()->call('POST', '/webhooks/shopify', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $body, 'shop-secret', true)),
        'HTTP_X_SHOPIFY_EVENT_ID' => $eventId,
        'HTTP_X_SHOPIFY_TOPIC' => $topic,
    ], $body);
}

it('never counts Seel shipping protection as clothing volume', function () {
    $member = activeMember(user: ['email' => 'ana@example.com', 'email_verified_at' => now()]);

    sendTracked(trackedOrder(), 'e1', 'orders/paid')->assertOk();

    $order = ShopifyOrder::query()->sole();
    expect($order->volume_cents)->toBe(14750)
        ->and($order->excluded_cents)->toBe(250)
        ->and($order->vendors)->toBe(['Tapstitch', 'Trendsi'])
        ->and($member->openCycle()->fresh()->clothing_cents)->toBe(14750);
});

it('records each supplier package from the order and fulfillment webhooks, once, and alerts the buyer when it ships and is delivered', function () {
    $member = activeMember(user: ['email' => 'ana@example.com', 'email_verified_at' => now()]);
    sendTracked(trackedOrder(), 'e1', 'orders/paid')->assertOk();
    expect(ShopifyOrder::query()->with('shipments')->sole()->trackingState())->toBe(OrderTracking::PREPARING);

    // Tapstitch ships first: Shopify sends the order update with its fulfillment, and the fulfillment webhook.
    sendTracked(trackedOrder(['fulfillment_status' => 'partial', 'fulfillments' => [package()]]), 'e2')->assertOk();
    sendTracked(package(), 'e3', 'fulfillments/create')->assertOk();
    sendTracked(package(), 'e3', 'fulfillments/create')->assertOk(); // the same delivery twice

    $order = ShopifyOrder::query()->with('shipments')->sole();
    expect($order->shipments)->toHaveCount(1)
        ->and($order->trackingState())->toBe(OrderTracking::PARTLY_SHIPPED)
        ->and($order->shipments[0]->shipper())->toBe('Tapstitch')
        ->and($order->shipments[0]->tracking_number)->toBe('9400100000000000000001');
    Notification::assertSentToTimes($member->user, ClothingShipped::class, 1);

    // Trendsi ships the rest; then the carrier reports both delivered.
    $this->travel(1)->hours();
    $trendsi = package(['id' => 880002, 'service' => 'trendsi', 'tracking_company' => 'UPS', 'tracking_number' => '1Z999', 'tracking_url' => 'https://www.ups.com/track?tracknum=1Z999', 'line_items' => [['vendor' => 'Trendsi', 'quantity' => 1]], 'created_at' => now()->toIso8601String(), 'updated_at' => now()->toIso8601String()]);
    sendTracked(trackedOrder(['fulfillment_status' => 'fulfilled', 'fulfillments' => [package(), $trendsi]]), 'e4')->assertOk();
    expect(ShopifyOrder::query()->with('shipments')->sole()->trackingState())->toBe(OrderTracking::SHIPPED);

    $this->travel(2)->days();
    sendTracked(package(['shipment_status' => 'out_for_delivery', 'updated_at' => now()->toIso8601String()]), 'e5', 'fulfillments/update');
    expect(ShopifyOrder::query()->with('shipments')->sole()->trackingState())->toBe(OrderTracking::OUT_FOR_DELIVERY);

    $this->travel(1)->hours();
    sendTracked(package(['shipment_status' => 'delivered', 'updated_at' => now()->toIso8601String()]), 'e6', 'fulfillments/update');
    sendTracked(array_merge($trendsi, ['shipment_status' => 'delivered', 'updated_at' => now()->toIso8601String()]), 'e7', 'fulfillments/update');

    // An older update arriving late changes nothing.
    sendTracked(package(['shipment_status' => 'in_transit', 'updated_at' => now()->subDay()->toIso8601String()]), 'e8', 'fulfillments/update');

    $order = ShopifyOrder::query()->with('shipments')->sole();
    expect($order->trackingState())->toBe(OrderTracking::DELIVERED)
        ->and($order->shipments->every(fn (ShopifyShipment $s): bool => $s->delivered_at !== null))->toBeTrue()
        ->and($order->volume_cents)->toBe(14750); // packages never change commissions
    Notification::assertSentToTimes($member->user, ClothingShipped::class, 4); // two shipped, two delivered
});

it('ignores a package for an order it has not synced yet, and keeps tracking links to http(s) only', function () {
    sendTracked(package(['order_id' => 999]), 'e1', 'fulfillments/create')->assertOk();
    expect(ShopifyShipment::query()->count())->toBe(0);

    activeMember(user: ['email' => 'ana@example.com', 'email_verified_at' => now()]);
    sendTracked(trackedOrder(['fulfillments' => [package(['tracking_url' => 'javascript:alert(1)'])]]), 'e2', 'orders/paid');
    expect(ShopifyShipment::query()->sole()->tracking_url)->toBeNull();
});

it('shows a distributor every clothing and Books order with packages, and customer orders with status only', function () {
    $ana = activeMember(user: ['email' => 'ana@example.com', 'email_verified_at' => now()]);
    $ana->forceFill(['username' => 'ana'])->save();

    sendTracked(trackedOrder(['fulfillments' => [package()], 'fulfillment_status' => 'partial']), 'e1', 'orders/paid');
    // A retail customer through Ana's link, already shipped.
    sendTracked(trackedOrder(['id' => 7770002, 'name' => '#2002', 'email' => 'shopper@example.com', 'note_attributes' => [['name' => 'cng_ref', 'value' => 'ana']],
        'fulfillments' => [package(['id' => 880009, 'order_id' => 7770002])], 'fulfillment_status' => 'fulfilled']), 'e2', 'orders/paid');
    // A Books order printed and shipped by Lulu.
    $books = Order::query()->create(['reference' => 'CNG-TEST01', 'idempotency_key' => 'k1', 'member_id' => $ana->id, 'source' => Order::SOURCE_ONE_TIME, 'status' => Order::STATUS_PAID,
        'books_quantity' => 1, 'subtotal_cents' => 19999, 'shipping_cents' => 2000, 'tax_cents' => 0, 'total_cents' => 21999, 'currency' => 'USD', 'tax_status' => 'none', 'paid_at' => now()]);
    Fulfilment::query()->create(['order_id' => $books->id, 'status' => Fulfilment::SHIPPED, 'tracking_url' => 'https://lulu.example/track/1']);

    $this->actingAs($ana->user)->get('/orders')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('orders')
        ->has('mine', 3) // the clothing order, this Books order, and the Books order Ana joined with
        ->has('customers', 1)
        ->where('customers.0.name', '#2002')
        ->where('customers.0.state', OrderTracking::SHIPPED)
        ->missing('customers.0.packages.0')
        ->etc());

    $html = json_encode($this->get('/orders')->viewData('page'));
    expect($html)->toContain('9400100000000000000001')->toContain('lulu.example')
        ->and(substr_count($html, 'shopper@example.com'))->toBe(0);
});

it('shows a store customer who later joins their earlier orders, without crediting them', function () {
    sendTracked(trackedOrder(['email' => 'late@example.com']), 'e1', 'orders/paid');
    expect(ShopifyOrder::query()->sole()->buyer_member_id)->toBeNull();

    $late = activeMember(user: ['email' => 'late@example.com', 'email_verified_at' => now()]);

    $mine = collect($this->actingAs($late->user)->get('/orders')->viewData('page')['props']['mine'])->where('kind', 'clothing')->values();
    expect($mine)->toHaveCount(1)->and($mine[0]['name'])->toBe('#2001')->and($mine[0]['countsForRank'])->toBeFalse();
    expect(ShopifyOrder::query()->sole()->buyer_member_id)->toBeNull();
});

it('lists late shipments by supplier on A5', function () {
    activeMember(user: ['email' => 'ana@example.com', 'email_verified_at' => now()]);
    sendTracked(trackedOrder(), 'e1', 'orders/paid');
    sendTracked(trackedOrder(['id' => 7770003, 'name' => '#2003', 'fulfillment_status' => 'fulfilled', 'fulfillments' => [package(['id' => 880003, 'order_id' => 7770003])]]), 'e2', 'orders/paid');
    $this->travel(6)->days();

    $this->actingAs(staff('support'))->get('/admin/shopify-orders?filter=late')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('late.late', 1)
        ->where('late.bySupplier.0.supplier', 'Tapstitch')
        ->has('orders.data', 1)
        ->where('orders.data.0.name', '#2001')
        ->where('orders.data.0.excludedCents', 250)
        ->etc());
});

it('registers the package webhooks, and keeps order sync working when the app lacks read_fulfillments', function () {
    Http::fake([
        '*/admin/oauth/access_token' => Http::response(['access_token' => 't', 'expires_in' => 86399]),
        '*/graphql.json' => function ($request) {
            $topic = (string) data_get(json_decode($request->body(), true), 'variables.topic', '');

            return str_starts_with($topic, 'FULFILLMENTS')
                ? Http::response(['errors' => [['message' => 'Access denied for webhookSubscriptionCreate field.']]])
                : Http::response(['data' => ['webhookSubscriptionCreate' => ['userErrors' => [], 'webhookSubscription' => ['id' => 'gid://1']]]]);
        },
    ]);

    $result = app(ShopifyClient::class)->registerWebhooks('https://charmnetworkglobal.com/webhooks/shopify');

    expect($result['registered'])->toBe(ShopifyClient::TOPICS)
        ->and($result['missing'])->toBe(ShopifyClient::TRACKING_TOPICS)
        ->and($result['reasons']['FULFILLMENTS_CREATE'])->toBe('Access denied for webhookSubscriptionCreate field.');
});
