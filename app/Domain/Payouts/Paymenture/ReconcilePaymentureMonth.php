<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Paymenture;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sprint 29c · Runs the monthly Paymenture payout check (A12) on the queue, with retries. */
final class ReconcilePaymentureMonth implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $month) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 600];
    }

    public function handle(PaymentureReconciliation $reconciliation): void
    {
        $reconciliation->run($this->month);
    }
}
