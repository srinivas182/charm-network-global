<?php

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Mail\EmailSettings;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => installPlatform());

function emailValues(array $overrides = []): array
{
    return array_merge([
        'service' => 'postmark', 'host' => 'smtp.postmarkapp.com', 'port' => '587', 'username' => 'server-token', 'password' => 'server-token-value-9',
        'encryption' => 'tls', 'from_address' => 'hello@charmnetworkglobal.com', 'from_name' => 'Charm Network Global',
    ], $overrides);
}

it('offers the email service as a dropdown with a guide, and never shows the saved password', function () {
    $this->actingAs(owner())->put('/admin/integrations/email/sandbox', ['values' => emailValues()])->assertSessionHasNoErrors();

    $this->get('/admin/integrations')->assertInertia(fn (Assert $p) => $p
        ->where('providers.8.provider', 'email')
        ->where('providers.8.fieldDefs.0.key', 'service')
        ->where('providers.8.fieldDefs.0.options.postmark', 'Postmark')
        ->where('providers.8.modes.sandbox.fields.password', ['saved' => true, 'hint' => '•••• ue-9'])
        ->where('providers.8.modes.sandbox.fields.service.value', 'postmark'));
});

it('sends all platform email through the saved SMTP service once keys are saved', function () {
    expect(config('mail.default'))->toBe('array');

    app(IntegrationVault::class)->save(Provider::Email, Mode::Sandbox, emailValues(['encryption' => 'ssl', 'port' => '465']), owner());
    app(EmailSettings::class)->apply();

    expect(config('mail.default'))->toBe('cng')
        ->and(config('mail.mailers.cng.host'))->toBe('smtp.postmarkapp.com')
        ->and(config('mail.mailers.cng.scheme'))->toBe('smtps')
        ->and(config('mail.mailers.cng.port'))->toBe(465)
        ->and(config('mail.from.address'))->toBe('hello@charmnetworkglobal.com');
});

it('reports a refused test email honestly', function () {
    $vault = app(IntegrationVault::class);
    $vault->save(Provider::Email, Mode::Sandbox, emailValues(['host' => '127.0.0.1', 'port' => '1']), owner());

    $result = app(EmailSettings::class)->test($vault->config(Provider::Email));
    expect($result->passed)->toBeFalse()->and($result->message)->toStartWith('The provider refused the email');
});
