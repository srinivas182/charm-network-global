<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Exactly-once processing of inbound provider events (ADR-0007).
 *
 * The event is recorded first (unique provider + event id). A duplicate of an
 * already processed event is ignored; a failed event can be retried. The
 * handler runs inside a transaction together with the status change, so a
 * crash never leaves an event marked processed without its effects.
 */
final class InboundEventProcessor
{
    /**
     * @param  array<string, mixed>|string  $payload
     * @param  Closure(WebhookEvent): void  $handler
     * @return bool true when the handler ran now, false when it was a duplicate
     *
     * @throws Throwable when the handler fails (the event is kept as failed for retry)
     */
    public function process(string $provider, string $eventId, array|string $payload, Closure $handler, ?string $type = null): bool
    {
        $event = $this->record($provider, $eventId, $payload, $type);

        if ($event->status === WebhookEvent::STATUS_PROCESSED) {
            return false;
        }

        try {
            DB::transaction(function () use ($event, $handler): void {
                $locked = WebhookEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === WebhookEvent::STATUS_PROCESSED) {
                    return;
                }

                $handler($locked);

                $locked->forceFill([
                    'status' => WebhookEvent::STATUS_PROCESSED,
                    'attempts' => $locked->attempts + 1,
                    'processed_at' => now(),
                    'last_error' => null,
                ])->save();
            });
        } catch (Throwable $e) {
            $event->forceFill([
                'status' => WebhookEvent::STATUS_FAILED,
                'attempts' => $event->attempts + 1,
                'last_error' => mb_substr($e->getMessage(), 0, 2000),
            ])->save();

            throw $e;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>|string  $payload
     */
    private function record(string $provider, string $eventId, array|string $payload, ?string $type): WebhookEvent
    {
        $body = is_string($payload) ? $payload : (string) json_encode($payload);

        try {
            return WebhookEvent::query()->firstOrCreate(
                ['provider' => $provider, 'event_id' => $eventId],
                ['type' => $type, 'payload_hash' => hash('sha256', $body), 'status' => WebhookEvent::STATUS_PENDING],
            );
        } catch (QueryException) {
            // Lost a race with a concurrent delivery of the same event.
            return WebhookEvent::query()->where(['provider' => $provider, 'event_id' => $eventId])->firstOrFail();
        }
    }
}
