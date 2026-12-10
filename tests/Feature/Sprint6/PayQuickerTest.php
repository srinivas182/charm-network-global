<?php

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\Wallet;
use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Members\Member;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutAccount;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\PayoutService;
use App\Domain\Payouts\PayoutStatusSync;
use App\Domain\Payouts\PayQuickerProvider;
use App\Notifications\PayoutUpdate;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

const PQ_FUNDING = 'acct-3908ab5a-6ce1-474d-8b80-a63a7b147860';
const PQ_USER = 'user-11111111-2222-3333-4444-555555555555';
const PQ_PAYMENT = 'pmnt-37be18b6-301a-4a37-8723-ddf645abcdb7';

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function setUpPayQuicker(): void
{
    app(IntegrationVault::class)->save(Provider::PayQuicker, Mode::Sandbox, [
        'api_base_url' => 'https://api.sandbox.payquicker.io/api/v2', 'client_id' => 'cng-client', 'client_secret' => 'cng-secret-value',
        'funding_account_token' => PQ_FUNDING, 'api_version' => '2026.02.01', 'portal_url' => 'https://members.payquicker.io',
    ], owner());
    app(PayoutProviders::class)->choose('payquicker', 'Using PayQuicker', owner());
}

/** A member with a released balance, an approved W-9 and ID check, and a PayQuicker account linked. */
function payableMember(): Member
{
    [$upline] = sponsorLine(2);
    TaxForm::create(['member_id' => $upline->id, 'form' => 'w9', 'status' => 'approved', 'legal_name' => 'Jane Q Payee', 'tin_type' => 'ssn', 'tin' => '123456789', 'tin_last4' => '6789',
        'country' => 'US', 'address' => ['line1' => '1 Main St', 'city' => 'Miami', 'region' => 'FL', 'postal_code' => '33101'], 'signed_name' => 'x', 'signed_at' => now()]);
    KycCheck::create(['member_id' => $upline->id, 'document_type' => 'passport', 'front_path' => 'x', 'status' => 'approved']);

    return $upline;
}

function fakePayQuicker(string $paymentStatus = 'ACCEPTED', int $paymentHttp = 200): void
{
    Http::fake([
        '*/auth/connect/token' => Http::response(['access_token' => 'tok-123', 'expires_in' => 3600]),
        '*/users' => Http::response(['token' => PQ_USER], 201),
        '*/payments' => Http::response(['token' => PQ_PAYMENT, 'status' => $paymentStatus, 'errors' => [['description' => 'Destination not found']]], $paymentHttp),
        '*/payments/*' => Http::response(['token' => PQ_PAYMENT, 'status' => 'COMPLETED']),
        '*/accounts/*/balances' => Http::response(['data' => []]),
    ]);
}

it('tests the connection by signing in and finding the funding account', function () {
    fakePayQuicker();
    setUpPayQuicker();
    $config = app(IntegrationVault::class)->config(Provider::PayQuicker);

    $result = app(PayQuickerProvider::class)->test($config);
    expect($result->passed)->toBeTrue()->and(app(PayQuickerProvider::class)->isReady())->toBeTrue();

    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/v2/auth/connect/token')
        && $r->hasHeader('Authorization', 'Basic '.base64_encode('cng-client:cng-secret-value')) && $r['grant_type'] === 'client_credentials');
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/accounts/'.PQ_FUNDING.'/balances')
        && $r->hasHeader('Authorization', 'Bearer tok-123') && $r->hasHeader('X-MyPayQuicker-Version', '2026.02.01'));
});

it('sets a member up as a PayQuicker payee when they link their account', function () {
    fakePayQuicker();
    setUpPayQuicker();
    $member = payableMember();

    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);

    $account = PayoutAccount::query()->where('member_id', $member->id)->firstOrFail();
    expect($account->provider_token)->toBe(PQ_USER);
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/users') && $r['programUserId'] === 'CNG-'.$member->id
        && $r['email'] === 'jane.payee@example.com' && $r['firstName'] === 'Jane' && $r['lastName'] === 'Q Payee' && $r['postalCode'] === '33101');
});

