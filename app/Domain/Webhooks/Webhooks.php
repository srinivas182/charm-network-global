<?php

declare(strict_types=1);

namespace App\Domain\Webhooks;

use App\Domain\Api\ApiResources;
use App\Domain\Members\Member;
use App\Jobs\DeliverWebhook;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Outgoing webhooks (A24). Each event is stored once per subscribed endpoint and sent by a queued
 * job with retries, so the action that caused it never waits for CNG's tools (CLAUDE.md rule 8).
 *
 * Every request carries: CNG-Event, CNG-Delivery (the event id; the same on retries, so receivers
 * can ignore duplicates) and CNG-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of "t.body">.
 */
final class Webhooks
{
    public const VERSION = '2027-03-24';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Queues an event for every active endpoint that subscribed to it. Cheap when nobody has.
     *
     * @param  array<string, mixed>  $data
     */
    public function emit(WebhookEvent $event, array $data, ?Member $member = null): int
    {
        $endpoints = WebhookEndpoint::query()->where('active', true)->get()->filter(fn (WebhookEndpoint $e): bool => in_array($event->value, $e->events, true));
        if ($endpoints->isEmpty()) {
            return 0;
        }

        $eventId = (string) Str::uuid();
        foreach ($endpoints as $endpoint) {
            $payload = ['id' => $eventId, 'type' => $event->value, 'version' => self::VERSION, 'created_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
                'data' => $data + ($member === null ? [] : ['member' => ApiResources::member($member, $endpoint->include_contact)])];
            $delivery = $endpoint->deliveries()->create(['event_id' => $eventId, 'event' => $event->value, 'payload' => $payload]);
            DeliverWebhook::dispatch($delivery->id)->afterCommit();
        }

        return $endpoints->count();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{endpoint: WebhookEndpoint, secret: string|null} the secret is returned only when it is new
     */
    public function save(?WebhookEndpoint $endpoint, array $input, User $actor): array
    {
        $name = mb_substr(trim(is_string($input['name'] ?? null) ? $input['name'] : ''), 0, 80);
        $url = trim(is_string($input['url'] ?? null) ? $input['url'] : '');
        $events = array_values(array_intersect(WebhookEvent::values(), is_array($input['events'] ?? null) ? $input['events'] : []));
        if ($name === '' || $events === []) {
            throw new InvalidArgumentException('Give the endpoint a name and choose at least one event.');
        }
        SafeUrl::assert($url);

        $values = ['name' => $name, 'url' => $url, 'events' => $events, 'include_contact' => (bool) ($input['include_contact'] ?? false), 'active' => (bool) ($input['active'] ?? true)];
        $secret = null;
        if ($endpoint === null) {
            $secret = 'whsec_'.bin2hex(random_bytes(24));
            $endpoint = WebhookEndpoint::query()->create($values + ['secret' => $secret, 'created_by' => $actor->id]);
            $this->audit->record('webhooks.endpoint_created', $endpoint, 'Webhook endpoint added: '.$name, ['url' => $url, 'events' => $events, 'contact' => $values['include_contact']], $actor);
        } else {
            $endpoint->fill($values)->save();
            $this->audit->record('webhooks.endpoint_updated', $endpoint, 'Webhook endpoint changed: '.$name, ['url' => $url, 'events' => $events, 'contact' => $values['include_contact'], 'active' => $values['active']], $actor);
        }

        return ['endpoint' => $endpoint, 'secret' => $secret];
    }

    public function rotateSecret(WebhookEndpoint $endpoint, User $actor): string
    {
        $secret = 'whsec_'.bin2hex(random_bytes(24));
        $endpoint->forceFill(['secret' => $secret])->save();
        $this->audit->record('webhooks.secret_rotated', $endpoint, 'Signing secret replaced', [], $actor);

        return $secret;
    }

    public function delete(WebhookEndpoint $endpoint, string $reason, User $actor): void
    {
        $this->audit->record('webhooks.endpoint_deleted', $endpoint, $reason, ['url' => $endpoint->url], $actor);
        $endpoint->delete();
    }

    /** Sends a "ping" event to one endpoint, to check it is set up. */
    public function test(WebhookEndpoint $endpoint, User $actor): WebhookDelivery
    {
        $eventId = (string) Str::uuid();
        $delivery = $endpoint->deliveries()->create(['event_id' => $eventId, 'event' => 'ping', 'payload' => [
            'id' => $eventId, 'type' => 'ping', 'version' => self::VERSION, 'created_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'data' => ['message' => 'Test event from Charm Network Global'],
        ]]);
        $this->audit->record('webhooks.test_sent', $endpoint, 'Test event sent', [], $actor);
        DeliverWebhook::dispatch($delivery->id);

        return $delivery;
    }

    /** Sends a delivery again (same event id, so the receiver can recognise it). */
    public function resend(WebhookDelivery $delivery, User $actor): void
    {
        $delivery->forceFill(['status' => WebhookDelivery::PENDING])->save();
        $this->audit->record('webhooks.resent', $delivery->endpoint, 'Delivery resent', ['delivery' => $delivery->id, 'event' => $delivery->event], $actor);
        DeliverWebhook::dispatch($delivery->id);
    }

    /** The CNG-Signature header for a body sent at a time. */
    public static function signature(string $secret, int $timestamp, string $body): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
