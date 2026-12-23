<?php

use App\Domain\Commerce\Order;
use App\Domain\Commerce\Refunds;
use App\Domain\Compliance\KycCheck;
use App\Domain\Members\Member;
use App\Domain\Members\MembershipCancellation;
use App\Domain\Security\LogSmsVerifier;
use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Notifications\ContactChanged;
use App\Support\Audit\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

describe('email change, proven twice', function () {
    it('needs an SMS code, then the link sent to the new address; the old address is told', function () {
        $m = activeMember();
        $user = $m->user;
        $old = $user->email;

        $this->actingAs($user)->post('/settings/email', ['email' => 'new.me@example.com', 'code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/settings/email', ['email' => 'new.me@example.com', 'code' => smsCodeFor($user)])->assertSessionHasNoErrors();
        expect($user->fresh()->email)->toBe($old); // nothing changes yet

        $url = null;
        Notification::assertSentTo(new AnonymousNotifiable, ConfirmNewEmail::class, function (ConfirmNewEmail $n, array $channels, AnonymousNotifiable $to) use (&$url) {
            $url = $n->url;

            return $to->routes['mail'] === 'new.me@example.com';
        });
        Notification::assertSentTo($user, ContactChanged::class, fn (ContactChanged $n) => $n->what === 'email' && ! $n->done);

        // The link works on any device, signed in or not.
        auth()->logout();
        $this->get((string) parse_url((string) $url, PHP_URL_PATH))->assertRedirect('/login');
        expect($user->fresh()->email)->toBe('new.me@example.com')
            ->and($user->fresh()->email_verified_at)->not->toBeNull()
            ->and(AuditLog::query()->where('action', 'account.email_changed')->exists())->toBeTrue();
        Notification::assertSentTo(new AnonymousNotifiable, ContactChanged::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === $old && $n->done);

        // A used link does nothing.
        $this->get((string) parse_url((string) $url, PHP_URL_PATH))->assertSessionHas('status', 'That link has expired or was already used. Ask for a new one in Profile settings.');
    });

    it('refuses an address another account uses, and no longer changes email from the profile form', function () {
        $m = activeMember();
        $other = activeMember();

        $this->actingAs($m->user)->post('/settings/email', ['email' => $other->user->email, 'code' => smsCodeFor($m->user)])->assertSessionHasErrors('email');
        $this->patch('/settings/profile', ['name' => 'Jane Doe', 'email' => 'sneaky@example.com']);
        expect($m->user->fresh()->email)->not->toBe('sneaky@example.com');
    });
});

it('changes the mobile number only with the password and a code sent to the new number', function () {
    $m = activeMember();
    $user = $m->user;
    $old = $user->phone_e164;

    $this->actingAs($user)->post('/settings/phone', ['phone' => '+1 555 777 0101', 'password' => 'wrong'])->assertSessionHasErrors('password');
    Cache::flush();
    $this->post('/settings/phone', ['phone' => '+1 555 777 0101', 'password' => 'password'])->assertSessionHasNoErrors();
    expect($user->fresh()->phone_e164)->toBe($old);

    $this->post('/settings/phone/verify', ['code' => '000000'])->assertSessionHasErrors('phone_code');
    $code = (string) app(LogSmsVerifier::class)->lastCode('+15557770101');
    $this->post('/settings/phone/verify', ['code' => $code])->assertSessionHasNoErrors();

    expect($user->fresh()->phone_e164)->toBe('+15557770101')
        ->and(AuditLog::query()->where('action', 'account.phone_changed')->value('meta'))->toMatchArray(['to' => '•••0101']);
    Notification::assertSentTo($user, ContactChanged::class, fn (ContactChanged $n) => $n->what === 'phone' && $n->done);
});

it('lets a member do the ID check without any payment due (dormant members too)', function () {
    Storage::fake('local');
    $m = activeMember(autoship: false);
    $m->forceFill(['status' => Member::STATUS_DORMANT])->save();

    $this->actingAs($m->user)->post('/kyc-tax/kyc', ['document_type' => 'passport', 'front' => UploadedFile::fake()->image('passport.jpg')])->assertSessionHasNoErrors();
    expect(KycCheck::query()->where('member_id', $m->id)->value('status'))->toBe('submitted');
});

it('shows Finance what is owed now and what releases on each of the next 14 days', function () {
    sponsorLine(2); // the upline earns $133.33, released 13 days later
    $this->actingAs(owner())->get('/admin/payouts')->assertInertia(fn (Assert $p) => $p
        ->where('liabilities.availableCents', 0)
        ->where('liabilities.releasingCents', 13333)
        ->where('liabilities.totalCents', 13333)
        ->has('liabilities.days', 14));
});

it('requires the purchase attestation at every Books checkout and records it on the order', function () {
    joinToStepFour();
    $this->post('/join/books/pay', joinPayment(['certify_retail_customer' => false]))->assertSessionHasErrors('certify_retail_customer');
    $this->post('/join/books/pay', joinPayment(['checkout_key' => $key = (string) Str::uuid()]))->assertRedirect('/join/done');
    expect(Order::query()->where('idempotency_key', $key)->value('attested_at'))->not->toBeNull();

    $member = activeMember(autoship: false);
    $buy = ['ship_to' => shipToUs(), 'checkout_key' => (string) Str::uuid(), 'use_saved_card' => true, 'autoship' => false];
    $this->actingAs($member->user)->post('/books/buy', $buy)->assertSessionHasErrors('certify_retail_customer');
});

describe('member self-cancellation within 3 business days', function () {
    it('counts business days in the platform time zone', function () {
        $m = activeMember();
        $m->forceFill(['joined_at' => CarbonImmutable::parse('2027-01-08 15:00', 'America/New_York')])->save(); // a Friday

        expect(app(MembershipCancellation::class)->deadline($m)->toDateTimeString())->toBe('2027-01-13 23:59:59'); // Mon, Tue, Wed
    });

    it('refunds the join order in full, closes the account and signs the member out', function () {
        joinToStepFour();
        $this->post('/join/books/pay', joinPayment())->assertRedirect('/join/done');
        $user = User::query()->where('email', 'ana@example.com')->firstOrFail();
        $user->forceFill(['phone_verified_at' => now()])->save();
        $order = Order::query()->where(['member_id' => $user->member->id, 'source' => Order::SOURCE_JOIN])->firstOrFail();

        $this->actingAs($user)->get('/security')->assertInertia(fn (Assert $p) => $p->where('cancelMembership.refundCents', $order->total_cents));
        $this->post('/security/cancel-membership', ['code' => smsCodeFor($user), 'confirm' => true])->assertRedirect('/');

        expect($user->member->fresh()->status)->toBe(Member::STATUS_CANCELLED)
            ->and($order->fresh()->status)->toBe(Order::STATUS_REFUNDED)
            ->and($user->member->subscription->fresh()->status)->toBe('cancelled');
        $this->assertGuest();
    });

    it('is not offered after the period ends', function () {
        $m = activeMember();
        $this->travel(10)->days();
        $this->actingAs($m->user)->get('/security')->assertInertia(fn (Assert $p) => $p->where('cancelMembership', null));
        $this->post('/security/cancel-membership', ['code' => smsCodeFor($m->user), 'confirm' => true])->assertSessionHasErrors('cancel');
    });
});

it('reports Books bought back each month and members with repeated refunds', function () {
    $m = activeMember(autoship: false);
    foreach (range(1, 2) as $i) {
        $this->actingAs($m->user)->post('/books/buy', ['ship_to' => shipToUs(), 'checkout_key' => (string) Str::uuid(), 'use_saved_card' => true, 'autoship' => false, 'certify_retail_customer' => true]);
    }
    Order::query()->with('member')->where(['member_id' => $m->id, 'source' => Order::SOURCE_ONE_TIME])->get()
        ->each(fn (Order $o) => app(Refunds::class)->refund($o, 'Bought back', owner()));

    $refunded = Order::query()->where(['member_id' => $m->id, 'status' => Order::STATUS_REFUNDED])->count(); // the two extra books and the first one
    expect($refunded)->toBeGreaterThanOrEqual(2);

    $this->actingAs(owner())->get('/admin/refunds')->assertInertia(fn (Assert $p) => $p
        ->has('buyback.months', 12)
        ->where('buyback.months.11.refunded', $refunded)
        ->where('buyback.repeat.0.memberId', $m->id)
        ->where('buyback.repeat.0.refunds', $refunded)
        // Round 4: every refund is listed for the CSV, with its order reference and amount.
        ->where('buyback.items', fn ($items) => count($items) === $refunded
            && collect($items)->every(fn ($i) => $i['type'] === 'Refunded' && $i['memberId'] === $m->id && $i['cents'] > 0 && str_starts_with($i['order'], 'CNG-'))));
});

it('uses the cancellation holidays and longer state periods confirmed by counsel')->todo();
it('uses the attestation wording approved by counsel')->todo();
