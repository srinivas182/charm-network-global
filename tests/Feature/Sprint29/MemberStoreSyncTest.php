<?php

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Jobs\SyncShopifyCustomer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/*
 * Sprint 29i · QA on 31 Dec found members' 20% codes and store accounts still "being set up": the
 * store had not yet granted write_customers and the discount scopes, and the retry only ran daily.
 * Now the sync runs hourly, and Register webhooks queues it at once.
 */

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('queues members without a store account or code every hour', function () {
    $member = makeMember();
    Queue::fake();

    $this->artisan('cng:shopify-members-sync')->expectsOutputToContain('not connected')->assertSuccessful();
    Queue::assertNotPushed(SyncShopifyCustomer::class);

    app(IntegrationVault::class)->save(Provider::Shopify, Mode::Sandbox, ['shop_domain' => 'billy-isaac.myshopify.com', 'client_id' => 'cid', 'client_secret' => 'shop-secret'], owner());

    $this->artisan('cng:shopify-members-sync')->expectsOutputToContain('Queued 1 member(s)')->assertSuccessful();
    Queue::assertPushed(SyncShopifyCustomer::class, fn (SyncShopifyCustomer $job) => $job->memberId === $member->id);
});

it('is on the hourly schedule', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'cng:shopify-members-sync'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('0 * * * *');
});

it('queues members as soon as Register webhooks succeeds', function () {
    $member = makeMember();
    app(IntegrationVault::class)->save(Provider::Shopify, Mode::Sandbox, ['shop_domain' => 'billy-isaac.myshopify.com', 'client_id' => 'cid', 'client_secret' => 'shop-secret'], owner());
    Http::fake([
        '*/admin/oauth/access_token' => Http::response(['access_token' => 't', 'expires_in' => 86399]),
        '*/graphql.json' => Http::response(['data' => ['webhookSubscriptionCreate' => ['userErrors' => [], 'webhookSubscription' => ['id' => 'gid://1']]]]),
    ]);
    Queue::fake();

    $this->actingAs(owner())->post('/admin/integrations/shopify/webhooks')->assertRedirect();

    Queue::assertPushed(SyncShopifyCustomer::class, fn (SyncShopifyCustomer $job) => $job->memberId === $member->id);
});
