<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Payments\Nmi\NmiGateway;
use App\Domain\Payments\Stripe\StripeGateway;
use App\Domain\Settings\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\TestMode;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Which gateway takes card payments.
 *
 * New cards go to the gateway CNG chooses on A15 (NMI by default; Stripe optional). A saved
 * card, a renewal and a refund always go back to the gateway that took the original card.
 * Outside production, the test gateway stands in until the chosen gateway's keys are saved.
 */
final class PaymentGateways
{
    public const CHOICES = ['nmi', 'stripe'];

    private const SETTING = 'card_gateway';

    public function __construct(
        private readonly Container $container,
        private readonly IntegrationVault $vault,
        private readonly AuditLogger $audit,
    ) {}

    /** The gateway CNG has chosen for new card payments (nmi or stripe). */
    public function chosen(): string
    {
        $value = PlatformSetting::query()->find(self::SETTING)?->value['gateway'] ?? 'nmi';

        return in_array($value, self::CHOICES, true) ? $value : 'nmi';
    }

    public function choose(string $gateway, string $reason, User $actor): void
    {
        if (! in_array($gateway, self::CHOICES, true)) {
            throw new InvalidArgumentException('Choose NMI or Stripe.');
        }

        if ($this->vault->config($this->provider($gateway)) === null) {
            throw new InvalidArgumentException('Save and test the '.$this->provider($gateway)->label().' keys first.');
        }

        $from = $this->chosen();
        PlatformSetting::query()->updateOrCreate(['key' => self::SETTING], ['value' => ['gateway' => $gateway], 'updated_by' => $actor->id]);
        $this->audit->record('payments.gateway_chosen', 'platform', $reason, ['from' => $from, 'to' => $gateway], $actor);
    }

    /** For new cards. */
    public function active(): PaymentGateway
    {
        return $this->named($this->chosen());
    }

    /** For a saved card, renewal or refund: the gateway that took the original card. */
    public function named(string $name): PaymentGateway
    {
        if ($name === 'test') {
            return $this->container->make(FakeGateway::class);
        }

        $provider = $this->provider($name);

        if ($this->vault->config($provider) !== null) {
            return $this->container->make($name === 'stripe' ? StripeGateway::class : NmiGateway::class);
        }

        if (TestMode::standInsAllowed()) {
            return $this->container->make(FakeGateway::class);
        }

        throw IntegrationNotConfigured::for($provider);
    }

    /**
     * What the card form needs: which fields to show, and the public key.
     *
     * @return array{gateway: string, publicKey: string|null, ready: bool}
     */
    public function clientConfig(): array
    {
        try {
            $gateway = $this->active();
        } catch (IntegrationNotConfigured) {
            return ['gateway' => $this->chosen(), 'publicKey' => null, 'ready' => false];
        }

        return ['gateway' => $gateway->name(), 'publicKey' => $gateway->tokenizationKey(), 'ready' => true];
    }

    private function provider(string $name): Provider
    {
        return $name === 'stripe' ? Provider::Stripe : Provider::Nmi;
    }
}
