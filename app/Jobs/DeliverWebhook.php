<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Webhooks\SafeUrl;
use App\Domain\Webhooks\WebhookDelivery;
use App\Domain\Webhooks\Webhooks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

/** Sends one webhook delivery: up to 6 tries over about 9 hours, then marked failed. */
final class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 6;

    public int $timeout = 30;

    /** @var list<int> */
    public array $backoff = [60, 300, 1800, 7200, 21600];

    public function __construct(public readonly int $deliveryId) {}

    public function handle(Http $http): void
    {
        $delivery = WebhookDelivery::query()->with('endpoint')->find($this->deliveryId);
        if ($delivery === null || $delivery->status === WebhookDelivery::DELIVERED || ! $delivery->endpoint->active) {
            return;
        }
        $endpoint = $delivery->endpoint;
        $delivery->increment('attempts');

        if (! SafeUrl::resolvesPublic($endpoint->url)) {
            $this->failAttempt($delivery, null, 'The address does not resolve to a public server.');
        }

        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $time = now()->getTimestamp();

        try {
            $response = $http->timeout(10)->withoutRedirecting()->withHeaders([
                'Content-Type' => 'application/json',
                'User-Agent' => 'CNG-Webhooks/1',
                'CNG-Event' => $delivery->event,
                'CNG-Delivery' => $delivery->event_id,
                'CNG-Signature' => Webhooks::signature($endpoint->secret, $time, $body),
            ])->withBody($body, 'application/json')->post($endpoint->url);
        } catch (ConnectionException $e) {
            $this->failAttempt($delivery, null, $e->getMessage());
        }

        if (! $response->successful()) {
            $this->failAttempt($delivery, $response->status(), $response->body());
        }

        $delivery->forceFill(['status' => WebhookDelivery::DELIVERED, 'response_status' => $response->status(), 'response_excerpt' => mb_substr($response->body(), 0, 300), 'delivered_at' => now()])->save();
        $endpoint->forceFill(['failing_since' => null])->save();
    }

    public function failed(?Throwable $e): void
    {
        $delivery = WebhookDelivery::query()->with('endpoint')->find($this->deliveryId);
        if ($delivery === null) {
            return;
        }
        $delivery->forceFill(['status' => WebhookDelivery::FAILED])->save();
        $delivery->endpoint->forceFill(['failing_since' => $delivery->endpoint->failing_since ?? now()])->save();
    }

    private function failAttempt(WebhookDelivery $delivery, ?int $status, string $excerpt): never
    {
        $delivery->forceFill(['status' => WebhookDelivery::RETRYING, 'response_status' => $status, 'response_excerpt' => mb_substr($excerpt, 0, 300)])->save();

        throw new RuntimeException('Webhook delivery '.$delivery->id.' not accepted'.($status === null ? '' : ' (HTTP '.$status.')'));
    }
}
