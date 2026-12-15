<?php

use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Integrations\Provider;
use App\Domain\Operations\GoLiveCheck;
use App\Domain\Payments\FakeGateway;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\TestPayoutProvider;
use App\Domain\Printing\FakePrint;
use App\Domain\Printing\PrintService;
use App\Domain\Tax\TaxService;
use App\Domain\Tax\ZeroTax;
use Illuminate\Support\Facades\Notification;

/*
 * CNG tests on the live site before go-live. Checkout must not be blocked while Avalara, Lulu,
 * the card gateway or the payout provider are still waiting for keys: in pre-launch test mode the
 * test stand-ins are used. With test mode off, production still refuses to fake anything.
 */

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function asProduction(bool $testMode): void
{
    config(['cng.test_mode' => $testMode]);
    app()->detectEnvironment(fn () => 'production');
    app()->forgetScopedInstances();
}

afterEach(function () {
    app()->detectEnvironment(fn () => 'testing');
});

it('uses the test stand-ins in production while pre-launch test mode is on and keys are missing', function () {
    asProduction(true);

    expect(app(TaxService::class))->toBeInstanceOf(ZeroTax::class)
        ->and(app(PrintService::class))->toBeInstanceOf(FakePrint::class)
        ->and(app(PaymentGateway::class))->toBeInstanceOf(FakeGateway::class)
        ->and(app(PayoutProviders::class)->active())->toBeInstanceOf(TestPayoutProvider::class);
});

it('still refuses to fake in production once test mode is off', function () {
    asProduction(false);

    expect(fn () => app(TaxService::class))->toThrow(IntegrationNotConfigured::class)
        ->and(fn () => app(PrintService::class))->toThrow(IntegrationNotConfigured::class)
        ->and(fn () => app(PaymentGateway::class))->toThrow(IntegrationNotConfigured::class)
        ->and(fn () => app(PayoutProviders::class)->active())->toThrow(IntegrationNotConfigured::class);
});

it('fails the go-live check while the test stand-ins are allowed', function () {
    config(['cng.test_mode' => true]);
    $item = collect(app(GoLiveCheck::class)->run())->firstWhere('label', 'Test stand-ins off');
    expect($item['ok'])->toBeFalse();

    config(['cng.test_mode' => false]);
    expect(collect(app(GoLiveCheck::class)->run())->firstWhere('label', 'Test stand-ins off')['ok'])->toBeTrue();
});

it('tells the member why checkout is unavailable instead of a generic message', function () {
    $this->actingAs(makeMember()->user);
    app()->bind(TaxService::class, fn () => throw IntegrationNotConfigured::for(Provider::Avalara));

    $this->postJson('/books/quote', ['ship_to' => shipToUs()])
        ->assertStatus(422)->assertJsonValidationErrors(['service' => 'Checkout is not available yet: Avalara sales tax is not set up yet.']);
});
