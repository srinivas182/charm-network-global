<?php

use App\Domain\Integrations\IntegrationCatalog;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use Illuminate\Support\Facades\Http;

/*
 * Clearer help when a key is pasted into the wrong box (A15), found while CNG set up
 * Twilio and Shopify: an API key (SK…) entered as the Messaging service SID, its secret
 * entered as the Verify service SID, and Shopify's specific refusal reasons.
 */

beforeEach(fn () => installPlatform());

$sid = fn (string $prefix): string => $prefix.str_repeat('a1', 16);

it('refuses Twilio values that are not the right kind of SID, saying which one is needed', function () use ($sid) {
    $this->actingAs(owner());

    $this->put('/admin/integrations/twilio/sandbox', ['values' => [
        'account_sid' => $sid('AC'),
        'auth_token' => 'token',
        'messaging_service_sid' => $sid('SK'),
        'verify_service_sid' => 'I4ilPdiodKUpR9YAU49Z5eMJFKvPTRhm',
    ]])->assertSessionHasErrors([
        'values.messaging_service_sid' => 'A Messaging Service SID starts with MG. A value starting with SK is an API key: put it in the API key box below instead. Leave this box empty if you have no messaging service.',
        'values.verify_service_sid' => 'The Verify service SID starts with VA. Open Verify → Services in the Twilio console and copy the Service SID.',
    ]);

    expect(app(IntegrationVault::class)->configFor(Provider::Twilio, Mode::Sandbox))->toBeNull();
});

it('accepts correct Twilio SIDs, and an empty optional messaging service', function () use ($sid) {
    $this->actingAs(owner());

    $this->put('/admin/integrations/twilio/sandbox', ['values' => [
        'account_sid' => $sid('AC'),
        'auth_token' => 'token',
        'messaging_service_sid' => '',
        'verify_service_sid' => $sid('VA'),
    ]])->assertSessionHasNoErrors();

    expect(app(IntegrationVault::class)->configFor(Provider::Twilio, Mode::Sandbox)?->get('verify_service_sid'))->toBe($sid('VA'));
});

it('refuses a Shopify store address that is not the .myshopify.com one', function () {
    $this->actingAs(owner());

    $this->put('/admin/integrations/shopify/sandbox', ['values' => ['shop_domain' => 'billyisaac.shop', 'client_id' => 'cid', 'client_secret' => 'sec']])
        ->assertSessionHasErrors('values.shop_domain');

    $this->put('/admin/integrations/shopify/sandbox', ['values' => ['shop_domain' => 'https://b9fyjp-wa.myshopify.com/', 'client_id' => 'cid', 'client_secret' => 'sec']])
        ->assertSessionHasNoErrors();
});

it('tells CNG exactly why Shopify refused the keys', function (int $status, array|string $body, string $expected) {
    Http::fake(['b9fyjp-wa.myshopify.com/admin/oauth/access_token' => Http::response($body, $status)]);
    $vault = app(IntegrationVault::class);
    $vault->save(Provider::Shopify, Mode::Sandbox, ['shop_domain' => 'b9fyjp-wa.myshopify.com', 'client_id' => 'cid', 'client_secret' => 'sec'], owner());

    expect($vault->test(Provider::Shopify, Mode::Sandbox, owner())->message)->toContain($expected);
})->with([
    'not installed' => [400, ['error' => 'app_not_installed'], 'not installed on b9fyjp-wa.myshopify.com'],
    'wrong client ID' => [400, ['error' => 'application_cannot_be_found'], 'could not find an app with this client ID'],
    'wrong secret' => [401, ['error' => 'invalid_client'], 'did not accept the client secret'],
    'other organization' => [400, ['error' => 'shop_not_permitted'], 'same Shopify organization'],
    'no such store' => [404, [], 'No Shopify store was found'],
    'anything else' => [500, ['error' => 'server_error'], 'HTTP 500, server_error'],
    'details only in errors' => [400, ['errors' => 'Oauth error invalid_request: app is not available for this shop'], 'Shopify said: “Oauth error invalid_request: app is not available for this shop”'],
    'an HTML page' => [400, '<html><body><h1>Bad request</h1></body></html>', 'Shopify said: “Bad request”'],
]);

it('tells CNG exactly which NMI webhook events to subscribe to and where the keys are', function () {
    $guide = json_encode(IntegrationCatalog::guide(Provider::Nmi), JSON_UNESCAPED_UNICODE);

    expect($guide)
        ->toContain('Options → Settings → Webhooks')
        ->toContain('chargeback.batch.complete')
        ->toContain('transaction.refund.success')
        ->toContain('transaction.void.success')
        ->toContain('check API only');
});
