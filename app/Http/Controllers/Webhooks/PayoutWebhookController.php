<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Payouts\Paymenture\CheckPaymenturePayout;
use App\Domain\Payouts\Payout;
use App\Domain\Payouts\PayoutResult;
use App\Domain\Payouts\PayoutService;
use App\Support\Idempotency\InboundEventProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Payout status updates.
 *
 * Paymenture (Sprint 24e): POST {type: "payout", transactionId, externalTransactionId, status, …}.
 * Paymenture does not sign webhooks, so nothing in the body is trusted: a matching payout of ours
 * is checked back with Paymenture on the queue (CheckPaymenturePayout) and settled from that answer.
 *
 * Other providers: {id, reference, status: paid|failed, message}, HMAC-SHA256 of the body with the
 * saved webhook secret in "X-Signature". PayQuicker statuses are read back hourly instead.
 */
final class PayoutWebhookController
{
    public function __invoke(Request $request, string $provider, IntegrationVault $vault, PayoutService $payouts, InboundEventProcessor $events): Response
    {
        $body = $request->getContent();

        if ($provider === 'paymenture') {
            return $this->paymenture($body, $events);
        }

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

    private function paymenture(string $body, InboundEventProcessor $events): Response
    {
        $data = json_decode($body, true);
        $transactionId = is_array($data) ? ($data['transactionId'] ?? null) : null;
        $reference = is_array($data) ? ($data['externalTransactionId'] ?? null) : null;

        if (! is_string($transactionId) || $transactionId === '' || strlen($transactionId) > 128 || ! is_string($reference)) {
            return response('Invalid body', 400);
        }

        // Only our own payouts ("cng-payout-<id>"); anything else is acknowledged and ignored.
        if (preg_match('/^cng-payout-(\d{1,18})$/', $reference, $m) !== 1 || ! Payout::query()->whereKey((int) $m[1])->exists()) {
            return response('OK');
        }

        $payoutId = (int) $m[1];
        $status = is_string($data['status'] ?? null) ? mb_substr($data['status'], 0, 30) : 'update';

        $events->process('paymenture', $transactionId.':'.$status, $body, function () use ($payoutId, $transactionId): void {
            CheckPaymenturePayout::dispatch($payoutId, $transactionId)->afterCommit();
        }, 'payout.'.$status);

        return response('OK');
    }
}
