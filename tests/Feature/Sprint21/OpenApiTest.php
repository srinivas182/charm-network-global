<?php

use App\Domain\Api\ApiKey;
use App\Domain\Api\ApiKeys;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Refunds;
use App\Domain\Webhooks\ReleasedCommissions;
use App\Domain\Webhooks\WebhookDelivery;
use App\Domain\Webhooks\WebhookEndpoint;
use App\Domain\Webhooks\Webhooks;
use App\Jobs\DeliverWebhook;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

const HOOK = 'https://93.184.216.34/cng-hook';

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function apiKey(array $scopes, ?CarbonImmutable $expires = null): string
{
    return app(ApiKeys::class)->create('Test tool', $scopes, $expires, owner())['secret'];
}

function hookEndpoint(array $events, bool $contact = false): array
{
    return app(Webhooks::class)->save(null, ['name' => 'CRM', 'url' => HOOK, 'events' => $events, 'include_contact' => $contact], owner());
}

it('creates keys on A24 for the owner only, shows the key once, and stores only a hash', function () {
    $this->actingAs(staff('support'))->get('/admin/api')->assertForbidden();
    $this->actingAs(owner())->post('/admin/api/keys', ['name' => 'QuickBooks', 'scopes' => ['orders.read'], 'expires_on' => now()->addYear()->toDateString()])
        ->assertSessionHas('api_secret', fn ($s) => preg_match('/^cng_[0-9a-f]{8}_[0-9a-f]{40}$/', $s['value']) === 1);
    $key = ApiKey::query()->sole();
    $secret = session('api_secret')['value'];
    expect($key->secret_hash)->toBe(hash('sha256', $secret))->and(DB::table('api_keys')->where('secret_hash', $secret)->exists())->toBeFalse();
    $this->actingAs(owner())->get('/admin/api')->assertInertia(fn ($p) => $p->component('admin/api')->where('keys.0.prefix', 'cng_'.$key->prefix.'_…')->missing('keys.0.secret_hash'));
    expect(DB::table('audit_logs')->where('action', 'api.key_created')->exists())->toBeTrue();
});

it('answers only with a valid, unexpired, unrevoked key that has the permission', function () {
    $m = activeMember();
    $token = apiKey(['members.read']);

    $this->getJson('/api/v1/members')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
    $this->withToken('cng_00000000_'.str_repeat('a', 40))->getJson('/api/v1/members')->assertStatus(401);
    $this->withToken($token)->getJson('/api/v1/orders')->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.scopes', ['members.read']);

    $this->withToken($token)->getJson('/api/v1/members/'.$m->id)->assertOk()->assertJsonPath('data.id', $m->id)->assertJsonMissingPath('data.email')->assertJsonMissingPath('data.mobile');
    $contact = apiKey(['members.contact']); // contact implies members.read
    $this->withToken($contact)->getJson('/api/v1/members/'.$m->id)->assertJsonPath('data.email', $m->user->email);

    app(ApiKeys::class)->revoke(ApiKey::query()->where('scopes', json_encode(['members.read']))->firstOrFail(), 'Tool retired', owner());
    $this->withToken($token)->getJson('/api/v1/me')->assertStatus(401);

    $expiring = apiKey(['events.read'], now()->addDay());
    $this->travel(2)->days();
    $this->withToken($expiring)->getJson('/api/v1/events')->assertStatus(401);
    $this->getJson('/api/v1/nothing-here')->assertStatus(404)->assertJsonPath('error.code', 'not_found');
});

