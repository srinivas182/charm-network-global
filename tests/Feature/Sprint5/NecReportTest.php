<?php

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Compliance\TaxForm;
use App\Domain\Members\Member;
use App\Domain\Tax\NecReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

/** A ledger line written at a moment (UTC), as payouts and fee payments are. */
function ledgerLine(Member $member, string $kind, int $cents, string $atUtc): void
{
    CommissionEntry::create([
        'member_id' => $member->id, 'kind' => $kind, 'source_ref' => 'TEST', 'rule_code' => $kind, 'rule_detail' => $kind,
        'gross_cents' => $cents, 'net_cents' => $cents, 'plan_version' => 'v30',
        'earned_at' => $atUtc, 'release_at' => $atUtc, 'created_at' => $atUtc,
    ]);
}

function w9For(Member $member, string $status = TaxForm::APPROVED, string $tin = '123456789'): void
{
    TaxForm::create(['member_id' => $member->id, 'form' => 'w9', 'status' => $status, 'legal_name' => 'Legal '.$member->id, 'tax_classification' => 'individual',
        'tin_type' => 'ssn', 'tin' => $tin, 'tin_last4' => substr($tin, -4), 'country' => 'US',
        'address' => ['line1' => '1 Main St', 'city' => 'Miami', 'region' => 'FL', 'postal_code' => '33101'], 'signed_name' => 'X', 'signed_at' => now()]);
}

it('uses the $2,000 threshold for 2026 and counts payouts, failed returns and fees paid from commissions', function () {
    $a = makeMember();
    $b = makeMember();
    $c = makeMember();
    w9For($a);

    ledgerLine($a, CommissionEntry::PAYOUT, -150000, '2026-03-01 12:00:00');
    ledgerLine($a, CommissionEntry::PAYOUT, -20000, '2026-04-01 12:00:00');
    ledgerLine($a, CommissionEntry::PAYOUT_RETURN, 20000, '2026-04-02 12:00:00'); // came back: not paid
    ledgerLine($a, CommissionEntry::FEE, -66700, '2026-05-01 12:00:00');          // spent on the annual fee
    ledgerLine($b, CommissionEntry::PAYOUT, -250000, '2026-06-01 12:00:00');      // no W-9
    ledgerLine($c, CommissionEntry::PAYOUT, -199999, '2026-06-01 12:00:00');      // one cent under
    ledgerLine($a, CommissionEntry::PAYOUT, -500000, '2027-01-01 05:30:00');      // 00:30 New York, 1 Jan 2027: next year

    $report = app(NecReport::class);
    $rows = collect($report->rows(2026))->keyBy('memberId');

    expect($report->threshold(2026))->toBe(['cents' => 200000, 'confirmed' => true])
        ->and($report->threshold(2025)['cents'])->toBe(60000)
        ->and($report->threshold(2027)['confirmed'])->toBeFalse()
        ->and($rows[$a->id]['paidCents'])->toBe(216700)
        ->and($rows[$a->id]['reportable'])->toBeTrue()
        ->and($rows[$a->id]['issue'])->toBeNull()
        ->and($rows[$b->id]['issue'])->toBe('Over the threshold without an approved W-9')
        ->and($rows[$c->id]['reportable'])->toBeFalse();
});

it('counts a payout late on 31 December in New York in that year', function () {
    $m = makeMember();
    ledgerLine($m, CommissionEntry::PAYOUT, -300000, '2027-01-01 04:30:00'); // 23:30 New York, 31 Dec 2026

    expect(collect(app(NecReport::class)->rows(2026))->firstWhere('memberId', $m->id)['paidCents'] ?? null)->toBe(300000);
});

it('does not report members with an approved W-8BEN', function () {
    $m = makeMember();
    TaxForm::create(['member_id' => $m->id, 'form' => 'w8ben', 'status' => TaxForm::APPROVED, 'legal_name' => 'Jean', 'tin_type' => 'foreign', 'tin' => 'FR1', 'tin_last4' => 'FR1',
        'country' => 'FR', 'address' => ['line1' => 'x', 'city' => 'Paris'], 'signed_name' => 'Jean', 'signed_at' => now()]);
    ledgerLine($m, CommissionEntry::PAYOUT, -900000, '2026-06-01 12:00:00');

    $row = collect(app(NecReport::class)->rows(2026))->firstWhere('memberId', $m->id);
    expect($row['reportable'])->toBeFalse()->and($row['issue'])->toBeNull()->and($row['note'])->toContain('W-8BEN');
});

it('exports full tax numbers only with the export capability and an SMS code, and audits it', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 15:00:00'));
    $m = makeMember();
    w9For($m, tin: '987654321');
    ledgerLine($m, CommissionEntry::PAYOUT, -345678, '2026-06-01 12:00:00');

    $this->actingAs(staff('support'))->get('/admin/tax')->assertForbidden();

    $this->actingAs(staff('compliance'))->get('/admin/tax')->assertForbidden();
    $finance = staff('finance');
    $this->actingAs($finance)->get('/admin/tax?year=2026')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/tax')
        ->where('nec.reportable', 1)->where('nec.threshold.cents', 200000)->where('canExport', true)->where('nec.rows.0.tinLast4', '4321'));

    $this->post('/admin/tax/1099-export', ['year' => 2026, 'code' => '000000'])->assertSessionHasErrors('code');
    $csv = $this->post('/admin/tax/1099-export', ['year' => 2026, 'code' => smsCodeFor($finance)])->assertOk()->streamedContent();

    expect($csv)->toContain('987-65-4321')->toContain('3456.78')->toContain('Legal '.$m->id)
        ->and(DB::table('audit_logs')->where('action', 'tax.nec_exported')->count())->toBe(1);
});

it('lets the threshold for a later year be recorded with a reason', function () {
    $owner = owner();
    $this->actingAs($owner)->put('/admin/tax/threshold', ['year' => 2027, 'amount' => '2050.00', 'reason' => 'IRS inflation adjustment for 2027'])->assertSessionHasNoErrors();

    expect(app(NecReport::class)->threshold(2027))->toBe(['cents' => 205000, 'confirmed' => true])
        ->and(DB::table('audit_logs')->where('action', 'tax.nec_threshold_set')->exists())->toBeTrue();
});
