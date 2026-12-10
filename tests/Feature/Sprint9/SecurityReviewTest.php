<?php

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Operations\GoLiveCheck;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('refuses inline scripts unless they carry this response\'s nonce', function () {
    $response = $this->get('/');
    $csp = (string) $response->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $csp, $m);

    expect($csp)->toContain('script-src')->not->toMatch("/script-src[^;]*'unsafe-inline'/")
        ->and($m[1] ?? '')->not->toBe('');

    $second = (string) $this->get('/')->headers->get('Content-Security-Policy');
    expect($second)->not->toContain($m[1]);
});

it('requires secure, encrypted session cookies before go-live', function () {
    $config = require base_path('config/session.php');
    expect($config['http_only'])->toBeTrue()->and($config['same_site'])->toBe('lax')
        ->and(file_get_contents(base_path('.env.example')))->toContain('SESSION_SECURE_COOKIE=true')->toContain('SESSION_ENCRYPT=true');

    config(['session.secure' => false]);
    $check = collect(app(GoLiveCheck::class)->run())->firstWhere('label', 'Session cookies secure and encrypted');
    expect($check['ok'])->toBeFalse()->and($check['required'])->toBeTrue();

    config(['session.secure' => true, 'session.encrypt' => true]);
    expect(collect(app(GoLiveCheck::class)->run())->firstWhere('label', 'Session cookies secure and encrypted')['ok'])->toBeTrue();
});

it('needs at least 10 characters with letters and numbers for a new password', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    foreach (['short1', 'onlyletterslong', '1234567890123'] as $weak) {
        $this->from('/settings/password')->put('/settings/password', ['current_password' => 'password', 'password' => $weak, 'password_confirmation' => $weak])
            ->assertSessionHasErrors('password');
    }

    $this->put('/settings/password', ['current_password' => 'password', 'password' => 'longer-pass-2026', 'password_confirmation' => 'longer-pass-2026'])
        ->assertSessionHasNoErrors();
});

it('locks an account after 10 wrong passwords from any mix of addresses', function () {
    $user = User::factory()->create(['email' => 'target@example.com']);

    foreach (range(1, 10) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->post('/login', ['email' => 'target@example.com', 'password' => 'wrong-'.$i]);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->post('/login', ['email' => 'target@example.com', 'password' => 'password'])
        ->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Too many');
    $this->assertGuest();

    RateLimiter::clear('login-account|'.hash('sha256', 'target@example.com'));
});

it('rate-limits password reset requests', function () {
    foreach (range(1, 6) as $i) {
        $this->post('/forgot-password', ['email' => "nobody{$i}@example.com"])->assertRedirect();
    }

    $this->post('/forgot-password', ['email' => 'nobody7@example.com'])->assertStatus(429);
});

it('refuses provider addresses that point at private or wrong hosts', function () {
    $vault = app(IntegrationVault::class);
    $save = fn (string $url) => $vault->save(Provider::PayQuicker, Mode::Sandbox, ['api_base_url' => $url], owner());

    foreach (['http://api.payquicker.io/api/v2', 'https://169.254.169.254/latest', 'https://10.0.0.5/api', 'https://localhost/api', 'https://evil.example.com/api/v2', 'https://user:pw@api.payquicker.io'] as $bad) {
        expect(fn () => $save($bad))->toThrow(ValidationException::class);
    }

    expect($save('https://api.sbx2.payquicker.io/api/v2'))->toContain('api_base_url');

    expect(fn () => $vault->save(Provider::Paymenture, Mode::Sandbox, ['portal_url' => 'https://192.168.1.10/'], owner()))->toThrow(ValidationException::class);
});

it('gives every inline script on the page this response\'s nonce, so the app still runs', function () {
    $response = $this->get('/login');
    preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $m);
    preg_match_all('/<script\b([^>]*)>/i', (string) $response->getContent(), $tags);

    expect($tags[1])->not->toBeEmpty();
    foreach ($tags[1] as $attributes) {
        expect($attributes)->toContain('nonce="'.$m[1].'"');
    }
});
