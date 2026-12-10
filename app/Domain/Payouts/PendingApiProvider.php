<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Integrations\ConnectionTester;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Integrations\TestResult;

/**
 * Paymenture and PayQuicker. Keys, funding, batches, the member portal link and webhooks are
 * all in place; the provider's own payout API call is completed from its API documentation,
 * which CNG is obtaining (TO BE CONFIRMED). Until then this adapter refuses to send, so no
 * payout is ever reported as paid when it was not.
 */
abstract class PendingApiProvider implements ConnectionTester, PayoutProvider
{
    public function __construct(protected readonly IntegrationVault $vault) {}

    abstract protected function provider(): Provider;

    public function name(): string
    {
        return $this->provider()->value;
    }

    public function send(Payout $payout, PayoutAccount $account): PayoutResult
    {
        return new PayoutResult('failed', null, $this->provider()->label().' API connection is not completed yet (awaiting API documentation).');
    }

    public function portalUrl(): ?string
    {
        $url = $this->vault->config($this->provider())?->get('portal_url') ?? '';

        return str_starts_with($url, 'https://') ? $url : null;
    }

    public function isReady(): bool
    {
        return false;
    }

    public function test(IntegrationConfig $config): TestResult
    {
        if (! str_starts_with($config->get('api_base_url'), 'https://')) {
            return TestResult::failed('The API address must start with https://.');
        }

        return TestResult::failed('Keys saved safely. The final step, sending payouts through '.$this->provider()->label().'\'s API, is completed by MCS from its API documentation. Until then, sandbox payouts use the built-in test provider.');
    }
}
