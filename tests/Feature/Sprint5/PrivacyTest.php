<?php

use App\Domain\Compliance\Compliance;
use App\Domain\Marketing\Consent;
use App\Domain\Marketing\Consents;
use App\Domain\Members\Member;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutAccount;
use App\Domain\Payouts\PayoutBatch;
use App\Domain\Privacy\PrivacyRequest;
use App\Domain\Privacy\PrivacyRequests;
use App\Support\Clock\PlatformClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
    Storage::fake('local');
});

it('gives a member a copy of their data after an SMS code, without secrets, downloadable only by them', function () {
    $member = activeMember();
    $user = $member->user;
    $this->actingAs($user);

    $this->post('/security/privacy', ['type' => 'export', 'code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/security/privacy', ['type' => 'export', 'code' => smsCodeFor($user)])->assertSessionHasNoErrors();

    $request = PrivacyRequest::query()->firstOrFail();
    expect($request->status)->toBe(PrivacyRequest::COMPLETED)
        ->and($request->jurisdiction)->toBe(PrivacyRequest::CCPA)
        ->and(Storage::disk('local')->get((string) $request->file_path))->not->toContain($user->email);

    $json = $this->get("/security/privacy/{$request->id}/download")->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent();
    $data = json_decode((string) $json, true);
    expect($data['account']['email'])->toBe($user->email)
        ->and($data['books_orders'])->not->toBeEmpty()
        ->and($json)->not->toContain('password')->not->toContain('vault_id')
        ->and(DB::table('audit_logs')->where('action', 'privacy.export_downloaded')->count())->toBe(1);

    $this->actingAs(activeMember()->user)->get("/security/privacy/{$request->id}/download")->assertNotFound();

    $this->travel(8)->days();
    $this->actingAs($user)->get("/security/privacy/{$request->id}/download")->assertRedirect();
});

it('sets the deadline by law: 45 days (CCPA) or one month for a UK address, extendable once', function () {
    $us = activeMember();
    $uk = activeMember();
    DB::table('orders')->where('member_id', $uk->id)->update(['ship_to' => json_encode(['country' => 'GB', 'city' => 'London'])]);
    $service = app(PrivacyRequests::class);
    $today = app(PlatformClock::class)->today();

    $a = $service->open($us->user, PrivacyRequest::DELETE, 'sms_code');
    $b = $service->open($uk->user, PrivacyRequest::DELETE, 'sms_code');
    expect($a->due_on->toDateString())->toBe($today->addDays(45)->toDateString())
        ->and($b->jurisdiction)->toBe(PrivacyRequest::UK_GDPR)
        ->and($b->due_on->toDateString())->toBe($today->addMonthNoOverflow()->toDateString());

    $this->actingAs(staff('compliance'));
    $this->post("/admin/privacy/{$a->id}/extend", ['reason' => 'Gathering records from Zendesk'])->assertSessionHasNoErrors();
    $this->post("/admin/privacy/{$a->id}/extend", ['reason' => 'Gathering records again'])->assertSessionHasErrors('reason');
    expect($a->fresh()->deadline()->toDateString())->toBe($today->addDays(90)->toDateString());

    expect(fn () => $service->open($us->user, PrivacyRequest::DELETE, 'sms_code'))->toThrow(InvalidArgumentException::class);
});

it('deletes personal data on approval but keeps legal records and the tree position', function () {
    [$sponsor, $member, $child] = sponsorLine(3);
    $user = $member->user;
    $email = $user->email;
    app(Consents::class)->set($user, Consent::EMAIL, true, 'settings');
    $kyc = app(Compliance::class)->submitKyc($member, 'passport', UploadedFile::fake()->image('p.jpg'), null);
    $ledgerBefore = DB::table('commission_entries')->where('member_id', $member->id)->sum('net_cents');
    $req = app(PrivacyRequests::class)->open($user, PrivacyRequest::DELETE, 'sms_code');

    $this->actingAs(staff('support'))->get('/admin/privacy')->assertForbidden();
    $this->actingAs(staff('compliance'))->get('/admin/privacy')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/privacy')
        ->where('requests.0.reference', $req->reference)
        ->where('requests.0.blockers', fn ($b) => collect($b)->contains(fn ($x) => str_contains($x['text'], 'sponsors others'))));

    $this->post("/admin/privacy/{$req->id}/complete", ['response' => 'Your personal data has been deleted.'])->assertSessionHasErrors('response');
    $this->post("/admin/privacy/{$req->id}/complete", ['response' => 'Your personal data has been deleted.', 'accept_warnings' => true])->assertSessionHasNoErrors();

    $user->refresh();
    $order = DB::table('orders')->where('member_id', $member->id)->first();
    $shipTo = json_decode((string) $order->ship_to, true);
    expect($user->email)->toBe("deleted-{$user->id}@deleted.invalid")
        ->and($user->name)->toBe('Deleted member #'.$member->id)
        ->and($user->phone_e164)->toBeNull()
        ->and($user->disabled_at)->not->toBeNull()
        ->and($shipTo)->toHaveKey('region')->not->toHaveKey('line1')
        ->and(DB::table('commission_entries')->where('member_id', $member->id)->sum('net_cents'))->toBe($ledgerBefore)
        ->and(Member::query()->find($child->id)->sponsor_id)->toBe($member->id)
        ->and(DB::table('payment_methods')->where('member_id', $member->id)->count())->toBe(0)
        ->and(Storage::disk('local')->exists($kyc->front_path))->toBeFalse()
        ->and(app(Consents::class)->allows($user, Consent::EMAIL))->toBeFalse()
        ->and($req->fresh()->status)->toBe(PrivacyRequest::COMPLETED);

    $this->post('/logout');
    $this->post('/login', ['email' => $email, 'password' => 'password'])->assertSessionHasErrors();
});

