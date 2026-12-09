<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Commerce\Events\BooksOrderPaid;
use App\Domain\Cycles\CycleEngine;
use App\Jobs\CommitOrderTax;
use App\Jobs\SendOrderToPrinter;

/**
 * What happens after a Books order is paid (A4): the member's cycle is covered (or the
 * member activated / restarted), and tax commit and printing are queued. Checkout never
 * waits for Avalara or Lulu (rule 8).
 */
final class BooksOrders
{
    public function __construct(private readonly CycleEngine $cycles) {}

    public function afterPaid(Order $order): void
    {
        if (! $order->isPaid() || ! $order->hasBooks() || $order->member === null) {
            return;
        }

        $restart = $order->member->isDormant();
        $this->cycles->recordBooksPurchase($order->member, $order);

        Fulfilment::query()->firstOrCreate(['order_id' => $order->id]);

        CommitOrderTax::dispatch($order->id)->afterCommit();
        SendOrderToPrinter::dispatch($order->id)->afterCommit();

        BooksOrderPaid::dispatch($order, $restart);
    }
}
