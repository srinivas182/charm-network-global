<?php

use App\Domain\Commissions\Wallet;
use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Members\Member;
use App\Domain\Payouts\AutoPayoutSettings;
use App\Domain\Payouts\Paymenture\PaymentureClient;
use App\Domain\Payouts\PaymentureProvider;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutAccount;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\PayoutService;
use App\Domain\Payouts\PayoutStatusSync;
use App\Notifications\PayoutUpdate;
use App\Support\Clock\PlatformClock;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

const PM_SECRET = 'pm-secret-value-123';

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function setUpPaymenture(string $sso = 'no'): void
{
    app(IntegrationVault::class)->save(Provider::Paymenture, Mode::Sandbox, [
        'api_base_url' => 'https://sandbox-api.tygapay.com', 'api_key' => 'pm-key', 'api_secret' => PM_SECRET, 'sso_enabled' => $sso,
    ], owner());
    app(PayoutProviders::class)->choose('paymenture', 'Using Paymenture', owner());
}

/** A member with a released balance ($133.33), an approved W-9 and ID check, and a Paymenture account linked. */
function paymentureMember(): Member
{
    [$upline] = sponsorLine(2);
    TaxForm::create(['member_id' => $upline->id, 'form' => 'w9', 'status' => 'approved', 'legal_name' => 'Jane Q Payee', 'tin_type' => 'ssn', 'tin' => '223456789', 'tin_last4' => '6789',
        'country' => 'US', 'address' => ['line1' => '1 Main St', 'city' => 'Miami', 'region' => 'FL', 'postal_code' => '33101'], 'signed_name' => 'x', 'signed_at' => now()]);
    KycCheck::create(['member_id' => $upline->id, 'document_type' => 'passport', 'front_path' => 'x', 'status' => 'approved']);

    return $upline;
}

/** @param array<string, mixed> $overrides */
function fakePaymenture(array $overrides = []): void
{
    Http::fake($overrides + [
        '*/api-auth/verify*' => Http::response(['tenantId' => 't1', 'tenantName' => 'Charm Network Global']),
        '*/api-auth/client-token' => Http::response(['token' => 'x', 'dashboardUrl' => 'https://app.tygapay.com', 'loginUrl' => 'https://app.tygapay.com/login?token=x']),
        '*/api-users/user?*' => Http::response(['message' => 'User not found', 'status' => 'not_found'], 404),
        '*/api-users/user/exists' => Http::response(['emailExists' => false, 'externalUserIdExists' => false]),
        '*/api-users/user/link' => Http::response(['linkedUser' => ['id' => 'pmu-linked', 'cleanEmail' => 'jane.payee@example.com', 'externalUserId' => 'CNG-1']]),
        '*/api-users/user' => Http::response(['userId' => 'pmu-1', 'tenantId' => 't1', 'email' => 'jane.payee@example.com', 'externalUserId' => 'CNG-1']),
        '*/api-transactions/payout' => Http::response(['transactionId' => 'txn-1', 'externalTransactionId' => 'cng-payout-1', 'status' => 'processing']),
        '*/api-transactions/payout/*/confirm' => Http::response(['transactionId' => 'txn-1', 'status' => 'processing', 'externalTransactionId' => 'cng-payout-1']),
        '*/api-transactions/payout/*' => function (HttpRequest $r) {
            $payout = Payout::query()->first();

            return Http::response(['id' => 'txn-1', 'type' => 'payout', 'status' => 'completed', 'amount' => 133.33, 'amountTotal' => 133.33, 'currency' => 'USD',
                'externalTransactionId' => 'cng-payout-'.($payout->id ?? 0), 'userId' => 'pmu-1', 'email' => 'jane.payee@example.com', 'createdDate' => 'x', 'createdBy' => 'cng-platform']);
        },
    ]);
}

/** Recomputes the x-api-hash the way Paymenture checks it: path (without /api-<service>) + query + qs(body). */
function paymentureSignatureIsValid(HttpRequest $r): bool
{
    $url = parse_url($r->url());
    $path = (string) preg_replace('#^/api-[a-z0-9-]+#', '', (string) ($url['path'] ?? ''));
    $body = $r->method() === 'GET' ? [] : (array) json_decode($r->body(), true);

    return $r->hasHeader('x-api-key', 'pm-key')
        && $r->header('x-api-hash')[0] === hash_hmac('sha256', $path.($url['query'] ?? '').PaymentureClient::qs($body), PM_SECRET);
}

function approveTodaysBatch(): void
{
    test()->travel(14)->days();
    app(PayoutService::class)->approve(app(PayoutService::class)->draft()['batch'], 'WIRE-PM', owner());
}

