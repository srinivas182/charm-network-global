<?php

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Marketing\Consent;
use App\Domain\Marketing\Consents;
use App\Domain\Marketing\MailchimpClient;
use App\Domain\Marketing\SyncMailchimpMember;
use App\Domain\Support\SupportDesk;
use App\Domain\Support\SupportTicket;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function saveMailchimp(): void
{
    app(IntegrationVault::class)->save(Provider::Mailchimp, Mode::Sandbox, ['api_key' => 'abc123-us21', 'audience_id' => 'aud1', 'webhook_secret' => 'a-long-webhook-secret'], owner());
}

it('records marketing choices with their exact wording, and needs a phone for texts', function () {
    $member = activeMember();
    $user = $member->user;
    $this->actingAs($user);

    $this->post('/security/consent', ['channel' => 'sms_marketing', 'granted' => true])->assertSessionHasNoErrors();
    $this->post('/security/consent', ['channel' => 'email_marketing', 'granted' => true])->assertSessionHasNoErrors();
    $this->post('/security/consent', ['channel' => 'email_marketing', 'granted' => false])->assertSessionHasNoErrors();

    $consents = app(Consents::class);
    $sms = $consents->latest($user, Consent::SMS);
    expect($sms->granted)->toBeTrue()->and($sms->wording)->toBe(Consents::WORDING[Consent::SMS])->and($sms->ip)->toBe('127.0.0.1')
        ->and($consents->allows($user, Consent::EMAIL))->toBeFalse()
        ->and(Consent::query()->where('user_id', $user->id)->count())->toBe(3)
        ->and(DB::table('audit_logs')->where('action', 'consent.revoked')->exists())->toBeTrue()
        ->and(fn () => $sms->update(['granted' => false]))->toThrow(LogicException::class);

    $user->forceFill(['phone_e164' => null])->save();
    $consents->set($user, Consent::SMS, false, 'settings');
    $this->post('/security/consent', ['channel' => 'sms_marketing', 'granted' => true])->assertSessionHasErrors('channel');

    $this->get('/security')->assertInertia(fn (Assert $p) => $p->component('security')->where('consents.sms_marketing.granted', false)->where('hasPhone', false));
});

it('opts a member out of marketing texts the moment they reply STOP, checking Twilio\'s signature', function () {
    config(['services.twilio.auth_token' => 'twilio-token']);
    $member = activeMember();
    app(Consents::class)->set($member->user, Consent::SMS, true, 'settings');
    $params = ['From' => (string) $member->user->phone_e164, 'Body' => ' stop ', 'MessageSid' => 'SM1'];
    $url = url('/webhooks/twilio/sms');
    ksort($params);
    $sig = base64_encode(hash_hmac('sha1', $url.implode('', array_map(fn ($k, $v) => $k.$v, array_keys($params), $params)), 'twilio-token', true));

    $this->post('/webhooks/twilio/sms', $params, ['X-Twilio-Signature' => 'wrong'])->assertStatus(401);
    expect(app(Consents::class)->allows($member->user, Consent::SMS))->toBeTrue();

    $this->post('/webhooks/twilio/sms', $params, ['X-Twilio-Signature' => $sig])->assertOk();
    expect(app(Consents::class)->allows($member->user, Consent::SMS))->toBeFalse()
        ->and(app(Consents::class)->latest($member->user, Consent::SMS)->source)->toBe('sms_reply');
});

it('records the optional marketing boxes ticked at join with the join wording', function () {
    $user = User::factory()->create();
    app(Consents::class)->recordAtJoin($user, true, false, ['ip' => '10.0.0.1']);

    expect(app(Consents::class)->latest($user, Consent::SMS)->wording)->toBe(Consents::JOIN_WORDING[Consent::SMS])
        ->and(app(Consents::class)->latest($user, Consent::EMAIL))->toBeNull();
});

it('syncs only opted-in members to Mailchimp, and takes unsubscribes back from its webhook', function () {
    Http::fake(['*.api.mailchimp.com/*' => Http::response(['id' => 'x'])]);
    saveMailchimp();
    $member = activeMember();
    $user = $member->user;

    (new SyncMailchimpMember($user->id))->handle(app(MailchimpClient::class), app(Consents::class));
    Http::assertNothingSent();

    app(Consents::class)->set($user, Consent::EMAIL, true, 'settings');
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_contains($r->url(), 'us21.api.mailchimp.com/3.0/lists/aud1/members/') && $r['status'] === 'subscribed' && $r['email_address'] === $user->email);

    $token = app(MailchimpClient::class)->webhookToken();
    $this->get("/webhooks/mailchimp/{$token}")->assertOk();
    $this->post('/webhooks/mailchimp/'.str_repeat('0', 40), ['type' => 'unsubscribe', 'data' => ['email' => $user->email]])->assertNotFound();
    $this->post("/webhooks/mailchimp/{$token}", ['type' => 'unsubscribe', 'data' => ['email' => strtoupper($user->email)]])->assertOk();

    expect(app(Consents::class)->allows($user, Consent::EMAIL))->toBeFalse()
        ->and(app(Consents::class)->latest($user, Consent::EMAIL)->source)->toBe('mailchimp');
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && $r['status'] === 'unsubscribed');

    $this->actingAs(owner())->get('/admin/integrations')->assertInertia(fn (Assert $p) => $p
        ->where('providers.10.provider', 'mailchimp')
        ->where('providers.10.webhooks.0.url', route('webhooks.mailchimp', ['token' => $token])));
});

it('opens a support ticket linked to the member\'s own order and mirrors it to Zendesk', function () {
    Http::fake([
        '*.zendesk.com/api/v2/tickets.json' => Http::response(['ticket' => ['id' => 9911]], 201),
        '*.zendesk.com/api/v2/tickets/show_many.json*' => Http::response(['tickets' => [['id' => 9911, 'status' => 'solved']]]),
    ]);
    $member = activeMember();
    $order = DB::table('orders')->where('member_id', $member->id)->value('reference');
    $this->actingAs($member->user);

    $this->post('/support', ['category' => 'orders', 'subject' => 'Book arrived damaged', 'body' => 'The cover was torn.', 'order_reference' => 'CNG-NOT-MINE'])
        ->assertSessionHasErrors('order_reference');
    $this->post('/support', ['category' => 'orders', 'subject' => 'Book arrived damaged', 'body' => 'The cover was torn.', 'order_reference' => $order])
        ->assertSessionHasNoErrors();

    $ticket = SupportTicket::query()->firstOrFail();
    expect($ticket->status)->toBe('received')->and($ticket->zendesk_id)->toBeNull(); // Zendesk not set up yet: nothing lost

    app(IntegrationVault::class)->save(Provider::Zendesk, Mode::Sandbox, ['subdomain' => 'cng', 'email' => 'agent@cng.test', 'api_token' => 'zd-token-value'], owner());
    expect(app(SupportDesk::class)->sync())->toBe(1); // sends the waiting ticket, then copies its status back
    expect($ticket->fresh()->zendesk_id)->toBe(9911);
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/tickets.json') && $r['ticket']['external_id'] === 'cng-ticket-'.$ticket->id
        && $r['ticket']['requester']['email'] === $member->user->email && in_array('cng_orders', $r['ticket']['tags'], true)
        && str_contains($r['ticket']['comment']['body'], $order) && $r->hasHeader('Authorization', 'Basic '.base64_encode('agent@cng.test/token:zd-token-value')));

    expect($ticket->fresh()->status)->toBe('solved');

    $this->get('/support')->assertInertia(fn (Assert $p) => $p->component('support')->where('tickets.0.status', 'solved')->has('faqs'));
});
