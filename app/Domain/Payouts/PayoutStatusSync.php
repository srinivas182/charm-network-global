<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use Throwable;

/** Hourly: reads back the status of payouts still "sent" (PayQuicker and Paymenture) and settles them (paid, or failed and returned). */
final class PayoutStatusSync
{
    public function __construct(private readonly PayoutProviders $providers, private readonly PayoutService $payouts) {}

    public function run(): int
    {
        return $this->payQuicker() + $this->paymenture();
    }

    private function payQuicker(): int
    {
        $provider = $this->providers->real('payquicker');

        if (! $provider instanceof PayQuickerProvider || ! $provider->isReady()) {
            return 0;
        }

        $changed = 0;

        Payout::query()->where('status', Payout::SENT)->whereNotNull('provider_ref')->where('provider_ref', 'like', 'pmnt-%')
            ->whereHas('batch', fn ($q) => $q->where('provider', 'payquicker'))
            ->chunkById(200, function ($payouts) use ($provider, &$changed): void {
                foreach ($payouts as $payout) {
                    try {
                        $result = $provider->status((string) $payout->provider_ref);
                    } catch (Throwable $e) {
                        report($e);

                        continue;
                    }

                    if ($result->status !== Payout::SENT) {
                        $this->payouts->settle($payout, $result);
                        $changed++;
                    }
                }
            });

        return $changed;
    }

    /** Sprint 24e · the fallback when a Paymenture webhook is missed. */
    private function paymenture(): int
    {
        $provider = $this->providers->real('paymenture');

        if (! $provider instanceof PaymentureProvider || ! $provider->isReady()) {
            return 0;
        }

        $changed = 0;

        Payout::query()->where('status', Payout::SENT)->whereNotNull('provider_ref')
            ->whereHas('batch', fn ($q) => $q->where('provider', 'paymenture'))
            ->chunkById(200, function ($payouts) use ($provider, &$changed): void {
                foreach ($payouts as $payout) {
                    try {
                        $result = $provider->status((string) $payout->provider_ref, $payout->id);
                    } catch (Throwable $e) {
                        report($e);

                        continue;
                    }

                    if ($result->status !== Payout::SENT) {
                        $this->payouts->settle($payout, $result);
                        $changed++;
                    }
                }
            });

        return $changed;
    }
}