it('signs requests exactly as the Paymenture documentation shows', function () {
    // The documented example: path /orders + body as an unencoded query string.
    $body = ['timestamp' => 1527380000000, 'amount' => 100, 'reference' => 'FUND01'];
    expect(PaymentureClient::sign('your-api-secret', '/orders', '', $body))
        ->toBe(hash_hmac('sha256', '/orderstimestamp=1527380000000&amount=100&reference=FUND01', 'your-api-secret'))
        ->and(PaymentureClient::qs(['timestamp' => 1, 'customer' => ['id' => 'usr_123'], 'notify' => false, 'tags' => ['a', 'b']]))
        ->toBe('timestamp=1&customer.id=usr_123&notify=false&tags[0]=a&tags[1]=b')
        ->and(PaymentureClient::amount(13333))->toBe('133.33')
        ->and(PaymentureClient::amount(5))->toBe('0.05');
});

it('tests the connection with a signed call and shows CNG\'s tenant name', function () {
    fakePaymenture();
    setUpPaymenture();

    $result = app(PaymentureProvider::class)->test(app(IntegrationVault::class)->config(Provider::Paymenture));

    expect($result->passed)->toBeTrue()->and($result->message)->toContain('Charm Network Global');
    Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://sandbox-api.tygapay.com/api-auth/verify?timestamp=') && paymentureSignatureIsValid($r));
});

it('accepts only Paymenture\'s own API addresses', function () {
    $save = fn (string $url) => app(IntegrationVault::class)->save(Provider::Paymenture, Mode::Sandbox, ['api_base_url' => $url, 'api_key' => 'k', 'api_secret' => 's'], owner());

    foreach (['https://evil.example.com', 'http://api.tygabank.com', 'https://10.0.0.5'] as $bad) {
        expect(fn () => $save($bad))->toThrow(ValidationException::class);
    }

    expect($save('https://api.tygabank.com'))->toContain('api_base_url');
});

it('creates the member in Paymenture when they link their account, with our member id', function () {
    fakePaymenture();
    setUpPaymenture();
    $member = paymentureMember();

    app(PayoutService::class)->linkAccount($member, 'Jane.Payee@example.com', $member->user);

    expect(PayoutAccount::query()->where('member_id', $member->id)->value('provider_token'))->toBe('pmu-1');
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api-users/user') && paymentureSignatureIsValid($r)
        && $r['externalUserId'] === 'CNG-'.$member->id && $r['email'] === 'jane.payee@example.com' && $r['firstName'] === 'Jane' && $r['lastName'] === 'Q Payee'
        && $r['customerAddress'] === ['addressLine1' => '1 Main St', 'city' => 'Miami', 'subdivision' => 'FL', 'postalCode' => '33101', 'country' => 'US']);
});

it('links a member who already has a Paymenture account instead of creating a second one', function () {
    fakePaymenture(['*/api-users/user/exists' => Http::response(['emailExists' => true, 'externalUserIdExists' => false])]);
    setUpPaymenture();
    $member = paymentureMember();

    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);

    expect(PayoutAccount::query()->where('member_id', $member->id)->value('provider_token'))->toBe('pmu-linked');
    Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api-users/user'));
});

it('pays an approved payout into the member\'s Paymenture e-wallet for the exact amount, settled by a checked webhook', function () {
    fakePaymenture();
    setUpPaymenture();
    $member = paymentureMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);

    approveTodaysBatch();

    $payout = Payout::query()->where('member_id', $member->id)->firstOrFail();
    expect($payout->status)->toBe(Payout::SENT)->and($payout->provider_ref)->toBe('txn-1');
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api-transactions/payout') && paymentureSignatureIsValid($r)
        && $r['amount'] === '133.33' && $r['currency'] === 'USD' && $r['userId'] === 'pmu-1' && $r['externalTransactionId'] === 'cng-payout-'.$payout->id
        && $r['processImmediately'] === true && $r['email'] === 'jane.payee@example.com' && $r['webhookUrl'] === route('webhooks.payouts', ['provider' => 'paymenture']));

    // The webhook body is never trusted: the status comes from our own signed lookup.
    $this->postJson('/webhooks/payouts/paymenture', ['type' => 'payout', 'transactionId' => 'txn-1', 'externalTransactionId' => 'cng-payout-'.$payout->id, 'status' => 'success', 'amount' => 999999])
        ->assertOk();

    expect($payout->fresh()->status)->toBe(Payout::PAID)
        ->and(app(Wallet::class)->paidOut($member)->cents)->toBe(13333);
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET' && str_contains($r->url(), '/api-transactions/payout/txn-1?timestamp=') && paymentureSignatureIsValid($r));
    Notification::assertSentTo($member->user, PayoutUpdate::class, fn (PayoutUpdate $n) => $n->status === 'paid' && $n->cents === 13333);
});

