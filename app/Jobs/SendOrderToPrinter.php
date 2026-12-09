<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Commerce\Fulfilment;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Product;
use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Printing\PrintService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Creates the Lulu print job for a paid Books order. Never creates a second job for
 * an order that already has one. Problems are shown on A4 with Lulu's reason.
 */
final class SendOrderToPrinter implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public readonly int $orderId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    public function handle(PrintService $printer): void
    {
        $order = Order::query()->with('fulfilment')->find($this->orderId);
        $fulfilment = $order?->fulfilment;

        if ($order === null || ! $order->isPaid() || $fulfilment === null || $fulfilment->lulu_job_id !== null) {
            return;
        }

        $fulfilment->forceFill(['attempts' => $fulfilment->attempts + 1])->save();

        try {
            $jobId = $printer->createJob($order, Product::books());
        } catch (IntegrationNotConfigured $e) {
            $fulfilment->forceFill(['status' => Fulfilment::PROBLEM, 'problem' => $e->getMessage()])->save();

            return; // no point retrying until the keys are saved; A4 "Resend to Lulu" retries
        } catch (Throwable $e) {
            $fulfilment->forceFill(['status' => Fulfilment::PROBLEM, 'problem' => mb_substr($e->getMessage(), 0, 500)])->save();
            $this->retryLater();

            return;
        }

        $fulfilment->forceFill(['lulu_job_id' => $jobId, 'status' => Fulfilment::CREATED, 'problem' => null])->save();
    }

    private function retryLater(): void
    {
        if ($this->attempts() < $this->tries) {
            $this->release($this->backoff()[$this->attempts() - 1] ?? 7200);
        }
    }

    public function failed(?Throwable $e): void
    {
        Fulfilment::query()->where('order_id', $this->orderId)->update([
            'status' => Fulfilment::PROBLEM,
            'problem' => mb_substr((string) $e?->getMessage(), 0, 500),
        ]);
    }
}
