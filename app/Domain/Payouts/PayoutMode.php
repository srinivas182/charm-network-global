<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Support\TestMode;

/**
 * Sprint 28a · which kind of money the payout screens are showing, so members and staff always know:
 *  - "test":    the chosen provider is not connected yet; payouts and the Paymenture wallet are simulated.
 *  - "sandbox": the provider's sandbox keys are active (Paymenture sandbox, no real money).
 *  - "live":    real money.
 *  - "off":     not connected and test stand-ins are not allowed (production after go-live).
 */
final class PayoutMode
{
    public const TEST = 'test';

    public const SANDBOX = 'sandbox';

    public const LIVE = 'live';

    public const OFF = 'off';

    public function __construct(private readonly PayoutProviders $providers, private readonly IntegrationVault $vault) {}

    public function current(): string
    {
        $provider = Provider::from($this->providers->chosen());

        if ($this->vault->config($provider) !== null && $this->providers->real($this->providers->chosen())->isReady()) {
            return $this->vault->mode($provider) === Mode::Live ? self::LIVE : self::SANDBOX;
        }

        return TestMode::standInsAllowed() ? self::TEST : self::OFF;
    }
}
