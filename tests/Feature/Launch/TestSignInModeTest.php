<?php

use App\Domain\Operations\GoLiveCheck;
use App\Domain\Security\SmsVerifier;
use App\Domain\Security\TestCodeSmsVerifier;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    $this->member = makeMember(user: ['phone_e164' => '+15550201234', 'phone_verified_at' => now()]);
    $this->user = $this->member->user;
});

it('signs in with 123456 in pre-launch test mode, even in production, and shows the code on screen', function () {
    config(['cng.test_sign_in' => true]);
    app()->detectEnvironment(fn () => 'production');
    app()->forgetScopedInstances();

    expect(app(SmsVerifier::class))->toBeInstanceOf(TestCodeSmsVerifier::class);

    // The sign-in flow itself (back in the test environment, where forms skip the CSRF token).
    app()->detectEnvironment(fn () => 'testing');
    app()->forgetScopedInstances();

    $this->post('/login', ['email' => $this->user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.challenge'));

    $this->get(route('two-factor.challenge'))
        ->assertInertia(fn (Assert $page) => $page->where('devCode', '123456'));

    $this->post('/two-factor', ['code' => '654321'])->assertSessionHasErrors('code');
    $this->post('/two-factor', ['code' => '123456'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($this->user);
});

it('fails the go-live check while test mode is on', function () {
    config(['cng.test_sign_in' => true]);
    $item = collect(app(GoLiveCheck::class)->run())->firstWhere('label', 'Real sign-in codes by SMS');
    expect($item['ok'])->toBeFalse()->and($item['required'])->toBeTrue();

    config(['cng.test_sign_in' => false]);
    $item = collect(app(GoLiveCheck::class)->run())->firstWhere('label', 'Real sign-in codes by SMS');
    expect($item['ok'])->toBeTrue();
});

it('is off by default: production still refuses to run without Twilio', function () {
    config(['cng.test_sign_in' => false, 'services.twilio.driver' => 'log']);
    app()->detectEnvironment(fn () => 'production');
    app()->forgetScopedInstances();

    expect(fn () => app(SmsVerifier::class))->toThrow(RuntimeException::class);
});
