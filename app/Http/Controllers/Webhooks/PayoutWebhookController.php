<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutResult;
use App\Domain\Payouts\PayoutService;
use App\Support\Idempotency\InboundEventProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Payout status updates from Paymenture or PayQuicker.
 *
 * TO BE CONFIRMED against each provider's API documentation: the signature header and the
 * payload fields. Until then this accepts {id, reference, status: paid|failed, message} signed
 * as HMAC-SHA256 of the body with the saved webhook secret in "X-Signature".
 */
final class PayoutWebhookController
{
    public function __invoke(Request $request, string $provider, IntegrationVault $vault, PayoutService $payouts, InboundEventProcessor $events): Response
    {
        $body = $request->getContent();
        $secret = $vault->config(Provider::from($provider))?->get('webhook_secret') ?? '';
        $signature = strtolower((string) $request->header('X-Signature'));

        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $body, $secret), $signature)) {
            return response('Invalid signature', 401);
        }

        $data = json_decode($body, true);

        if (! is_array($data) || ! isset($data['id'], $data['reference'], $data['status'])) {
            return response('Invalid body', 400);
        }

        $events->process($provider, (string) $data['id'], $body, function () use ($data, $payouts): void {
            $payout = Payout::query()->where('provider_ref', (string) $data['reference'])->first();
            $status = (string) $data['status'];

            if ($payout !== null && in_array($status, ['paid', 'failed'], true)) {
                $payouts->settle($payout, new PayoutResult($status, (string) $data['reference'], (string) ($data['message'] ?? '')));
            }
        }, 'payout.'.(string) $data['status']);

        return response('OK');
    }
}
