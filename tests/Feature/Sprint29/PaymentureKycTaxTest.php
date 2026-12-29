<?php

use App\Domain\Compliance\KycCheck;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Members\Member;
use App\Domain\Payouts\Paymenture\PaymentureCompliance;
use App\Domain\Payouts\Paymenture\PaymentureKyc;
use App\Domain\Payouts\Paymenture\PaymentureReconciliation;
use App\Domain\Payouts\Paymenture\RefreshPaymentureKyc;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutAccount;
use App\Domain\Payouts\PayoutBatch;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\PayoutService;
use App\Notifications\ComplianceReviewed;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 29c · Identity checks and tax forms through Paymenture (answers received 29 Dec 2026).
 */

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function pm29Connect(): void
{
    app(IntegrationVault::class)->save(Provider::Paymenture, Mode::Sandbox, [
        'api_base_url' => 'https://sandbox-api.tygapay.com', 'api_key' => 'pm-key', 'api_secret' => 'pm-secret-29c', 'sso_enabled' => 'no',
    ], owner());
    app(PayoutProviders::class)->choose('paymenture', 'Using Paymenture', owner());
}

function pm29Member(string $country = 'US', bool $linked = true): Member
{
    [$member] = sponsorLine(2);
    $member->forceFill(['country' => $country])->save();
    if ($linked) {
        PayoutAccount::create(['member_id' => $member->id, 'provider' => 'paymenture', 'account_ref' => $member->user->email, 'provider_token' => 'pmu-29', 'confirmed_at' => now()]);
    }

    return $member;
}

function pm29Fake(string $kycStatus = 'pending'): void
{
    $GLOBALS['pm29_status'] = $kycStatus;
    Http::fake([
        '*/api-users/user/pmu-29/kyc/session' => Http::response(['url' => 'https://verify.tygapay.com/session/abc']),
        '*/api-users/user/pmu-29?*' => fn () => Http::response(['id' => 'pmu-29', 'kycStatus' => $GLOBALS['pm29_status']]),
        '*/api-reporting/transactions/tenant*' => Http::response(['transactions' => []]),
    ]);
}

it('keeps the platform forms until Paymenture is connected, then hides them and stops collecting ID images and tax numbers', function () {
    $member = pm29Member();

    $this->actingAs($member->user)->get('/kyc-tax')->assertInertia(fn (Assert $p) => $p->where('paymenture', null)->etc());

    pm29Connect();
    $this->get('/kyc-tax')->assertInertia(fn (Assert $p) => $p->where('paymenture.kycStatus', 'not_started')->where('paymenture.us', true)->where('paymenture.accountLinked', true)->etc());
    $this->post('/kyc-tax/tax-form', ['form' => 'w9'])->assertSessionHasErrors('form');
    $this->post('/kyc-tax/kyc', ['document_type' => 'passport'])->assertSessionHasErrors('front');
});

it('sends the member to Paymenture\'s hosted identity check and reads the result back, deleting old platform ID images once verified', function () {
    Storage::fake('local');
    pm29Connect();
    pm29Fake();
    $member = pm29Member();
    Storage::disk('local')->put('kyc/old.bin', 'encrypted image');
    KycCheck::create(['member_id' => $member->id, 'document_type' => 'passport', 'front_path' => 'kyc/old.bin', 'status' => 'submitted']);

    $this->actingAs($member->user)->post('/kyc-tax/verify')->assertRedirect('https://verify.tygapay.com/session/abc');
    expect(PaymentureCompliance::query()->sole()->kyc_status)->toBe('pending');

    // Coming back to D11 asks for the result on the queue (Paymenture has no webhook for this flow).
    Bus::fake([RefreshPaymentureKyc::class]);
    $this->travel(5)->minutes();
    $this->get('/kyc-tax?kyc=returned')->assertInertia(fn (Assert $p) => $p->where('paymenture.checking', true)->etc());
    Bus::assertDispatched(RefreshPaymentureKyc::class);

    $GLOBALS['pm29_status'] = 'verified';
    (new RefreshPaymentureKyc($member->id))->handle(app(PaymentureKyc::class));

    $record = PaymentureCompliance::query()->sole();
    expect($record->kyc_status)->toBe('verified')->and($record->kyc_verified_at)->not->toBeNull()
        ->and(KycCheck::query()->count())->toBe(0)
        ->and(Storage::disk('local')->exists('kyc/old.bin'))->toBeFalse()
        ->and(AuditLog::query()->where('action', 'compliance.kyc_local_deleted')->exists())->toBeTrue();
    Notification::assertSentTo($member->user, ComplianceReviewed::class, fn (ComplianceReviewed $n) => $n->approved);

    $this->post('/kyc-tax/verify')->assertSessionHasErrors('kyc'); // already verified
});

