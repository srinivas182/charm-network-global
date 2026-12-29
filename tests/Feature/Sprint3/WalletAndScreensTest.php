<?php

use App\Domain\Commerce\AnnualFees;
use App\Domain\Commerce\FeeSchedule;
use App\Domain\Commissions\CommissionEngine;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\Wallet;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('holds each credit for exactly 13 days, then makes it withdrawable', function () {
    [$sponsor, $buyer] = sponsorLine(2);
    $wallet = app(Wallet::class);

    expect($wallet->balances($sponsor)['held']->cents)->toBe(13333)
        ->and($wallet->balances($sponsor)['available']->cents)->toBe(0);

    $this->travel(13)->days();
    $this->travel(1)->minutes();
    expect($wallet->balances($sponsor)['available']->cents)->toBe(13333)
        ->and($wallet->balances($sponsor)['held']->cents)->toBe(0);
});

it('takes annual-fee instalments from available commissions first, then the card', function () {
    [$sponsor, $buyer] = sponsorLine(2);
    $this->travel(14)->days();

    $fee = FeeSchedule::create(['member_id' => $sponsor->id, 'kind' => 'instalment', 'sequence' => 1, 'due_on' => now()->toDateString(), 'amount_cents' => 5555]);
    expect(app(AnnualFees::class)->collect($fee->load('member.user')))->toBeTrue();

    expect($fee->fresh()->paid_via)->toBe('commissions')
        ->and(app(Wallet::class)->balances($sponsor)['available']->cents)->toBe(13333 - 5555)
        ->and(CommissionEntry::query()->where(['member_id' => $sponsor->id, 'kind' => 'fee'])->value('net_cents'))->toBe(-5555);
});

it('goes negative when released commissions are reversed', function () {
    [$upline, $buyer] = sponsorLine(2);
    wearOrder($upline, '650.00');
    $order = wearOrder($buyer, '650.00');
    $this->travel(14)->days();
    $before = app(Wallet::class)->balances($upline)['available']->cents;

    app(CommissionEngine::class)->reverse('shopify_order', $order->id, 'Chargeback');

    expect(app(Wallet::class)->balances($upline)['available']->cents)->toBe($before - 6000);
});

it('shows the member wallet, history with explanations, and the dashboard money cards', function () {
    [$sponsor, $buyer] = sponsorLine(2);
    $this->actingAs($sponsor->user);

    $this->get('/wallet')->assertOk()->assertInertia(fn (Assert $p) => $p->component('wallet')->where('held', 13333)->has('calendar.days', 14)->where('calendar.totalCents', 13333)->where('deflation.bracket', 1));
    $this->get('/commissions')->assertOk()->assertInertia(fn (Assert $p) => $p->component('commissions')
        ->has('entries.data', 1)->where('entries.data.0.rule', 'Books · Level 1 · $133.33')->where('entries.data.0.held', true)->where('totals.level1Cents', 13333));
    $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->where('money.heldCents', 13333)->has('money.recent', 1));
});

it('shows the admin overview and the ledger with filters and CSV export to staff who may see them', function () {
    [$sponsor, $buyer] = sponsorLine(2);
    $this->actingAs(staff('finance'));

    $this->get('/admin')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/overview')->where('commissions.heldCents', 13333));
    $this->get("/admin/ledger?member={$sponsor->id}&kind=books")->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/ledger')->where('totals.netCents', 13333));

    $csv = $this->get('/admin/ledger/export?kind=books')->assertOk()->streamedContent();
    expect($csv)->toContain('rule_code')->toContain('133.33')->toContain('Books · Level 1');

    $this->actingAs(staff('compliance'))->get('/admin/ledger')->assertForbidden();
});