it('ignores a forged webhook: Paymenture\'s own answer decides', function () {
    fakePaymenture(['*/api-transactions/payout/*' => Http::response(['id' => 'txn-1', 'status' => 'processing', 'externalTransactionId' => 'cng-payout-1'])]);
    setUpPaymenture();
    $member = paymentureMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);
    approveTodaysBatch();
    $payout = Payout::query()->where('member_id', $member->id)->firstOrFail();

    $this->postJson('/webhooks/payouts/paymenture', ['transactionId' => 'txn-1', 'externalTransactionId' => 'cng-payout-'.$payout->id, 'status' => 'success'])->assertOk();
    $this->postJson('/webhooks/payouts/paymenture', ['transactionId' => 'txn-1', 'externalTransactionId' => 'someone-else-7', 'status' => 'success'])->assertOk();
    $this->postJson('/webhooks/payouts/paymenture', ['status' => 'success'])->assertStatus(400);

    expect($payout->fresh()->status)->toBe(Payout::SENT);
});

it('settles from the hourly check when a webhook is missed', function () {
    fakePaymenture();
    setUpPaymenture();
    $member = paymentureMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);
    approveTodaysBatch();

    expect(app(PayoutStatusSync::class)->run())->toBe(1)
        ->and(Payout::query()->where('member_id', $member->id)->value('status'))->toBe(Payout::PAID);
});

it('confirms a payout Paymenture leaves pending', function () {
    fakePaymenture(['*/api-transactions/payout' => Http::response(['transactionId' => 'txn-1', 'externalTransactionId' => 'x', 'status' => 'pending'])]);
    setUpPaymenture();
    $member = paymentureMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);
    approveTodaysBatch();

    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api-transactions/payout/txn-1/confirm') && $r['createdBy'] === 'cng-platform' && paymentureSignatureIsValid($r));
    expect(Payout::query()->where('member_id', $member->id)->value('status'))->toBe(Payout::SENT);
});

it('returns the money to the wallet when Paymenture refuses a first attempt', function () {
    fakePaymenture(['*/api-transactions/payout' => Http::response(['message' => 'User not linked', 'status' => 'user_not_linked'], 400)]);
    setUpPaymenture();
    $member = paymentureMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);
    approveTodaysBatch();

    $payout = Payout::query()->where('member_id', $member->id)->firstOrFail();
    expect($payout->status)->toBe(Payout::FAILED)
        ->and($payout->failure)->toContain('user_not_linked')
        ->and(app(Wallet::class)->balances($member)['available']->cents)->toBe(13333);
});

it('never returns money on a guess when Paymenture says the payout already exists', function () {
    fakePaymenture(['*/api-transactions/payout' => Http::response(['message' => 'Duplicate externalTransactionId', 'status' => 'duplicate'], 409)]);
    setUpPaymenture();
    $member = paymentureMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);
    approveTodaysBatch();

    $payout = Payout::query()->where('member_id', $member->id)->firstOrFail();
    expect($payout->status)->toBe(Payout::SENT)
        ->and($payout->failure)->toStartWith('Check in Paymenture')
        ->and(app(Wallet::class)->balances($member)['available']->cents)->toBe(0);
});

it('opens the member\'s Paymenture wallet without a password once SSO is switched on', function () {
    fakePaymenture();
    setUpPaymenture(sso: 'yes');
    $member = paymentureMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);

    $this->actingAs($member->user)->get('/wallet')->assertInertia(fn (Assert $p) => $p->where('payout.walletSignIn', true));
    $this->get('/wallet/paymenture')->assertRedirect('https://app.tygapay.com/login?token=x');
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api-auth/client-token') && $r['userId'] === 'pmu-1' && $r['externalUserId'] === 'CNG-'.$member->id);
});

it('sends Paymenture payouts automatically on the payout day once its API is connected', function () {
    fakePaymenture();
    setUpPaymenture();
    $member = paymentureMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);
    $owner = owner();
    $this->actingAs($owner)->post('/admin/payouts/fund', ['amount_cents' => 50000, 'reference' => 'PM-FUND-1', 'code' => smsCodeFor($owner)]);
    $this->travel(14)->days();
    $this->travelTo(app(AutoPayoutSettings::class)->nextRunOn(app(PlatformClock::class)->today())->setTime(10, 0));

    $this->artisan('cng:daily')->assertSuccessful();

    expect(Payout::query()->where('member_id', $member->id)->value('status'))->toBe(Payout::SENT);
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api-transactions/payout'));
});

it('uses Paymenture\'s production webhook IP and payout processing setting confirmed with CNG')->todo();
