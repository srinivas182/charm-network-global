<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Shopify\ShopifyClient;
use App\Domain\Shopify\ShopifyOrderSync;
use App\Support\Idempotency\InboundEventProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Shopify order webhooks (orders/paid, orders/updated, orders/cancelled).
 * Verified by HMAC with the app's client secret; each event is processed once.
 */
final class ShopifyWebhookController
{
    public function __invoke(Request $request, ShopifyClient $shopify, ShopifyOrderSync $sync, InboundEventProcessor $events): Response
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

        $events->process('shopify', $eventId, $body, function () use ($sync, $payload): void {
            $sync->apply($payload);
        }, (string) $request->header('X-Shopify-Topic'));

        return response('OK');
    }
}
