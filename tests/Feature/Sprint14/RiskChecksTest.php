<?php

use App\Domain\Commerce\Address;
use App\Domain\Commerce\BooksCheckout;
use App\Domain\Commerce\CardDetails;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Refunds;
use App\Domain\Compliance\TaxForm;
use App\Domain\Members\Member;
use App\Domain\Payouts\PayoutService;
use App\Domain\Risk\RiskCase;
use App\Domain\Risk\RiskDecisions;
use App\Domain\Risk\RiskScanner;
use App\Domain\Risk\RiskSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

/** Puts the same card on file for each member. */
function shareCard(Member ...$members): void
{
    DB::table('payment_methods')->whereIn('member_id', array_map(fn (Member $m) => $m->id, $members))
        ->update(['brand' => 'visa', 'last4' => '4242', 'expiry' => '11/31']);
}

/** Records a sign-in for each member from the same browser. */
function shareDevice(string $hash, Member ...$members): void
{
    foreach ($members as $m) {
        DB::table('known_devices')->insert(['user_id' => $m->user_id, 'device_hash' => $hash, 'ip' => '203.0.113.7',
            'user_agent' => 'Mozilla/5.0 Test', 'last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }
}

function blockers(Member $m): array
{
    return app(PayoutService::class)->blockersFor([$m->id])[$m->id] ?? [];
}

function holdsFor(Member $m): bool
{
    return collect(blockers($m))->contains(fn (string $b) => str_contains($b, 'Held for review'));
}

it('links a card shared down a sponsor line, holds payouts, and clearing releases them', function () {
    [$top, $down] = sponsorLine(2);
    $ledgerBefore = DB::table('commission_entries')->count();
    shareCard($top, $down);

    app(RiskScanner::class)->scanAll();

    $card = RiskCase::query()->where('rule', 'shared_card')->sole();
    expect($card->members()->pluck('members.id')->sort()->values()->all())->toBe([$top->id, $down->id])
        ->and($card->hold)->toBeFalse()
        ->and($card->evidence['card'])->toBe('Visa ending 4242, expires 11/31');

    $self = RiskCase::query()->where('rule', 'self_referral')->sole();
    expect($self->hold)->toBeTrue()->and($self->severity)->toBe(RiskCase::HIGH)
        ->and(holdsFor($down))->toBeTrue()->and(holdsFor($top))->toBeTrue();

    app(RiskDecisions::class)->clear($self, 'Husband and wife, ID checked', owner());

    expect(holdsFor($down))->toBeFalse()
        ->and(DB::table('audit_logs')->where('action', 'risk.case_cleared')->value('reason'))->toBe('Husband and wife, ID checked')
        ->and(DB::table('commission_entries')->count())->toBe($ledgerBefore); // commissions untouched
});

it('opens a case when two accounts give the same tax number, stored only as a hash', function () {
    $a = activeMember();
    $b = activeMember();
    foreach ([$a, $b] as $m) {
        TaxForm::create(['member_id' => $m->id, 'form' => 'w9', 'status' => TaxForm::SUBMITTED, 'legal_name' => 'Name '.$m->id, 'tin_type' => 'ssn',
            'tin' => $m->is($a) ? '123-45-6789' : '123456789', 'tin_last4' => '6789', 'country' => 'US', 'address' => [], 'signed_name' => 'X', 'signed_at' => now()]);
    }

    app(RiskScanner::class)->scanMember($b->id);

    $case = RiskCase::query()->where('rule', 'shared_tax_id')->sole();
    expect($case->hold)->toBeTrue()->and($case->evidence['tax_number'])->toBe('•••6789')
        ->and(json_encode($case->evidence))->not->toContain('123456789')
        ->and(holdsFor($a))->toBeTrue();
});

it('allows a family on one browser up to the setting, then opens a case', function () {
    $a = activeMember();
    $b = activeMember();
    $c = activeMember();
    shareDevice(str_repeat('a', 64), $a, $b);
    app(RiskScanner::class)->scanAll();
    expect(RiskCase::query()->where('rule', 'shared_device')->exists())->toBeFalse();

    shareDevice(str_repeat('a', 64), $c);
    app(RiskScanner::class)->scanMember($c->id);
    $case = RiskCase::query()->where('rule', 'shared_device')->sole();
    expect($case->members()->count())->toBe(3)->and($case->hold)->toBeFalse()->and(holdsFor($a))->toBeFalse();
});

it('finds shared shipping addresses and join bursts in the nightly scan only', function () {
    $members = [activeMember(), activeMember(), activeMember(), activeMember()];
    shareDevice(str_repeat('b', 64), ...array_slice($members, 0, 3));

    app(RiskScanner::class)->scanMember($members[0]->id);
    expect(RiskCase::query()->whereIn('rule', ['shared_address', 'join_burst'])->exists())->toBeFalse();

    app(RiskScanner::class)->scanAll();
    expect(RiskCase::query()->where('rule', 'shared_address')->sole()->members()->count())->toBe(4) // all ship to the test address
        ->and(RiskCase::query()->where('rule', 'join_burst')->sole()->members()->count())->toBe(3);
});

it('holds payouts after repeated chargebacks', function () {
    $m = activeMember();
    $order = Order::query()->where('member_id', $m->id)->firstOrFail();
    app(Refunds::class)->chargeback($order, 'nmi', 'CB-1', 'fraudulent');
    expect(RiskCase::query()->where('rule', 'chargebacks')->exists())->toBeFalse();

    app(Refunds::class)->chargeback($order->fresh(), 'nmi', 'CB-2', 'fraudulent'); // a scan runs after each chargeback
    expect(RiskCase::query()->where('rule', 'chargebacks')->sole()->hold)->toBeTrue()->and(holdsFor($m))->toBeTrue();
});

it('scans a member after a Books purchase', function () {
    [$top] = sponsorLine(1);
    DB::table('payment_methods')->where('member_id', $top->id)->update(['last4' => '9999', 'expiry' => '01/33']);
    $new = makeMember($top);
    $address = Address::fromArray(shipToUs());
    app(BooksCheckout::class)->buy($new, $address, new CardDetails('fake-ok', 'visa', '9999', '01/33'), (string) Str::uuid());

    expect(RiskCase::query()->where('rule', 'self_referral')->sole()->members()->pluck('members.id')->all())->toContain($new->id);
});

it('keeps a cleared case closed until a new account joins the pattern', function () {
    $a = activeMember();
    $b = activeMember();
    shareCard($a, $b);
    app(RiskScanner::class)->scanAll();
    $case = RiskCase::query()->where('rule', 'shared_card')->sole();
    app(RiskDecisions::class)->clear($case, 'Same household card', owner());

    app(RiskScanner::class)->scanAll();
    expect($case->fresh()->status)->toBe(RiskCase::CLEARED);

    $c = activeMember();
    shareCard($c);
    app(RiskScanner::class)->scanAll();
    expect($case->fresh()->status)->toBe(RiskCase::OPEN)->and($case->fresh()->members()->count())->toBe(3);
});

it('lets risk reviewers decide with a reason and keeps others out', function () {
    $a = activeMember();
    $b = activeMember();
    shareCard($a, $b);
    app(RiskScanner::class)->scanAll();
    $case = RiskCase::query()->where('rule', 'shared_card')->sole();

    $this->actingAs(staff('support'))->get('/admin/risk')->assertForbidden();
    $this->actingAs($b->user)->get('/admin/risk')->assertForbidden();

    $reviewer = staff('compliance');
    $this->actingAs($reviewer)->get('/admin/risk')->assertOk()
        ->assertInertia(fn ($p) => $p->component('admin/risk')->where('counts.open', 1));
    $this->actingAs($reviewer)->get("/admin/risk/cases/{$case->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->component('admin/risk-case')->has('members', 2));

    $this->actingAs($reviewer)->post("/admin/risk/cases/{$case->id}/decide", ['action' => 'hold', 'reason' => 'no'])->assertSessionHasErrors('reason');
    $this->actingAs($reviewer)->post("/admin/risk/cases/{$case->id}/decide", ['action' => 'hold', 'reason' => 'Checking the ID first'])->assertRedirect();
    expect($case->fresh()->hold)->toBeTrue()->and(holdsFor($a))->toBeTrue();

    $this->actingAs($reviewer)->post("/admin/risk/cases/{$case->id}/decide", ['action' => 'confirm', 'reason' => 'Two accounts, one person'])->assertRedirect();
    expect($case->fresh()->status)->toBe(RiskCase::CONFIRMED)->and(holdsFor($b))->toBeTrue()
        ->and(DB::table('audit_logs')->whereIn('action', ['risk.payouts_held', 'risk.case_confirmed'])->count())->toBe(2);

    $this->actingAs($reviewer)->post('/admin/risk/scan')->assertRedirect();
    expect(DB::table('audit_logs')->where('action', 'risk.scan_run')->exists())->toBeTrue();
});

it('saves thresholds with an audited reason', function () {
    $values = app(RiskSettings::class)->get();
    $values['max_accounts_per_device'] = 4;
    $values['hold']['shared_card'] = true;

    $this->actingAs(staff('finance'))->put('/admin/risk/settings', $values + ['reason' => 'Families of four are common'])->assertRedirect();

    expect(app(RiskSettings::class)->get()['max_accounts_per_device'])->toBe(4)
        ->and(app(RiskSettings::class)->get()['hold']['shared_card'])->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'risk.settings_changed')->value('reason'))->toBe('Families of four are common');

    $this->actingAs(staff('finance'))->put('/admin/risk/settings', $values + ['reason' => ''])->assertSessionHasErrors('reason');
});
