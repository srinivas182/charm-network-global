<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Settings\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\TestMode;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Which provider pays members: Paymenture (default) or PayQuicker, chosen on A15.
 */
final class PayoutProviders
{
    public const CHOICES = ['paymenture', 'payquicker'];

    private const SETTING = 'payout_provider';

    public function __construct(
        private readonly Container $container,
        private readonly IntegrationVault $vault,
        private readonly AuditLogger $audit,
    ) {}

    public function chosen(): string
    {
        $value = PlatformSetting::query()->find(self::SETTING)?->value['provider'] ?? 'paymenture';

        return in_array($value, self::CHOICES, true) ? $value : 'paymenture';
    }

    public function choose(string $provider, string $reason, User $actor): void
    {
        if (! in_array($provider, self::CHOICES, true)) {
            throw new InvalidArgumentException('Choose Paymenture or PayQuicker.');
        }

        $from = $this->chosen();
        PlatformSetting::query()->updateOrCreate(['key' => self::SETTING], ['value' => ['provider' => $provider], 'updated_by' => $actor->id]);
        $this->audit->record('payouts.provider_chosen', 'platform', $reason, ['from' => $from, 'to' => $provider], $actor);
    }

    /** The provider that sends payouts now: the chosen one when connected, else the test provider outside production. */
    public function active(): PayoutProvider
    {
        $real = $this->real($this->chosen());

        if ($this->vault->config(Provider::from($this->chosen())) !== null && $real->isReady()) {
            return $real;
        }

        if (TestMode::standInsAllowed()) {
            return $this->container->make(TestPayoutProvider::class);
        }

        throw IntegrationNotConfigured::for(Provider::from($this->chosen()));
    }

    /** Member portal button: the chosen provider's portal address, if saved. */
    public function portalUrl(): ?string
    {
        return $this->real($this->chosen())->portalUrl();
    }

    public function real(string $name): PendingApiProvider
    {
        return $this->container->make($name === 'payquicker' ? PayQuickerProvider::class : PaymentureProvider::class);
    }
}
