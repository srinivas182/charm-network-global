<?php

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Members\Member;
use App\Domain\Shopify\ShopifyCustomers;
use App\Jobs\SyncShopifyCustomer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function connectShopifyStore(): void
{
    app(IntegrationVault::class)->save(Provider::Shopify, Mode::Sandbox, ['shop_domain' => 'billy-isaac.myshopify.com', 'client_id' => 'cid', 'client_secret' => 'shop-secret'], owner());
}

/**
 * The GraphQL query and variables of a request to Shopify (empty for the token request).
 *
 * @return array{query: string, variables: array<string, mixed>}
 */
function gql(Request $r): array
{
    $json = json_decode($r->body(), true);

    return ['query' => (string) ($json['query'] ?? ''), 'variables' => (array) ($json['variables'] ?? [])];
}

/** Fakes the Shopify Admin API; $existing is the customer id a search by email returns. */
function fakeShopifyCustomers(?string $existing = null): void
{
    Http::fake([
        'billy-isaac.myshopify.com/admin/oauth/access_token' => Http::response(['access_token' => 'tok', 'expires_in' => 86399]),
        'billy-isaac.myshopify.com/admin/api/*' => function (Request $r) use ($existing) {
            $body = gql($r);
            $q = $body['query'];

            return Http::response(['data' => match (true) {
                str_contains($q, 'customers(first') => ['customers' => ['nodes' => $existing === null ? [] : [['id' => $existing]]]],
                str_contains($q, 'customerCreate') => ['customerCreate' => ['customer' => ['id' => 'gid://shopify/Customer/777'], 'userErrors' => []]],
                str_contains($q, 'customerUpdate') => ['customerUpdate' => ['customer' => ['id' => $body['variables']['input']['id']], 'userErrors' => []]],
                str_contains($q, 'tagsAdd') => ['tagsAdd' => ['userErrors' => []]],
                str_contains($q, 'tagsRemove') => ['tagsRemove' => ['userErrors' => []]],
                str_contains($q, 'codeDiscountNodeByCode') => ['codeDiscountNodeByCode' => null],
                str_contains($q, 'discountCodeBasicCreate') => ['discountCodeBasicCreate' => ['codeDiscountNode' => ['id' => 'gid://shopify/DiscountCodeNode/55'], 'userErrors' => []]],
                str_contains($q, 'discountCodeDeactivate') => ['discountCodeDeactivate' => ['userErrors' => []]],
                str_contains($q, 'discountCodeActivate') => ['discountCodeActivate' => ['userErrors' => []]],
                default => [],
            }]);
        },
    ]);
}

it('adds each new member to the Shopify store as a customer tagged "CNG Member" (Sprint 25h)', function () {
    connectShopifyStore();
    fakeShopifyCustomers();

    $member = makeMember(user: ['name' => 'Maria del Carmen Lopez', 'email' => 'maria@example.com']);

    expect($member->fresh())->shopify_customer_id->toBe('gid://shopify/Customer/777')->shopify_tagged->toBeTrue()->shopify_email->toBe('maria@example.com');
    Http::assertSent(fn (Request $r) => str_contains(gql($r)['query'], 'customerCreate')
        && gql($r)['variables']['input'] === ['email' => 'maria@example.com', 'firstName' => 'Maria', 'lastName' => 'del Carmen Lopez', 'tags' => ['CNG Member', 'CNG-'.$member->id]]);
});

it('links a member who already shopped to their existing store customer, keeping their history', function () {
    connectShopifyStore();
    fakeShopifyCustomers('gid://shopify/Customer/42');

    $member = makeMember(user: ['email' => 'old.customer@example.com']);

    expect($member->fresh()?->shopify_customer_id)->toBe('gid://shopify/Customer/42');
    Http::assertNotSent(fn (Request $r) => str_contains(gql($r)['query'], 'customerCreate'));
    Http::assertSent(fn (Request $r) => str_contains(gql($r)['query'], 'tagsAdd') && gql($r)['variables']['id'] === 'gid://shopify/Customer/42');
});

