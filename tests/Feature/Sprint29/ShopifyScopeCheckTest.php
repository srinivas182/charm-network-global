<?php

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Shopify\ShopifyClient;
use Illuminate\Support\Facades\Http;

/*
 * Sprint 29h · Test connection lists the access scopes the store has not granted, and Register webhooks
 * shows Shopify's own reason when it refuses the package-tracking topics.
 */

beforeEach(function () {
    installPlatform();
    app(IntegrationVault::class)->save(Provider::Shopify, Mode::Sandbox, ['shop_domain' => 'billy-isaac.myshopify.com', 'client_id' => 'cid', 'client_secret' => 'shop-secret'], owner());
});

/** @param  list<string>  $scopes */
function fakeShopWithScopes(array $scopes): void
{
    Http::fake([
        '*/admin/oauth/access_token' => Http::response(['access_token' => 't', 'expires_in' => 86399]),
        '*/graphql.json' => Http::response(['data' => [
            'shop' => ['name' => 'BILLY ISAAC', 'myshopifyDomain' => 'billy-isaac.myshopify.com'],
            'currentAppInstallation' => ['accessScopes' => array_map(fn (string $handle) => ['handle' => $handle], $scopes)],
        ]]),
    ]);
}

it('says plainly that everything is granted', function () {
    fakeShopWithScopes(array_keys(ShopifyClient::REQUIRED_SCOPES));

    $result = app(IntegrationVault::class)->test(Provider::Shopify, Mode::Sandbox, owner());

    expect($result->passed)->toBeTrue()
        ->and($result->message)->toBe('Connected to BILLY ISAAC. Next, select Register webhooks.');
});

it('names the scopes the store has not granted, and what each is for', function () {
    fakeShopWithScopes(['read_customers', 'write_customers', 'read_discounts', 'write_discounts', 'read_orders', 'read_products']);

    $result = app(IntegrationVault::class)->test(Provider::Shopify, Mode::Sandbox, owner());

    expect($result->passed)->toBeTrue()
        ->and($result->message)->toContain('has not granted the app: read_fulfillments (package tracking)')
        ->and($result->message)->toContain('Settings → Apps → CNG Platform');
});

it('treats a write scope as covering its read scope', function () {
    expect(ShopifyClient::missingScopes(['currentAppInstallation' => ['accessScopes' => array_map(
        fn (string $handle) => ['handle' => $handle],
        ['write_orders', 'write_fulfillments', 'write_customers', 'write_discounts', 'write_products'],
    )]]))->toBe([]);
});

it('does not block the connection when Shopify reports no scopes', function () {
    expect(ShopifyClient::missingScopes(['shop' => ['name' => 'BILLY ISAAC']]))->toBe([]);
});

it('shows Shopify\'s own reason on the admin screen when tracking is refused', function () {
    Http::fake([
        '*/admin/oauth/access_token' => Http::response(['access_token' => 't', 'expires_in' => 86399]),
        '*/graphql.json' => function ($request) {
            $topic = (string) data_get(json_decode($request->body(), true), 'variables.topic', '');

            return str_starts_with($topic, 'FULFILLMENTS')
                ? Http::response(['data' => ['webhookSubscriptionCreate' => ['userErrors' => [['field' => ['topic'], 'message' => 'Topic is not supported for this app.']], 'webhookSubscription' => null]]])
                : Http::response(['data' => ['webhookSubscriptionCreate' => ['userErrors' => [], 'webhookSubscription' => ['id' => 'gid://1']]]]);
        },
    ]);

    $this->actingAs(owner())->post('/admin/integrations/shopify/webhooks')
        ->assertRedirect()
        ->assertSessionHas('status', fn (string $status) => str_contains($status, 'Shopify said: “Topic is not supported for this app.”')
            && str_contains($status, 'Select Test connection to see which access scopes'));
});