it('will not delete while a payout is on its way, and lets staff deny with a reason', function () {
    $member = activeMember();
    $batch = PayoutBatch::create(['provider' => 'paymenture', 'status' => 'approved', 'count' => 1, 'total_cents' => 1000]);
    $account = PayoutAccount::create(['member_id' => $member->id, 'provider' => 'paymenture', 'account_ref' => 'a@b.c', 'confirmed_at' => now()]);
    Payout::create(['payout_batch_id' => $batch->id, 'member_id' => $member->id, 'payout_account_id' => $account->id, 'amount_cents' => 1000, 'status' => Payout::SENT]);
    $req = app(PrivacyRequests::class)->open($member->user, PrivacyRequest::DELETE, 'sms_code');

    $this->actingAs(owner());
    $this->post("/admin/privacy/{$req->id}/complete", ['response' => 'Deleted as asked.', 'accept_warnings' => true])->assertSessionHasErrors('response');
    $this->post("/admin/privacy/{$req->id}/deny", ['response' => 'We could not confirm it was you.'])->assertSessionHasNoErrors();

    expect($req->fresh()->status)->toBe(PrivacyRequest::DENIED)->and($member->user->fresh()->anonymized_at)->toBeNull();
});

it('turns "delete account" into a deletion request, and lets staff log a request received by email', function () {
    $member = activeMember();
    $this->actingAs($member->user)->delete('/settings/profile', ['password' => 'password'])->assertRedirect('/security');
    expect(PrivacyRequest::query()->where(['user_id' => $member->user_id, 'type' => 'delete', 'verified_by' => 'password'])->exists())->toBeTrue();

    $other = activeMember();
    $this->actingAs(owner())->post('/admin/privacy', ['member_id' => $other->id, 'type' => 'export'])->assertSessionHasNoErrors();
    expect(PrivacyRequest::query()->where(['user_id' => $other->user_id, 'verified_by' => 'staff', 'status' => 'completed'])->exists())->toBeTrue();
});
