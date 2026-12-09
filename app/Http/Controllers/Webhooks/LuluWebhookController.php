<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domain\Commerce\Fulfilment;
use App\Domain\Printing\LuluClient;
use App\Notifications\BookShipped;
use App\Support\Idempotency\InboundEventProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Lulu print job status updates (PRINT_JOB_STATUS_CHANGED), signed with the client secret.
 */
final class LuluWebhookController
{
    public function __invoke(Request $request, LuluClient $lulu, InboundEventProcessor $events): Response
    {
        $body = $request->getContent();

        if (! $lulu->signatureIsValid($body, (string) $request->header('Lulu-HMAC-SHA256'))) {
            return response('Invalid signature', 401);
        }

        $decoded = json_decode($body, true);
        $job = is_array($decoded) ? ($decoded['data'] ?? null) : null;

        if (! is_array($job) || ! isset($job['id'])) {
            return response('OK'); // other topics or test pings
        }

        $status = (string) ($job['status']['name'] ?? 'CREATED');
        $eventId = hash('sha256', $job['id'].'|'.$status.'|'.($job['status']['changed'] ?? ''));

        $events->process('lulu', $eventId, $body, function () use ($job, $status): void {
            $fulfilment = Fulfilment::query()->with('order.member.user')->where('lulu_job_id', (string) $job['id'])->first();

            if ($fulfilment === null) {
                return;
            }

            $tracking = $job['line_items'][0]['tracking_urls'][0] ?? null;
            $messages = $job['status']['messages'] ?? [];
            $mapped = Fulfilment::fromLulu($status);
            $wasShipped = $fulfilment->status === Fulfilment::SHIPPED;

            $fulfilment->forceFill([
                'status' => $mapped,
                'tracking_url' => is_string($tracking) ? $tracking : $fulfilment->tracking_url,
                'problem' => $mapped === Fulfilment::PROBLEM ? mb_substr((string) json_encode($messages), 0, 500) : null,
            ])->save();

            if ($mapped === Fulfilment::SHIPPED && ! $wasShipped) {
                $fulfilment->order->member?->user->notify(new BookShipped($fulfilment->order->reference, $fulfilment->tracking_url));
            }
        }, 'PRINT_JOB_STATUS_CHANGED');

        return response('OK');
    }
}