it('pages lists by id, filters them, and never exposes private fields', function () {
    [$a, $b, $c] = sponsorLine(3);
    $token = apiKey(['members.read', 'orders.read', 'commissions.read', 'cycles.read', 'payouts.read', 'events.read']);

    $first = $this->withToken($token)->getJson('/api/v1/members?limit=2')->assertOk()->json();
    expect($first['data'])->toHaveCount(2)->and($first['next_after'])->toBe($first['data'][1]['id']);
    $second = $this->withToken($token)->getJson('/api/v1/members?limit=2&after='.$first['next_after'])->json();
    expect($second['data'][0]['id'])->toBeGreaterThan($first['next_after']);

    $this->withToken($token)->getJson('/api/v1/members?sponsor_id='.$a->id)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $b->id);
    $orders = $this->withToken($token)->getJson('/api/v1/orders?member_id='.$c->id)->assertOk()->json('data');
    expect($orders)->toHaveCount(1)->and($orders[0])->not->toHaveKeys(['ship_to', 'email', 'provider_transaction_id', 'payment_method_id']);
    $this->withToken($token)->getJson('/api/v1/commissions?member_id='.$a->id)->assertOk()->assertJsonPath('data.0.member_id', $a->id);
    $this->withToken($token)->getJson('/api/v1/cycles?member_id='.$c->id)->assertJsonPath('data.0.has_books', true);
    $this->withToken($token)->getJson('/api/v1/orders?since=not-a-date')->assertStatus(422)->assertJsonPath('error.code', 'invalid_parameter');

    expect(DB::table('api_requests')->where('path', 'like', '/api/v1/members%')->where('status', 200)->count())->toBeGreaterThanOrEqual(3);
});

it('limits each key to 120 requests a minute', function () {
    $token = apiKey(['members.read']);
    $id = ApiKey::query()->value('id');
    for ($i = 0; $i < 120; $i++) {
        RateLimiter::hit('api-key:'.$id, 60);
    }
    $this->withToken($token)->getJson('/api/v1/me')->assertStatus(429)->assertHeader('Retry-After');
});

it('refuses webhook addresses that are not public https', function (string $url) {
    expect(fn () => app(Webhooks::class)->save(null, ['name' => 'x', 'url' => $url, 'events' => ['order.paid']], owner()))
        ->toThrow(InvalidArgumentException::class);
})->with(['http://example.com/hook', 'https://localhost/hook', 'https://127.0.0.1/hook', 'https://10.0.0.5/hook', 'https://192.168.1.2/hook', 'https://[::1]/hook', 'https://metadata.internal/x']);

it('sends signed events when members activate, orders are paid or refunded, and commissions are released', function () {
    Http::fake([HOOK => Http::response('ok')]);
    ['secret' => $secret] = hookEndpoint(['member.activated', 'order.paid', 'order.refunded', 'commission.released'], contact: true);
    expect($secret)->toStartWith('whsec_');

    [$sponsor, $m] = sponsorLine(2);
    $types = WebhookDelivery::query()->pluck('event')->all();
    expect($types)->toContain('member.activated')->toContain('order.paid')
        ->and(WebhookDelivery::query()->where('status', 'delivered')->count())->toBe(count($types));

    Http::assertSent(function ($request) use ($secret) {
        [$t, $v1] = [str($request->header('CNG-Signature')[0])->between('t=', ',')->toString(), str($request->header('CNG-Signature')[0])->after('v1=')->toString()];

        return hash_equals(hash_hmac('sha256', $t.'.'.$request->body(), $secret), $v1) && $request->header('CNG-Delivery')[0] === $request['id'];
    });
    $paid = WebhookDelivery::query()->where('event', 'order.paid')->latest('id')->firstOrFail();
    expect($paid->payload['data']['member']['email'])->toBe($m->user->email)->and($paid->payload['data']['order']['total_cents'])->toBeGreaterThan(0);

    app(Refunds::class)->refund(Order::query()->where('member_id', $m->id)->firstOrFail(), 'Customer changed their mind', owner(), atGateway: false);
    expect(WebhookDelivery::query()->where('event', 'order.refunded')->exists())->toBeTrue();

    app(ReleasedCommissions::class)->run(); // first run only sets the starting point
    $this->travel(14)->days();
    expect(app(ReleasedCommissions::class)->run())->toBeGreaterThanOrEqual(1);
    $released = WebhookDelivery::query()->where('event', 'commission.released')->firstOrFail();
    expect($released->payload['data']['amount_cents'])->toBeGreaterThan(0)->and($released->payload['data']['member']['id'])->toBe($sponsor->id);
});

