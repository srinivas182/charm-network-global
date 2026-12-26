<?php

use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use App\Domain\Integrations\IntegrationState;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Members\Member;
use App\Domain\Payouts\AutoPayoutSettings;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutMode;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\PayoutService;
use App\Support\Audit\AuditLog;
use App\Support\Clock\PlatformClock;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 28a · Paymenture test mode: before CNG's keys are entered, payouts and the Paymenture wallet are
 * simulated and clearly labelled; sandbox keys switch to "sandbox"; live keys switch to live.
 */

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

/** A member paid $133.33 by an automatic test payout. */
function paidInTestMode(): Member
{
    [$upline] = sponsorLine(2);
    $upline->loadMissing('user');
    app(PayoutService::class)->linkAccount($upline, 'upline@example.com', $upline->user);
    TaxForm::create(['member_id' => $upline->id, 'form' => 'w9', 'status' => TaxForm::APPROVED, 'legal_name' => 'X', 'tin_type' => 'ssn', 'tin' => '123456789', 'tin_last4' => '6789', 'country' => 'US', 'address' => [], 'signed_name' => 'X', 'signed_at' => now()]);
    KycCheck::create(['member_id' => $upline->id, 'document_type' => 'passport', 'front_path' => 'kyc/x.bin', 'status' => 'approved']);
    test()->travel(14)->days();
    $owner = owner();
    test()->actingAs($owner)->post('/admin/payouts/fund', ['amount_cents' => 20000, 'reference' => 'WIRE-28', 'code' => smsCodeFor($owner)])->assertSessionHasNoErrors();
    test()->travelTo(app(AutoPayoutSettings::class)->nextRunOn(app(PlatformClock::class)->today())->setTime(10, 0));
    test()->artisan('cng:daily')->assertSuccessful();

    return $upline;
}

function connectPaymentureSandbox(): void
{
    app(IntegrationVault::class)->save(Provider::Paymenture, Mode::Sandbox, ['api_base_url' => 'https://sandbox-api.tygapay.com', 'api_key' => 'pm-key', 'api_secret' => 'pm-secret'], owner());
    app(PayoutProviders::class)->choose('paymenture', 'Using Paymenture', owner());
}

it('labels payouts as test mode and opens the simulated Paymenture wallet', function () {
    $member = paidInTestMode();
    expect(Payout::query()->where('member_id', $member->id)->value('provider_ref'))->toStartWith('test-');

    $this->actingAs($member->user)->get('/wallet')->assertInertia(fn (Assert $p) => $p
        ->where('payout.mode', 'test')
        ->where('payout.walletSignIn', true));

    $this->get('/wallet/paymenture')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('paymenture-test-wallet')
        ->where('balance', 13333)
        ->where('history.0.kind', 'payout'));
});

it('lets the member withdraw from the test wallet up to the balance only', function () {
    $member = paidInTestMode();
    $this->actingAs($member->user);

    $this->post('/wallet/paymenture/test-withdraw', ['amount' => '500.00', 'bank_last4' => '1234'])->assertSessionHasErrors('amount');
    $this->post('/wallet/paymenture/test-withdraw', ['amount' => '50', 'bank_last4' => '12'])->assertSessionHasErrors('bank_last4');
    $this->post('/wallet/paymenture/test-withdraw', ['amount' => '$50.00', 'bank_last4' => '1234'])->assertSessionHasNoErrors();

    $this->get('/wallet/paymenture')->assertInertia(fn (Assert $p) => $p->where('balance', 8333)->where('withdrawn', 5000));
    expect(AuditLog::query()->where('action', 'payouts.test_withdrawal')->exists())->toBeTrue();
});

it('switches to sandbox when the Paymenture sandbox keys are saved, and the test wallet closes', function () {
    $member = paidInTestMode();
    connectPaymentureSandbox();

    expect(app(PayoutMode::class)->current())->toBe(PayoutMode::SANDBOX);
    $this->actingAs($member->user)->get('/wallet')->assertInertia(fn (Assert $p) => $p->where('payout.mode', 'sandbox'));
    $this->post('/wallet/paymenture/test-withdraw', ['amount' => '1.00', 'bank_last4' => '1234'])->assertNotFound();
    $this->actingAs(owner())->get('/admin/payouts')->assertInertia(fn (Assert $p) => $p->where('mode', 'sandbox'));
});

it('reports live once the live keys are active', function () {
    connectPaymentureSandbox();
    $vault = app(IntegrationVault::class);
    $vault->save(Provider::Paymenture, Mode::Live, ['api_base_url' => 'https://api.tygabank.com', 'api_key' => 'k', 'api_secret' => 's'], owner());
    IntegrationState::query()->updateOrCreate(['provider' => 'paymenture'], ['active_mode' => 'live']);

    expect(app(PayoutMode::class)->current())->toBe(PayoutMode::LIVE);
});
