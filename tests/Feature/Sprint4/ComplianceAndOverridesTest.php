<?php

use App\Domain\Commerce\FeeSchedule;
use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\MemberOverride;
use App\Domain\Compliance\RetailSale;
use App\Domain\Compliance\TaxForm;
use App\Domain\Cycles\CycleEngine;
use App\Domain\Members\Member;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function w9(array $overrides = []): array
{
    return array_merge([
        'form' => 'w9', 'legal_name' => 'Jane Doe', 'tax_classification' => 'individual', 'tin_type' => 'ssn', 'tin' => '123-45-6789',
        'country' => 'US', 'address' => ['line1' => '1 Main St', 'city' => 'Miami', 'region' => 'FL', 'postal_code' => '33101'],
        'signed_name' => 'Jane Doe', 'certify' => true,
    ], $overrides);
}

it('takes a signed W-9, keeps the tax number encrypted, and shows only the last four digits', function () {
    $member = activeMember();
    $this->actingAs($member->user)->post('/kyc-tax/tax-form', w9())->assertSessionHasNoErrors();

    $form = TaxForm::query()->where('member_id', $member->id)->firstOrFail();
    $raw = (string) DB::table('tax_forms')->where('id', $form->id)->value('tin');
    expect($form->tin)->toBe('123456789')
        ->and($raw)->not->toContain('123456789')
        ->and($form->tin_last4)->toBe('6789')
        ->and($form->status)->toBe(TaxForm::SUBMITTED);

    $this->get('/kyc-tax')->assertInertia(fn (Assert $p) => $p->component('kyc-tax')->where('taxForm.tin', '•••6789')->missing('taxForm.legalNameRaw'));

    // While it waits for review, no second form (round 3); once approved, an updated form replaces it.
    $this->post('/kyc-tax/tax-form', w9())->assertSessionHasErrors('form');
    $form->forceFill(['status' => TaxForm::APPROVED])->save();

    $this->post('/kyc-tax/tax-form', w9(['country' => 'CA']))->assertSessionHasErrors('country');
    $this->post('/kyc-tax/tax-form', w9(['country' => '77']))->assertSessionHasErrors('country');
    $this->post('/kyc-tax/tax-form', w9(['address' => ['line1' => '1 Main St', 'city' => 'Miami', 'postal_code' => 'pqjhgj']]))->assertSessionHasErrors('address.postal_code');
    $this->post('/kyc-tax/tax-form', w9(['tin' => '12345']))->assertSessionHasErrors('tin');
    $this->post('/kyc-tax/tax-form', w9(['certify' => false]))->assertSessionHasErrors('certify');
    $this->post('/kyc-tax/tax-form', ['form' => 'w8ben', 'legal_name' => 'Jean Roy', 'tin_type' => 'foreign', 'tin' => 'FR-123', 'country' => 'FR',
        'address' => ['line1' => '1 rue X', 'city' => 'Paris'], 'date_of_birth' => '1980-01-01', 'signed_name' => 'Jean Roy', 'certify' => true])->assertSessionHasNoErrors();
    expect(TaxForm::query()->where('member_id', $member->id)->pluck('status')->all())->toBe([TaxForm::REPLACED, TaxForm::SUBMITTED]);
});

it('stores ID uploads encrypted, shows them only to KYC reviewers, and audits every view', function () {
    Storage::fake('local');
    $member = activeMember();
    $this->actingAs($member->user)->post('/kyc-tax/kyc', [
        'document_type' => 'passport', 'front' => UploadedFile::fake()->image('passport.jpg'),
    ])->assertSessionHasNoErrors();

    $check = KycCheck::query()->where('member_id', $member->id)->firstOrFail();
    expect(Storage::disk('local')->get($check->front_path))->not->toContain('JFIF');

    $this->get("/admin/kyc/image/{$check->id}/front")->assertForbidden();
    $this->actingAs(staff('support'))->get("/admin/kyc/image/{$check->id}/front")->assertForbidden();

    $reviewer = staff('compliance');
    $this->actingAs($reviewer)->get('/admin/kyc')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/kyc')->where('kyc.0.id', $check->id));
    $this->get("/admin/kyc/image/{$check->id}/front")->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
    expect(DB::table('audit_logs')->where('action', 'compliance.kyc_viewed')->count())->toBe(1);

    $this->post("/admin/kyc/kyc/{$check->id}/review", ['approve' => false])->assertSessionHasErrors('note');
    $this->post("/admin/kyc/kyc/{$check->id}/review", ['approve' => true])->assertSessionHasNoErrors();
    expect($check->fresh()->status)->toBe('approved');
});

