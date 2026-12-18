<?php

use App\Domain\Security\LogSmsVerifier;
use App\Notifications\NewDeviceSignIn;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    $this->member = makeMember(user: ['phone_e164' => '+15550201234', 'phone_verified_at' => now()]);
    $this->user = $this->member->user;
});

function lastCode(string $phone = '+15550201234'): string
{
    return (string) app(LogSmsVerifier::class)->lastCode($phone);
}

it('renders the login page', function () {
    $this->get('/login')->assertOk();
});

it('asks for an SMS code after a correct password, and only then signs in', function () {
    $this->post('/login', ['email' => $this->user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();

    $this->post('/two-factor', ['code' => lastCode()])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($this->user);
    expect(AuditLog::query()->where('action', 'security.signed_in')->exists())->toBeTrue();
});

it('also accepts the member ID instead of the email (test observation)', function () {
    $this->post('/login', ['email' => (string) $this->member->id, 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
    $this->post('/two-factor', ['code' => lastCode()])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($this->user);

    auth()->logout();
    $this->post('/login', ['email' => '999999', 'password' => 'password'])->assertSessionHasErrors('email');
});

it('starts on the dashboard after signing out and back in, not on the last page (test observation)', function () {
    $out = $this->actingAs($this->user)->post('/logout');
    $cookie = collect($out->headers->getCookies())->first(fn ($c) => $c->getName() === 'cng_signed_out');
    expect($cookie)->not->toBeNull();

    $this->get('/academy')->assertRedirect('/login'); // remembers /academy as the intended page
    $this->withUnencryptedCookie('cng_signed_out', '1')->post('/login', ['email' => $this->user->email, 'password' => 'password']);
    $this->withUnencryptedCookie('cng_signed_out', '1')->post('/two-factor', ['code' => lastCode()])->assertRedirect('/dashboard');
});

it('rejects a wrong code and locks after five tries', function () {
    $this->post('/login', ['email' => $this->user->email, 'password' => 'password']);

    foreach (range(1, 5) as $i) {
        $this->post('/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    }

    $this->post('/two-factor', ['code' => lastCode()])->assertSessionHasErrors(['code' => 'Too many wrong codes. Please wait 15 minutes and try again.']);
    $this->assertGuest();
});

it('gives the same message for a wrong password, an unknown email and a disabled account', function () {
    $this->post('/login', ['email' => $this->user->email, 'password' => 'nope'])->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'password'])->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->user->forceFill(['disabled_at' => now()])->save();
    $this->post('/login', ['email' => $this->user->email, 'password' => 'password'])->assertSessionHasErrors(['email' => __('auth.failed')]);
});

it('skips the code on a browser trusted for 30 days', function () {
    $this->post('/login', ['email' => $this->user->email, 'password' => 'password']);
    $response = $this->post('/two-factor', ['code' => lastCode(), 'trust_device' => true]);
    $cookies = collect($response->headers->getCookies())->mapWithKeys(fn ($c) => [$c->getName() => $c->getValue()])->all();
    $this->post('/logout');

    $this->withUnencryptedCookies($cookies)
        ->post('/login', ['email' => $this->user->email, 'password' => 'password'])
        ->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($this->user);
});

it('emails a security alert when signing in from a new browser', function () {
    Notification::fake();

    $this->post('/login', ['email' => $this->user->email, 'password' => 'password']);
    $this->post('/two-factor', ['code' => lastCode()]);
    $this->post('/logout');
    Notification::assertNothingSent(); // the very first sign-in is not "new"

    $this->travel(2)->minutes();
    $this->withUnencryptedCookies(['cng_device' => str_repeat('b', 48)])->post('/login', ['email' => $this->user->email, 'password' => 'password']);
    $this->withUnencryptedCookies(['cng_device' => str_repeat('b', 48)])->post('/two-factor', ['code' => lastCode()]);

    Notification::assertSentTo($this->user, NewDeviceSignIn::class);
});

it('makes a user without a verified phone add one, then shows recovery codes', function () {
    $staff = staff('support');
    $staff->forceFill(['phone_e164' => null, 'phone_verified_at' => null])->save();

    $this->post('/login', ['email' => $staff->email, 'password' => 'password'])->assertRedirect(route('two-factor.setup'));
    $this->post('/two-factor/setup/send', ['phone' => '(555) 020-9999'])->assertSessionHasNoErrors();
    $this->post('/two-factor/setup/verify', ['code' => lastCode('+15550209999')])->assertRedirect(route('two-factor.recovery-codes'));

    $this->assertAuthenticatedAs($staff);
    expect($staff->fresh()->phone_e164)->toBe('+15550209999')
        ->and($staff->fresh()->two_factor_recovery_codes)->toHaveCount(8);

    $this->get(route('two-factor.recovery-codes'))->assertOk();
});

it('accepts a recovery code once', function () {
    $this->user->forceFill(['two_factor_recovery_codes' => [hash('sha256', 'ABCD-EFGH')]])->save();

    $this->post('/login', ['email' => $this->user->email, 'password' => 'password']);
    $this->post('/two-factor', ['recovery_code' => 'abcd-efgh'])->assertRedirect('/dashboard');
    $this->post('/logout');

    $this->post('/login', ['email' => $this->user->email, 'password' => 'password']);
    $this->post('/two-factor', ['recovery_code' => 'ABCD-EFGH'])->assertSessionHasErrors('recovery_code');
});

it('signs out a user whose account is disabled mid-session', function () {
    $this->actingAs($this->user)->get('/dashboard')->assertOk();
    $this->user->forceFill(['disabled_at' => now()])->save();

    $this->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});

it('logs out', function () {
    $this->actingAs($this->user)->post('/logout')->assertRedirect('/login');
    $this->assertGuest();
});

it('sends people who try the old registration page to the join flow', function () {
    $this->get('/register')->assertRedirect('/join');
});

it('lets a member create recovery codes and sign in with one; switching back to SMS still works (round 3)', function () {
    $user = $this->user;
    $this->actingAs($user)->post('/security/recovery-codes', ['password' => 'wrong'])->assertSessionHasErrors('password');
    $this->actingAs($user)->post('/security/recovery-codes', ['password' => 'password'])->assertSessionHas('new_recovery_codes');
    $codes = session('new_recovery_codes');
    expect($codes)->toHaveCount(8)->and($user->fresh()->two_factor_recovery_codes)->toHaveCount(8);
    auth()->logout();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
    $this->post('/two-factor', ['recovery_code' => 'NOPE-NOPE'])->assertSessionHasErrors('recovery_code');
    // SMS code typed after a failed recovery code: the SMS code is used.
    $this->post('/two-factor', ['code' => lastCode(), 'recovery_code' => 'NOPE-NOPE'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});