it('takes the member tags off when a membership ends, and backfills members on the daily run', function () {
    Queue::fake();
    $member = makeMember();
    connectShopifyStore();
    $customers = app(ShopifyCustomers::class);

    // Not yet in the store: due.
    expect($customers->queueDue())->toBe(1);
    Queue::assertPushed(SyncShopifyCustomer::class, fn (SyncShopifyCustomer $j) => $j->memberId === $member->id);

    $member->forceFill(['shopify_customer_id' => 'gid://shopify/Customer/9', 'shopify_email' => $member->user->email, 'shopify_tagged' => true,
        'shopify_discount_code' => 'CNG-'.$member->id, 'shopify_discount_id' => 'gid://shopify/DiscountCodeNode/55', 'shopify_discount_active' => true])->save();
    expect($customers->due()->count())->toBe(0);

    $member->forceFill(['status' => Member::STATUS_CANCELLED])->save();
    expect($customers->due()->pluck('members.id')->all())->toBe([$member->id]);

    fakeShopifyCustomers();
    $customers->sync($member->fresh() ?? $member);
    Http::assertSent(fn (Request $r) => str_contains(gql($r)['query'], 'tagsRemove'));
    Http::assertSent(fn (Request $r) => str_contains(gql($r)['query'], 'discountCodeDeactivate')); // 25d: the 20% code stops too
    expect($member->fresh())->shopify_tagged->toBeFalse()->shopify_discount_active->toBeFalse()
        ->and($member->fresh()?->shopLink())->toBe('https://billyisaac.shop/?ref='.$member->linkSlug());
});

it('does nothing until the Shopify store is connected, and keeps the reason when Shopify refuses', function () {
    $member = makeMember();
    expect($member->fresh()?->shopify_customer_id)->toBeNull()
        ->and(app(ShopifyCustomers::class)->queueDue())->toBe(0);

    connectShopifyStore();
    Http::fake([
        'billy-isaac.myshopify.com/admin/oauth/access_token' => Http::response(['access_token' => 'tok', 'expires_in' => 86399]),
        'billy-isaac.myshopify.com/admin/api/*' => Http::response(['errors' => [['message' => 'Access denied for customers field. Required access: `read_customers` access scope.']]]),
    ]);

    expect(fn () => app(ShopifyCustomers::class)->sync($member))->toThrow(RuntimeException::class);
    expect($member->fresh()?->shopify_sync_error)->toContain('Access denied');
});

it('shows the member their store account on Shop clothing', function () {
    $member = activeMember();
    $member->forceFill(['shopify_customer_id' => 'gid://shopify/Customer/9', 'shopify_tagged' => true])->save();

    $this->actingAs($member->user)->get('/shop')->assertInertia(fn (Assert $p) => $p->where('store.ready', true)
        ->where('store.account', 'https://billyisaac.shop/account')->where('store.email', $member->user->email));
});

it('gives each member a personal 20% code for the whole store and turns their link into a discount link (Sprint 25d)', function () {
    connectShopifyStore();
    fakeShopifyCustomers();

    $member = makeMember();

    Http::assertSent(fn (Request $r) => str_contains(gql($r)['query'], 'discountCodeBasicCreate')
        && gql($r)['variables']['d']['code'] === 'CNG-'.$member->id
        && gql($r)['variables']['d']['customerGets'] === ['value' => ['percentage' => 0.2], 'items' => ['all' => true]]
        && gql($r)['variables']['d']['context'] === ['all' => 'ALL']);
    expect($member->fresh())->shopify_discount_active->toBeTrue()->shopify_discount_code->toBe('CNG-'.$member->id)
        ->and($member->fresh()?->shopLink())->toBe('https://billyisaac.shop/discount/CNG-'.$member->id.'?redirect=%2F%3Fref%3D'.$member->linkSlug());
});

it('keeps the store customer when the discount access is missing, and records why', function () {
    connectShopifyStore();
    Http::fake([
        'billy-isaac.myshopify.com/admin/oauth/access_token' => Http::response(['access_token' => 'tok', 'expires_in' => 86399]),
        'billy-isaac.myshopify.com/admin/api/*' => function (Request $r) {
            $q = gql($r)['query'];

            return str_contains($q, 'Discount') || str_contains($q, 'discount')
                ? Http::response(['errors' => [['message' => 'Access denied for codeDiscountNodeByCode field. Required access: `read_discounts` access scope.']]])
                : Http::response(['data' => match (true) {
                    str_contains($q, 'customers(first') => ['customers' => ['nodes' => []]],
                    str_contains($q, 'customerCreate') => ['customerCreate' => ['customer' => ['id' => 'gid://shopify/Customer/777'], 'userErrors' => []]],
                    default => [],
                }]);
        },
    ]);

    $member = makeMember();

    expect($member->fresh())->shopify_customer_id->toBe('gid://shopify/Customer/777')->shopify_discount_active->toBeFalse()
        ->and($member->fresh()?->shopify_sync_error)->toContain('Discount code')
        ->and($member->fresh()?->shopLink())->toBe('https://billyisaac.shop/?ref='.$member->linkSlug());
});
