<?php

use App\Domain\Integrations\IntegrationAccount;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Payments\FakeGateway;
use App\Domain\Payments\Nmi\NmiGateway;
use App\Domain\Payments\PaymentGateway;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => installPlatform());

function saveNmi(string $mode = 'sandbox', array $values = []): TestResponse
{
    return test()->put("/admin/integrations/nmi/{$mode}", ['values' => array_merge(['security_key' => 'my-sandbox-key-5678', 'tokenization_key' => 'my-public-key'], $values)]);
}

it('shows every provider with its step-by-step guide and field tips, never the saved secrets', function () {
    $this->actingAs(owner());
    saveNmi()->assertSessionHasNoErrors();

    $this->get('/admin/integrations')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/integrations')
        ->has('providers', 11)
        ->where('providers.0.provider', 'nmi')
        ->where('providers.0.modes.sandbox.fields.security_key', ['saved' => true, 'hint' => '•••• 5678'])
        ->where('providers.0.modes.sandbox.fields.tokenization_key.value', 'my-public-key')
        ->has('providers.0.guide.steps', 6)
        ->where('providers.6.provider', 'shopify')->has('providers.6.webhooks', 1)
        ->where('providers.0.fieldDefs.0.tip', fn (string $tip) => str_contains($tip, 'Settings → Security Keys'))
    );

    // Stored encrypted; the audit log names the fields, never the values.
    expect(DB::table('integration_accounts')->value('values'))->not->toContain('my-sandbox-key-5678')
        ->and(json_encode(AuditLog::query()->where('action', 'integration.keys_changed')->value('meta')))->not->toContain('my-sandbox-key');
});

it('keeps a saved secret when its box is left empty, and clears the test result on change', function () {
    $this->actingAs(owner());
    saveNmi();
    IntegrationAccount::query()->update(['test_passed' => true]);

    saveNmi(values: ['security_key' => '', 'tokenization_key' => 'new-public-key']);

    $account = IntegrationAccount::query()->firstOrFail();
    expect($account->values['security_key'])->toBe('my-sandbox-key-5678')
        ->and($account->values['tokenization_key'])->toBe('new-public-key')
        ->and($account->test_passed)->toBeNull();
});

it('tests each provider against its real API, then goes live only with tested keys and an SMS code', function () {
    Http::fake([
        'secure.nmi.com/api/query.php' => Http::sequence()->push('<error_response>Authentication Failed</error_response>')->push('<nm_response></nm_response>'),
    ]);
    $this->actingAs(owner());

    saveNmi('live');
    $this->post('/admin/integrations/nmi/live/test')->assertSessionHas('status', fn (string $s) => str_starts_with($s, 'Not connected'));
    $this->post('/admin/integrations/nmi/mode', ['mode' => 'live', 'reason' => 'Launch day', 'code' => smsCodeFor(owner())])->assertSessionHasErrors('mode');

    $this->post('/admin/integrations/nmi/live/test')->assertSessionHas('status', fn (string $s) => str_starts_with($s, 'Connected'));
    $this->post('/admin/integrations/nmi/mode', ['mode' => 'live', 'reason' => 'Launch day', 'code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/admin/integrations/nmi/mode', ['mode' => 'live', 'reason' => 'Launch day', 'code' => smsCodeFor(owner())])->assertSessionHasNoErrors();

    expect(app(IntegrationVault::class)->mode(Provider::Nmi))->toBe(Mode::Live)
        ->and(app(PaymentGateway::class))->toBeInstanceOf(NmiGateway::class)
        ->and(AuditLog::query()->where('action', 'integration.went_live')->value('reason'))->toBe('Launch day');

    // Changing live keys that are in use needs a code too.
    saveNmi('live', ['tokenization_key' => 'other'])->assertSessionHasErrors('code');
});

it('uses the test payment stand-in outside production until NMI is set up', function () {
    expect(app(PaymentGateway::class))->toBeInstanceOf(FakeGateway::class);
});

it('checks Avalara, Lulu, Shopify and Twilio keys', function () {
    Http::fake([
        'sandbox-rest.avatax.com/api/v2/utilities/ping' => Http::response(['authenticated' => true]),
        'api.sandbox.lulu.com/auth/*' => Http::response(['access_token' => 'lulu-token', 'expires_in' => 3600]),
        'billy-isaac.myshopify.com/admin/oauth/access_token' => Http::response(['access_token' => 'shp-token', 'expires_in' => 86399]),
        'billy-isaac.myshopify.com/admin/api/*' => Http::response(['data' => ['shop' => ['name' => 'Billy Isaac', 'myshopifyDomain' => 'billy-isaac.myshopify.com']]]),
        'verify.twilio.com/*' => Http::response(['friendly_name' => 'Charm Network Global']),
    ]);
    $this->actingAs(owner());
    $vault = app(IntegrationVault::class);

    $vault->save(Provider::Avalara, Mode::Sandbox, ['account_id' => '1100012345', 'license_key' => 'LIC', 'company_code' => 'CNG', 'origin_line1' => '1 Main', 'origin_city' => 'Miami', 'origin_region' => 'FL', 'origin_postal_code' => '33101'], owner());
    $vault->save(Provider::Lulu, Mode::Sandbox, ['client_key' => 'ck', 'client_secret' => 'cs', 'contact_email' => 'ops@cng.test'], owner());
    $vault->save(Provider::Shopify, Mode::Sandbox, ['shop_domain' => 'https://billy-isaac.myshopify.com/', 'client_id' => 'cid', 'client_secret' => 'csec'], owner());
    $vault->save(Provider::Twilio, Mode::Sandbox, ['account_sid' => 'AC1', 'auth_token' => 'tok', 'verify_service_sid' => 'VA1'], owner());

    foreach ([Provider::Avalara, Provider::Lulu, Provider::Shopify, Provider::Twilio] as $provider) {
        expect($vault->test($provider, Mode::Sandbox, owner())->passed)->toBeTrue($provider->value);
    }

    Http::assertSent(fn ($r) => str_contains($r->url(), 'admin/oauth/access_token') && $r['grant_type'] === 'client_credentials');
});

it('lets support staff see integrations health but not change keys', function () {
    $this->actingAs(staff('support'));

    $this->get('/admin/integrations')->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    saveNmi()->assertForbidden();
});
