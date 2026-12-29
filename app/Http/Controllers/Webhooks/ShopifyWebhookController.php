<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Shopify\ShopifyClient;
use App\Domain\Shopify\ShopifyOrderSync;
use App\Domain\Shopify\ShopifyShipments;
use App\Support\Idempotency\InboundEventProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Shopify order webhooks (orders/paid, orders/updated, orders/canceled) and, from Sprint 29g,
 * package webhooks (fulfillments/create, fulfillments/update).
 * Verified by HMAC with the app's client secret; each event is processed once.
 */
final class ShopifyWebhookController
{
    public function __invoke(Request $request, ShopifyClient $shopify, ShopifyOrderSync $sync, ShopifyShipments $shipments, InboundEventProcessor $events): Response
    {
        $body = $request->getContent();

        if (! $shopify->signatureIsValid($body, (string) $request->header('X-Shopify-Hmac-Sha256'))) {
            return response('Invalid signature', 401);
        }

        $eventId = (string) ($request->header('X-Shopify-Event-Id') ?: $request->header('X-Shopify-Webhook-Id') ?: hash('sha256', $body));
        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            return response('Invalid body', 400);
        }

        $topic = strtolower((string) $request->header('X-Shopify-Topic'));

        $events->process('shopify', $eventId, $body, function () use ($sync, $shipments, $payload, $topic): void {
            str_starts_with($topic, 'fulfillments/') ? $shipments->applyFulfillment($payload) : $sync->apply($payload);
        }, $topic);

        return response('OK');
    }
}
