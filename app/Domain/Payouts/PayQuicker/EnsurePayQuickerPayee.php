<?php

declare(strict_types=1);

namespace App\Domain\Payouts\PayQuicker;

use App\Domain\Payouts\PayoutAccount;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\PayQuickerProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sets the member up as a PayQuicker payee as soon as they link their account, so the first payout is quick. */
final class EnsurePayQuickerPayee implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $accountId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [120, 1800];
    }

    public function handle(PayoutProviders $providers): void
    {
        $account = PayoutAccount::query()->find($this->accountId);
        $provider = $providers->real('payquicker');

        if ($account === null || $account->replaced_at !== null || $account->provider_token !== null || $account->provider !== 'payquicker'
            || ! $provider instanceof PayQuickerProvider || ! $provider->isReady()) {
            return;
        }

        $provider->ensurePayee($account);
    }
}
