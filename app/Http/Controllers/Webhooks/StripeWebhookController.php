<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Commerce\Order;
use App\Domain\Commerce\Refunds;
use App\Domain\Payments\Stripe\StripeGateway;
use App\Support\Idempotency\InboundEventProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Stripe events: charge.refunded (refunds made in the Stripe dashboard) and
 * charge.dispute.created (chargebacks). Signature-checked; each event processed once.
 */
final class StripeWebhookController
{
    public function __invoke(Request $request, StripeGateway $stripe, Refunds $refunds, InboundEventProcessor $events): Response
    {
        $body = $request->getContent();

        if (! $stripe->signatureIsValid($body, (string) $request->header('Stripe-Signature'))) {
            return response('Invalid signature', 401);
        }

        $event = json_decode($body, true);

        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            return response('Invalid body', 400);
        }

        $object = (array) ($event['data']['object'] ?? []);
        $intent = (string) ($object['payment_intent'] ?? '');

        $events->process('stripe', (string) $event['id'], $body, function () use ($event, $object, $intent, $refunds): void {
            $order = $intent === '' ? null : Order::query()->where(['gateway' => 'stripe', 'provider_transaction_id' => $intent])->first();

            if ($order === null) {
                return;
            }

            if ($event['type'] === 'charge.dispute.created') {
                $refunds->chargeback($order, 'stripe', (string) ($object['id'] ?? $event['id']), 'Stripe dispute: '.($object['reason'] ?? 'unknown reason'));
            } elseif ($event['type'] === 'charge.refunded' && ($object['refunded'] ?? false) === true && $order->status === Order::STATUS_PAID) {
                $refunds->refund($order, 'Refunded in the Stripe dashboard', null, atGateway: false);
            }
        }, (string) $event['type']);

        return response('OK');
    }
}
