<?php

use App\Domain\Enrollment\EnrollmentDraft;
use App\Domain\Members\Member;
use App\Domain\Security\LogSmsVerifier;
use App\Notifications\ResumeJoinLink;
use App\Notifications\TeamMemberJoined;
use Illuminate\Auth\Events\Registered;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    installPlatform();
    $this->sponsor = makeMember(username: 'jane');
    Notification::fake();
});

function account(array $overrides = []): array
{
    return array_merge([
        'name' => 'New Member',
        'email' => 'new@example.com',
        'password' => 'correct horse battery staple 1',
        'password_confirmation' => 'correct horse battery staple 1',
        'username' => 'new-member',
    ], $overrides);
}

function acceptAll(array $overrides = []): array
{
    return array_merge([
        'annual_plan' => 'lump_sum',
        'distributor_agreement' => true,
        'cancellation_right' => true,
        'income_disclosure' => true,
        'age_18' => true,
        'sms_consent' => true,
    ], $overrides);
}

function payJoin(array $overrides = []): array
{
    return array_replace_recursive([
        'ship_to' => ['name' => 'New Member', 'line1' => '1 Main St', 'line2' => '', 'city' => 'Miami', 'region' => 'FL', 'postal_code' => '33101', 'country' => 'US', 'phone' => ''],
        'card' => ['token' => 'fake-ok', 'brand' => 'visa', 'last4' => '1111', 'expiry' => '12/30'],
        'autoship' => true,
        'autoship_terms' => true,
        'certify_retail_customer' => true,
        'checkout_key' => (string) Str::uuid(),
    ], $overrides);
}

it('joins under the remembered sponsor in four steps', function () {
    Event::fake([Registered::class]);

    $this->withUnencryptedCookie('cng_sponsor', (string) $this->sponsor->id)->post('/join', account())->assertRedirect('/join/phone');
    Notification::assertSentTo(new AnonymousNotifiable, ResumeJoinLink::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'new@example.com');

    $this->post('/join/phone/send', ['phone' => '+1 (555) 030-1111'])->assertSessionHasNoErrors();
    $this->post('/join/phone/verify', ['code' => app(LogSmsVerifier::class)->lastCode('+15550301111')])->assertRedirect('/join/plan');
    $this->post('/join/plan', acceptAll())->assertRedirect('/join/books');
    expect(Member::query()->where('username', 'new-member')->exists())->toBeFalse(); // nothing is created before payment

    $this->post('/join/books/pay', payJoin())->assertRedirect('/join/done');

    $member = Member::query()->where('username', 'new-member')->firstOrFail();

    expect($member->sponsor_id)->toBe($this->sponsor->id)
        ->and($member->status)->toBe(Member::STATUS_ACTIVE)
        ->and($member->annual_plan)->toBe('lump_sum')
        ->and($member->user->phone_e164)->toBe('+15550301111')
        ->and(DB::table('agreement_acceptances')->where('user_id', $member->user_id)->pluck('document')->sort()->values()->all())
        ->toBe(['age_18', 'cancellation_right', 'distributor_agreement', 'income_disclosure', 'sms_consent']);

    $this->assertAuthenticatedAs($member->user);
    Notification::assertSentTo($this->sponsor->user, TeamMemberJoined::class, fn (TeamMemberJoined $n) => $n->memberId === $member->id && $n->name === 'New Member');
    Event::assertDispatched(Registered::class);
    $this->get('/join/done')->assertOk();
});

it('joins under root 3333 without a sponsor link', function () {
    $this->post('/join', account());
    $this->post('/join/phone/send', ['phone' => '+15550301112']);
    $this->post('/join/phone/verify', ['code' => app(LogSmsVerifier::class)->lastCode('+15550301112')]);
    $this->post('/join/plan', acceptAll(['sms_consent' => false]));
    $this->post('/join/books/pay', payJoin(['autoship' => false]));

    expect(Member::query()->where('username', 'new-member')->value('sponsor_id'))->toBe(3333);
});

it('requires 18+ and every agreement', function () {
    $this->post('/join', account());
    $this->post('/join/phone/send', ['phone' => '+15550301113']);
    $this->post('/join/phone/verify', ['code' => app(LogSmsVerifier::class)->lastCode('+15550301113')]);

    $this->post('/join/plan', acceptAll(['age_18' => false]))->assertSessionHasErrors(['age_18' => 'You must be 18 or older to join.']);
    $this->post('/join/plan', acceptAll(['income_disclosure' => false]))->assertSessionHasErrors('income_disclosure');
    $this->post('/join/plan', acceptAll(['annual_plan' => 'monthly']))->assertSessionHasErrors('annual_plan');

    expect(Member::query()->where('username', 'new-member')->exists())->toBeFalse();
});

it('rejects taken or reserved link names and existing emails', function () {
    $this->post('/join', account(['username' => 'jane']))->assertSessionHasErrors(['username' => 'That name is already taken.']);
    $this->post('/join', account(['username' => 'admin']))->assertSessionHasErrors(['username' => 'That name is reserved. Please choose another.']);
    $this->post('/join', account(['username' => 'a']))->assertSessionHasErrors('username');
    $this->post('/join', account(['email' => $this->sponsor->user->email]))->assertSessionHasErrors('email');
});

it('rejects a phone number that belongs to another account, and wrong codes', function () {
    $this->sponsor->user->forceFill(['phone_e164' => '+15550309999'])->save();

    $this->post('/join', account());
    $this->post('/join/phone/send', ['phone' => '+15550309999'])->assertSessionHasErrors('phone');
    $this->post('/join/phone/send', ['phone' => '12'])->assertSessionHasErrors('phone');
    $this->post('/join/phone/send', ['phone' => '+15550301114']);
    $this->post('/join/phone/verify', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->get('/join/plan')->assertRedirect('/join/phone');
});

it('resumes a half-finished join from the emailed link on another device', function () {
    $this->post('/join', account());
    $token = null;
    Notification::assertSentTo(new AnonymousNotifiable, ResumeJoinLink::class, function (ResumeJoinLink $n) use (&$token) {
        $token = basename($n->url);

        return true;
    });

    $this->flushSession();
    $this->get('/join/resume/'.$token)->assertRedirect('/join/phone');
    $this->get('/join/phone')->assertOk();

    $this->get('/join/resume/not-a-real-token')->assertRedirect('/join');
});

it('expires abandoned joins after 7 days', function () {
    $this->post('/join', account());
    $this->travel(8)->days();

    $this->get('/join/phone')->assertRedirect('/join');
    expect(EnrollmentDraft::query()->count())->toBe(1);
});

it('keeps signed-in users out of the join flow', function () {
    $this->actingAs($this->sponsor->user)->get('/join')->assertRedirect('/dashboard');
});
