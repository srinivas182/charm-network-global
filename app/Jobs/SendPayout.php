<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\PayoutResult;
use App\Domain\Payouts\PayoutService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Sends one approved payout to the provider. A payout is never sent twice. */
final class SendPayout implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public readonly int $payoutId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 600, 3600];
    }

    public function handle(PayoutProviders $providers, PayoutService $payouts): void
    {
        $payout = Payout::query()->with('account')->find($this->payoutId);

        if ($payout === null || $payout->status !== Payout::PENDING) {
            return;
        }

        $payout->forceFill(['attempts' => $payout->attempts + 1])->save();

        try {
            $result = $providers->active()->send($payout, $payout->account);
        } catch (Throwable $e) {
            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff()[$this->attempts() - 1] ?? 3600);

                return;
            }

            $result = new PayoutResult('failed', null, $e->getMessage());
        }

        $payouts->settle($payout, $result);
    }
}