it('logs retail sales, meters them against the 70% target, and takes one attestation a month', function () {
    $member = activeMember();
    $this->actingAs($member->user);

    // Sprint 25c: the retail log takes Honesty Receipts.
    $this->post('/retail-log', ['sold_on' => now()->toDateString(), 'customer_name' => 'Ann Customer', 'customer_email' => 'ann@example.com', 'product' => 'clothing', 'quantity' => 2,
        'amount' => '120.00', 'payment_method' => 'cash', 'certify' => true])
        ->assertSessionHasNoErrors();
    expect(RetailSale::query()->where('member_id', $member->id)->value('amount_cents'))->toBe(12000);

    $this->get('/retail-log')->assertInertia(fn (Assert $p) => $p->component('retail-log')
        ->where('meter.retailCents', 12000)
        ->where('meter.target', 70)
        ->has('sales', 1)
        ->where('attestedAt', null));

    $this->post('/retail-log/attest', ['confirm' => true])->assertSessionHasNoErrors();
    $this->post('/retail-log/attest', ['confirm' => true])->assertSessionHasNoErrors();
    expect(DB::table('compliance_attestations')->where('member_id', $member->id)->count())->toBe(1);

    $other = activeMember();
    $sale = RetailSale::query()->firstOrFail();
    $this->actingAs($other->user)->delete("/retail-log/{$sale->id}")->assertNotFound();
});

it('lets the owner keep a position past its restart deadline, with a reason and an expiry, until revoked', function () {
    $member = activeMember();
    $member->forceFill(['status' => Member::STATUS_DORMANT, 'restart_deadline' => now()->subDays(3)->toDateString()])->save();
    $owner = owner();
    $this->actingAs($owner);

    $this->post("/admin/overrides/{$member->id}", ['type' => 'keep_position', 'reason' => 'Hospital stay'])->assertSessionHasErrors('type');
    $this->post("/admin/overrides/{$member->id}", ['type' => 'keep_position', 'reason' => 'Hospital stay', 'expires_at' => now()->addDays(30)->toDateString()])
        ->assertSessionHasNoErrors();

    expect(app(CycleEngine::class)->forfeitExpired())->toBe(0)
        ->and($member->fresh()->status)->toBe(Member::STATUS_DORMANT)
        ->and(DB::table('audit_logs')->where('action', 'like', 'override.%')->exists())->toBeTrue();

    $override = MemberOverride::query()->firstOrFail();
    $this->post("/admin/overrides/revoke/{$override->id}", ['reason' => 'Back at work now'])->assertSessionHasNoErrors();
    expect(app(CycleEngine::class)->forfeitExpired())->toBe(1)
        ->and($member->fresh()->status)->toBe(Member::STATUS_FORFEITED);

    $this->actingAs(staff('support'))->get('/admin/overrides')->assertForbidden();
});

it('extends a restart window and waives an instalment, each recorded', function () {
    $member = activeMember();
    $member->forceFill(['status' => Member::STATUS_DORMANT, 'restart_deadline' => now()->addDays(2)->toDateString()])->save();
    $fee = FeeSchedule::create(['member_id' => $member->id, 'kind' => 'instalment', 'sequence' => 2, 'due_on' => now()->addDays(5)->toDateString(), 'amount_cents' => 6667, 'status' => 'due']);
    $this->actingAs(owner());

    $until = now()->addDays(20)->toDateString();
    $this->post("/admin/overrides/{$member->id}", ['type' => 'extend_restart', 'until' => $until, 'reason' => 'Card replaced by bank'])->assertSessionHasNoErrors();
    $this->post("/admin/overrides/{$member->id}", ['type' => 'waive_instalment', 'fee_id' => $fee->id, 'reason' => 'Goodwill after outage'])->assertSessionHasNoErrors();

    expect($member->fresh()->restart_deadline->toDateString())->toBe($until)
        ->and($fee->fresh()->status)->toBe('waived')
        ->and(MemberOverride::query()->count())->toBe(2);

    $this->get("/admin/overrides?member={$member->id}")->assertInertia(fn (Assert $p) => $p->component('admin/overrides')->has('overrides', 2));
});
