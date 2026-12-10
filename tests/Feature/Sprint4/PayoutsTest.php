<?php

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\Wallet;
use App\Domain\Compliance\Compliance;
use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Members\Member;
use App\Domain\Payouts\PaymentureProvider;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutBatch;
use App\Domain\Payouts\PayoutService;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

/** Approves a W-9 and an ID check and links a payout account, as the member and compliance would. */
function clearForPayout(Member $member, string $account = 'member@example.com'): void
{
    $member->loadMissing('user');
    app(PayoutService::class)->linkAccount($member, $account, $member->user);
    $form = TaxForm::create(['member_id' => $member->id, 'form' => 'w9', 'status' => TaxForm::APPROVED, 'legal_name' => 'X', 'tin_type' => 'ssn', 'tin' => '123456789', 'tin_last4' => '6789', 'country' => 'US', 'address' => [], 'signed_name' => 'X', 'signed_at' => now()]);
    KycCheck::create(['member_id' => $member->id, 'document_type' => 'passport', 'front_path' => 'kyc/x.bin', 'status' => 'approved']);
    expect($form->exists)->toBeTrue();
}

it('blocks payouts until the account, the tax form and the ID check are in place, and says why', function () {
    [$upline] = sponsorLine(2);
    $this->travel(14)->days();
    $payouts = app(PayoutService::class);

    expect($payouts->blockers($upline))->toBe(['No payout account linked', 'W-9 / W-8BEN not approved', 'ID check (KYC) not approved']);

    $draft = $payouts->draft();
    expect($draft['batch']?->count ?? 0)->toBe(0)
        ->and(collect($draft['blocked'])->firstWhere('memberId', $upline->id)['reasons'])->toHaveCount(3);

    setPlanRules(['kyc_required_for_payout' => false]);
    expect($payouts->blockers($upline))->toBe(['No payout account linked', 'W-9 / W-8BEN not approved']);
});

it('prepares a batch of released balances, approves it with a funding reference and SMS, and reconciles', function () {
    [$upline, $member] = sponsorLine(2);
    clearForPayout($upline);
    clearForPayout($member, 'fail-this-one@example.com');
    $this->travel(14)->days();
    $wallet = app(Wallet::class);
    $owed = $wallet->balances($upline)['available']->cents;
    expect($owed)->toBe(13333);

    $owner = owner();
    $this->actingAs($owner)->post('/admin/payouts/prepare')->assertSessionHasNoErrors();
    $batch = PayoutBatch::query()->where('status', PayoutBatch::DRAFT)->firstOrFail();
    expect($batch->count)->toBe(1)->and($batch->total_cents)->toBe(13333);

    $this->get('/admin/payouts')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/payouts')->where('draft.items.0.memberId', $upline->id)->where('sender', 'test'));

    $this->actingAs($upline->user)->get('/wallet')->assertInertia(fn (Assert $p) => $p->has('payout.history', 0));
    $this->actingAs($owner);
    $this->post("/admin/payouts/{$batch->id}/approve", ['funding_reference' => 'WIRE-42', 'code' => '000000'])->assertSessionHasErrors('code');
    $this->post("/admin/payouts/{$batch->id}/approve", ['funding_reference' => 'WIRE-42', 'code' => smsCodeFor($owner)])->assertSessionHasNoErrors();

    $batch->refresh();
    expect($batch->status)->toBe(PayoutBatch::COMPLETED)
        ->and($batch->funding_reference)->toBe('WIRE-42')
        ->and(Payout::query()->where('member_id', $upline->id)->value('status'))->toBe(Payout::PAID)
        ->and($wallet->balances($upline)['available']->cents)->toBe(0)
        ->and($wallet->paidOut($upline)->cents)->toBe(13333)
        ->and(CommissionEntry::query()->where(['member_id' => $upline->id, 'kind' => CommissionEntry::PAYOUT])->value('net_cents'))->toBe(-13333);

    $this->actingAs($upline->user)->get('/wallet')->assertInertia(fn (Assert $p) => $p->where('payout.history.0.status', 'paid')->where('paidOut', 13333));

    // A second draft pays nobody twice.
    expect(app(PayoutService::class)->draft()['batch']?->count ?? 0)->toBe(0);
});

it('returns the money to the wallet when a payout fails', function () {
    [$upline] = sponsorLine(2);
    clearForPayout($upline, 'fail@example.com');
    $this->travel(14)->days();
    $payouts = app(PayoutService::class);
    $batch = $payouts->draft()['batch'];
    $payouts->approve($batch, 'WIRE-1', owner());

    $payout = Payout::query()->where('member_id', $upline->id)->firstOrFail();
    expect($payout->status)->toBe(Payout::FAILED)
        ->and($payout->failure)->toContain('account not found')
        ->and(app(Wallet::class)->balances($upline)['available']->cents)->toBe(13333)
        ->and(CommissionEntry::query()->where(['member_id' => $upline->id, 'kind' => CommissionEntry::PAYOUT_RETURN])->value('net_cents'))->toBe(13333);
});

it('lets a member link their payout account only with an SMS code, and shows the checklist on the wallet', function () {
    $member = activeMember();
    $this->actingAs($member->user);

    $this->post('/wallet/payout-account', ['account_ref' => 'me@example.com', 'code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/wallet/payout-account', ['account_ref' => 'me@example.com', 'code' => smsCodeFor($member->user)])->assertSessionHasNoErrors();
    $this->post('/wallet/payout-account', ['account_ref' => 'new@example.com', 'code' => smsCodeFor($member->user)])->assertSessionHasNoErrors();

    expect(app(PayoutService::class)->account($member)?->account_ref)->toBe('new@example.com')
        ->and(DB::table('payout_accounts')->where('member_id', $member->id)->whereNotNull('replaced_at')->count())->toBe(1);

    $this->get('/wallet')->assertInertia(fn (Assert $p) => $p->component('wallet')
        ->where('payout.provider', 'paymenture')
        ->where('payout.blockers', ['W-9 / W-8BEN not approved', 'ID check (KYC) not approved'])
        ->where('frozen', false));
});

it('never reports a Paymenture payout as sent before its API is connected', function () {
    Http::fake();
    $this->actingAs(owner())->put('/admin/integrations/paymenture/sandbox', ['values' => [
        'api_base_url' => 'https://sandbox.paymenture.example', 'client_id' => 'id', 'client_secret' => 'my-secret-value-1', 'program_id' => 'p', 'webhook_secret' => 'w', 'portal_url' => 'https://members.example',
    ]])->assertSessionHasNoErrors();

    $provider = app(PaymentureProvider::class);
    $result = $provider->test(app(IntegrationVault::class)->config(Provider::Paymenture));
    expect($result->passed)->toBeFalse()->and($result->message)->toContain('API')->and($provider->isReady())->toBeFalse();
    Http::assertNothingSent();
});
