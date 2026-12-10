<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Commerce\Order;
use App\Domain\Tax\TaxService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Voids a refunded or charged-back order's tax record. Safe to repeat. */
final class VoidOrderTax implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public function __construct(public readonly int $orderId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600, 10800];
    }

    public function handle(TaxService $tax): void
    {
        $order = Order::query()->find($this->orderId);

        if ($order === null || ! in_array($order->tax_status, ['committed', 'void_failed'], true)) {
            return;
        }

        try {
            $tax->void($order);
        } catch (Throwable) {
            $order->forceFill(['tax_status' => 'void_failed'])->save();

            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff()[$this->attempts() - 1] ?? 10800);
            }

            return;
        }

        $order->forceFill(['tax_status' => 'voided'])->save();
    }
}