it('sends an approved payout as one PayQuicker payment for the exact amount, then settles it from the hourly status check', function () {
    fakePayQuicker();
    setUpPayQuicker();
    $member = payableMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);
    $this->travel(14)->days();

    $batch = app(PayoutService::class)->draft()['batch'];
    app(PayoutService::class)->approve($batch, 'WIRE-7', owner());

    $payout = Payout::query()->where('member_id', $member->id)->firstOrFail();
    expect($payout->status)->toBe(Payout::SENT)->and($payout->provider_ref)->toBe(PQ_PAYMENT);
    Http::assertSent(function (HttpRequest $r) use ($payout) {
        if (! str_ends_with($r->url(), '/payments') || $r->method() !== 'POST') {
            return false;
        }

        return str_contains($r->body(), '"amount":133.33') && $r['destinationToken'] === PQ_USER && $r['sourceToken'] === PQ_FUNDING
            && $r['clientPaymentId'] === 'cng-payout-'.$payout->id && $r['autoAcceptQuote'] === true && $r['currency'] === 'USD';
    });

    expect(app(PayoutStatusSync::class)->run())->toBe(1)
        ->and($payout->fresh()->status)->toBe(Payout::PAID)
        ->and(app(Wallet::class)->paidOut($member)->cents)->toBe(13333);
    Notification::assertSentTo($member->user, PayoutUpdate::class, fn (PayoutUpdate $n) => $n->status === 'paid' && $n->cents === 13333);
});

it('returns the money to the wallet when PayQuicker refuses a first attempt', function () {
    fakePayQuicker(paymentStatus: '', paymentHttp: 422);
    setUpPayQuicker();
    $member = payableMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);
    $this->travel(14)->days();

    app(PayoutService::class)->approve(app(PayoutService::class)->draft()['batch'], 'WIRE-8', owner());

    $payout = Payout::query()->where('member_id', $member->id)->firstOrFail();
    expect($payout->status)->toBe(Payout::FAILED)
        ->and($payout->failure)->toContain('Destination not found')
        ->and(app(Wallet::class)->balances($member)['available']->cents)->toBe(13333);
    Notification::assertSentTo($member->user, PayoutUpdate::class, fn (PayoutUpdate $n) => $n->status === 'failed');
});

it('never returns money on a guess when a retry is refused: leaves it for finance to check', function () {
    fakePayQuicker(paymentStatus: '', paymentHttp: 409);
    setUpPayQuicker();
    $member = payableMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);
    $account = PayoutAccount::query()->where('member_id', $member->id)->firstOrFail();
    $payout = new Payout(['amount_cents' => 5000]);
    $payout->forceFill(['id' => 999, 'attempts' => 2]);

    $result = app(PayQuickerProvider::class)->send($payout, $account);

    expect($result->status)->toBe('sent')->and($result->message)->toContain('Check in PayQuicker');
    expect(CommissionEntry::query()->where('kind', CommissionEntry::PAYOUT_RETURN)->count())->toBe(0);
});

it('keeps PayQuicker off until a funding account token is saved', function () {
    Http::fake();
    app(IntegrationVault::class)->save(Provider::PayQuicker, Mode::Sandbox, ['api_base_url' => 'https://api.sandbox.payquicker.io/api/v2', 'client_id' => 'x', 'client_secret' => 'y', 'funding_account_token' => 'not-a-token'], owner());

    expect(app(PayQuickerProvider::class)->isReady())->toBeFalse()
        ->and(app(PayQuickerProvider::class)->test(app(IntegrationVault::class)->config(Provider::PayQuicker))->message)->toContain('acct-');
    Http::assertNothingSent();
});

it('lets finance resolve a payout to check, with a reason and an SMS code', function () {
    fakePayQuicker(paymentStatus: '', paymentHttp: 409);
    setUpPayQuicker();
    $member = payableMember();
    app(PayoutService::class)->linkAccount($member, 'jane.payee@example.com', $member->user);
    $this->travel(14)->days();
    $batch = app(PayoutService::class)->draft()['batch'];
    app(PayoutService::class)->approve($batch, 'WIRE-9', owner());
    $payout = Payout::query()->where('member_id', $member->id)->firstOrFail();
    $payout->forceFill(['status' => Payout::SENT, 'failure' => 'Check in PayQuicker (payment cng-payout-'.$payout->id.')'])->save();

    $owner = owner();
    $this->actingAs($owner)->get('/admin/payouts')->assertInertia(fn ($p) => $p->where('needsCheck.0.id', $payout->id));
    $this->post("/admin/payouts/payout/{$payout->id}/resolve", ['outcome' => 'failed', 'reason' => 'Not in the portal', 'code' => smsCodeFor($owner)])->assertSessionHasNoErrors();

    expect($payout->fresh()->status)->toBe(Payout::FAILED)
        ->and(DB::table('audit_logs')->where('action', 'payouts.resolved')->exists())->toBeTrue();
});
