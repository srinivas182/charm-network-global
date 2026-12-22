<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Paymenture;

use App\Domain\Payouts\PaymentureProvider;
use App\Domain\Payouts\PayoutAccount;
use App\Domain\Payouts\PayoutProviders;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sets the member up in Paymenture as soon as they link their account, so the first payout is quick. */
final class EnsurePaymentureUser implements ShouldQueue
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
        $provider = $providers->real('paymenture');

        if ($account === null || $account->replaced_at !== null || $account->provider_token !== null || $account->provider !== 'paymenture'
            || ! $provider instanceof PaymentureProvider || ! $provider->isReady()) {
            return;
        }

        $provider->ensureUser($account);
    }
}
