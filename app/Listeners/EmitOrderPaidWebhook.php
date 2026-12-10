<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Api\ApiResources;
use App\Domain\Commerce\Events\BooksOrderPaid;
use App\Domain\Webhooks\WebhookEvent;
use App\Domain\Webhooks\Webhooks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/** Sends order.paid to CNG's own tools after a Books order is paid. */
final class EmitOrderPaidWebhook implements ShouldQueue, ShouldQueueAfterCommit
{
    public function __construct(private readonly Webhooks $webhooks) {}

    public function handle(BooksOrderPaid $event): void
    {
        $order = $event->order->fresh() ?? $event->order;
        $this->webhooks->emit(WebhookEvent::OrderPaid, ['order' => ApiResources::order($order), 'restart' => $event->restart], $order->member);
    }
}