it('asks the member to link their Paymenture account before starting the check', function () {
    pm29Connect();
    pm29Fake();
    $member = pm29Member(linked: false);

    $this->actingAs($member->user)->post('/kyc-tax/verify')->assertSessionHasErrors('kyc');
    expect(PaymentureCompliance::query()->value('kyc_status'))->toBe('not_started');
});

it('holds payouts to US members until they confirm their W-9 and Paymenture has verified them; members outside the US need no W-9', function () {
    pm29Connect();
    pm29Fake('verified');
    $us = pm29Member('US');
    $ca = pm29Member('CA');
    $payouts = app(PayoutService::class);

    expect($payouts->blockers($us))->toBe(['W-9 not confirmed in the Paymenture e-wallet', 'ID check with Paymenture not verified'])
        ->and($payouts->blockers($ca))->toContain('ID check with Paymenture not verified')->not->toContain('W-9 not confirmed in the Paymenture e-wallet');

    $this->actingAs($us->user)->post('/kyc-tax/w9', ['signed_name' => 'Jane Payee'])->assertSessionHasErrors('certify');
    $this->post('/kyc-tax/w9', ['signed_name' => 'Jane Payee', 'certify' => true])->assertSessionHasNoErrors();
    PaymentureCompliance::query()->where('member_id', $us->id)->update(['kyc_status' => 'verified']);
    PaymentureCompliance::query()->updateOrCreate(['member_id' => $ca->id], ['kyc_status' => 'verified']);

    expect($payouts->blockers($us))->toBe([])->and($payouts->blockers($ca))->not->toContain('ID check with Paymenture not verified')
        ->and(AuditLog::query()->where('action', 'compliance.paymenture_w9_confirmed')->exists())->toBeTrue();
});

it('reads pending checks back hourly, only those started in the last 30 days', function () {
    pm29Connect();
    Bus::fake([RefreshPaymentureKyc::class]);
    $a = pm29Member();
    $b = pm29Member();
    PaymentureCompliance::query()->create(['member_id' => $a->id, 'kyc_status' => 'pending', 'kyc_started_at' => now()->subDay(), 'kyc_checked_at' => now()->subHours(2)]);
    PaymentureCompliance::query()->create(['member_id' => $b->id, 'kyc_status' => 'pending', 'kyc_started_at' => now()->subDays(40)]);

    $this->artisan('cng:paymenture-kyc-sync')->assertSuccessful();

    Bus::assertDispatchedTimes(RefreshPaymentureKyc::class, 1);
});

it('checks a month of Paymenture payouts against the platform for the 1099 totals', function () {
    pm29Connect();
    $member = pm29Member();
    $batch = PayoutBatch::query()->create(['provider' => 'paymenture', 'status' => 'sent', 'total_cents' => 30000]);
    $account = PayoutAccount::query()->where('member_id', $member->id)->sole();
    $one = Payout::query()->create(['payout_batch_id' => $batch->id, 'member_id' => $member->id, 'payout_account_id' => $account->id, 'amount_cents' => 10000, 'status' => 'paid']);
    $batch2 = PayoutBatch::query()->create(['provider' => 'paymenture', 'status' => 'sent', 'total_cents' => 20000]);
    $two = Payout::query()->create(['payout_batch_id' => $batch2->id, 'member_id' => $member->id, 'payout_account_id' => $account->id, 'amount_cents' => 20000, 'status' => 'paid']);
    Http::fake(['*/api-reporting/transactions/tenant*' => Http::response(['transactions' => [
        ['externalTransactionId' => 'cng-payout-'.$one->id, 'amount' => '100.00', 'status' => 'completed'],
        ['externalTransactionId' => 'cng-payout-'.$two->id, 'amount' => '199.00', 'status' => 'completed'],
        ['externalTransactionId' => 'manual-77', 'amount' => '5.00', 'status' => 'completed'],
    ]])]);

    $result = app(PaymentureReconciliation::class)->run(now()->format('Y-m'));

    expect($result['ours'])->toBe(['count' => 2, 'cents' => 30000])
        ->and($result['theirs'])->toBe(['count' => 3, 'cents' => 30400])
        ->and($result['amountMismatches'])->toBe([['payout' => $two->id, 'oursCents' => 20000, 'theirsCents' => 19900]])
        ->and($result['notInPlatform'])->toBe([['reference' => 'manual-77', 'cents' => 500]])
        ->and($result['missingAtPaymenture'])->toBe([]);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'type=payout') && str_contains($r->url(), 'startDate='));

    $this->actingAs(owner())->get('/admin/tax')->assertInertia(fn (Assert $p) => $p->where('paymenture.reconciliation.month', now()->format('Y-m'))->etc());
});

it('TO BE CONFIRMED by Paymenture: TIN matching, who files and delivers the 1099-NEC, and an identity webhook', function () {})->todo();