it('sends member.dormant and only to endpoints that asked for it', function () {
    Http::fake([HOOK => Http::response('ok')]);
    hookEndpoint(['member.dormant']);
    $m = activeMember(autoship: false);
    expect(WebhookDelivery::query()->count())->toBe(0);
    $this->travel(61)->days(); // cycle 1 had Books; cycle 2 has none, so the member becomes dormant when it closes
    $this->artisan('cng:daily');
    expect(WebhookDelivery::query()->where('event', 'member.dormant')->get()->pluck('payload.data.member.id')->all())->toContain($m->id);
});

it('retries failed deliveries, marks them failed, and lets staff send them again', function () {
    Http::fake([HOOK => Http::sequence()->push('down', 500)->push('down', 503)->push('ok', 200)]);
    ['endpoint' => $endpoint] = hookEndpoint(['order.paid']);
    $delivery = $endpoint->deliveries()->create(['event_id' => (string) Str::uuid(), 'event' => 'order.paid', 'payload' => ['id' => 'x', 'type' => 'order.paid']]);

    $job = new DeliverWebhook($delivery->id);
    expect(fn () => $job->handle(app(Factory::class)))->toThrow(RuntimeException::class);
    expect($delivery->fresh()->status)->toBe('retrying')->and($delivery->fresh()->response_status)->toBe(500);
    expect(fn () => $job->handle(app(Factory::class)))->toThrow(RuntimeException::class);
    $job->failed(null);
    expect($delivery->fresh()->status)->toBe('failed')->and($endpoint->fresh()->failing_since)->not->toBeNull();

    $this->actingAs(owner())->post("/admin/api/deliveries/{$delivery->id}/resend")->assertRedirect();
    expect($delivery->fresh()->status)->toBe('delivered')->and($delivery->fresh()->attempts)->toBe(3)->and($endpoint->fresh()->failing_since)->toBeNull();
});

it('lets staff test, rotate and remove endpoints, all audited', function () {
    Http::fake([HOOK => Http::response('ok')]);
    $this->actingAs(owner())->post('/admin/api/endpoints', ['name' => 'Zapier', 'url' => HOOK, 'events' => ['order.paid']])->assertSessionHas('api_secret');
    $endpoint = WebhookEndpoint::query()->sole();
    $this->actingAs(owner())->post("/admin/api/endpoints/{$endpoint->id}/test")->assertSessionHas('status', 'Test event delivered.');
    Http::assertSent(fn ($r) => $r->header('CNG-Event')[0] === 'ping');
    $old = $endpoint->secret;
    $this->actingAs(owner())->post("/admin/api/endpoints/{$endpoint->id}/rotate")->assertSessionHas('api_secret');
    expect($endpoint->fresh()->secret)->not->toBe($old)->and(DB::table('webhook_endpoints')->value('secret'))->not->toContain('whsec_');
    $this->actingAs(owner())->delete("/admin/api/endpoints/{$endpoint->id}", ['reason' => 'No longer used'])->assertRedirect();
    expect(WebhookEndpoint::query()->count())->toBe(0)
        ->and(DB::table('audit_logs')->whereIn('action', ['webhooks.endpoint_created', 'webhooks.test_sent', 'webhooks.secret_rotated', 'webhooks.endpoint_deleted'])->count())->toBe(4);
});

it('publishes an OpenAPI 3.1 file and a developer page from the same description', function () {
    $spec = $this->getJson('/api/v1/openapi.json')->assertOk()->json();
    expect($spec['openapi'])->toBe('3.1.0')->and(array_keys($spec['paths']))->toContain('/members', '/orders', '/commissions', '/me')
        ->and(array_keys($spec['webhooks']))->toContain('order.paid', 'commission.released');
    $this->get('/developers')->assertOk()->assertInertia(fn ($p) => $p->component('developers')->has('endpoints', 8));
});

it('keeps v1 free of write endpoints', function () {
    $token = apiKey(['members.read']);
    $this->withToken($token)->postJson('/api/v1/members', ['name' => 'x'])->assertStatus(405);
});

it('adds write endpoints (e.g. retail sales) only if CNG confirms')->todo();
