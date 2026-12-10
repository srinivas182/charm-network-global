<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Commerce\Order;
use App\Domain\Commerce\Refunds;
use App\Domain\Payments\Nmi\NmiGateway;
use App\Support\Idempotency\InboundEventProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * NMI webhooks for refunds, voids and chargebacks made outside the platform (NMI portal,
 * or the Shopify store's NMI account). Signature-checked; each event processed once.
 *
 * NMI sends {event_id, event_type, event_body: {transaction_id, order_id, …}}. Clothing
 * chargebacks are matched to Shopify orders by transaction id once the Shopify order sync
 * stores it (Week 5, with William's NMI account details).
 */
final class NmiWebhookController
{
    public function __invoke(Request $request, NmiGateway $nmi, Refunds $refunds, InboundEventProcessor $events): Response
    {
        $body = $request->getContent();

        if (! $nmi->signatureIsValid($body, (string) $request->header('Webhook-Signature'))) {
            return response('Invalid signature', 401);
        }

        $event = json_decode($body, true);

        if (! is_array($event) || ! isset($event['event_id'], $event['event_type'])) {
            return response('Invalid body', 400);
        }

        $type = (string) $event['event_type'];
        $data = (array) ($event['event_body'] ?? []);
        $transaction = (string) ($data['transaction_id'] ?? '');

        $events->process('nmi', (string) $event['event_id'], $body, function () use ($type, $transaction, $data, $refunds): void {
            $order = $transaction === '' ? null : Order::query()->where(['gateway' => 'nmi', 'provider_transaction_id' => $transaction])->first();

            if ($order === null) {
                return;
            }

            if (str_contains($type, 'chargeback')) {
                $refunds->chargeback($order, 'nmi', (string) ($data['chargeback_id'] ?? $transaction), 'NMI chargeback'.(isset($data['reason']) ? ': '.$data['reason'] : ''));
            } elseif ((str_contains($type, 'refund') || str_contains($type, 'void')) && str_contains($type, 'success') && $order->status === Order::STATUS_PAID) {
                $refunds->refund($order, 'Refunded in the NMI portal', null, atGateway: false);
            }
        }, $type);

        return response('OK');
    }
}
