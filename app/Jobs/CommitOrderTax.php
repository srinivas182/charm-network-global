<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Commerce\Order;
use App\Domain\Tax\TaxService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Records a paid Books order with Avalara for tax returns. Retried with back-off;
 * re-running is safe because the order reference is the document code.
 */
final class CommitOrderTax implements ShouldQueue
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
        $order = Order::query()->with('items')->find($this->orderId);

        if ($order === null || ! $order->isPaid() || $order->tax_status === 'committed' || ! $order->hasBooks()) {
            return;
        }

        try {
            $code = $tax->commit($order);
        } catch (Throwable) {
            $order->forceFill(['tax_status' => 'failed'])->save();

            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff()[$this->attempts() - 1] ?? 10800);
            }

            return;
        }

        $order->forceFill(['tax_status' => 'committed', 'tax_document_code' => $code])->save();
    }

    public function failed(?Throwable $e): void
    {
        Order::query()->whereKey($this->orderId)->update(['tax_status' => 'failed']);
    }
}
