<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Paymenture;

use App\Domain\Payouts\PaymentureProvider;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\PayoutService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * After a Paymenture webhook: asks Paymenture for the payout's real status and settles it.
 * Paymenture does not sign its webhooks, so the body is only a prompt; the status always comes
 * from our own signed call, and must belong to the same CNG payout.
 */
final class CheckPaymenturePayout implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public readonly int $payoutId, public readonly string $transactionId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(PayoutProviders $providers, PayoutService $payouts): void
    {
        $payout = Payout::query()->with('batch')->find($this->payoutId);
        $provider = $providers->real('paymenture');

        if ($payout === null || $payout->batch->provider !== 'paymenture' || in_array($payout->status, [Payout::PAID, Payout::FAILED], true)
            || ! $provider instanceof PaymentureProvider || ! $provider->isReady()) {
            return;
        }

        $result = $provider->status($this->transactionId, $payout->id);

        if ($result->status !== Payout::SENT) {
            $payouts->settle($payout, $result);
        }
    }
}
