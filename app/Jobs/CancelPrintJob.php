<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Commerce\Fulfilment;
use App\Domain\Printing\PrintService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Tries to stop printing a refunded order. If it is too late, A4 shows it for follow-up. */
final class CancelPrintJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $orderId) {}

    public function handle(PrintService $printer): void
    {
        $fulfilment = Fulfilment::query()->where('order_id', $this->orderId)->first();

        if ($fulfilment === null || in_array($fulfilment->status, [Fulfilment::SHIPPED, Fulfilment::CANCELLED], true)) {
            return;
        }

        if ($fulfilment->lulu_job_id === null) {
            $fulfilment->forceFill(['status' => Fulfilment::CANCELLED, 'problem' => null])->save();

            return;
        }

        try {
            $cancelled = $printer->cancel($fulfilment->lulu_job_id);
        } catch (Throwable) {
            $cancelled = false;
        }

        $fulfilment->forceFill($cancelled
            ? ['status' => Fulfilment::CANCELLED, 'problem' => null]
            : ['problem' => 'Order refunded, but the print job could not be cancelled (already printing?). Check it at Lulu.'])->save();
    }
}
