<?php

declare(strict_types=1);

namespace App\Domain\Api;

use App\Domain\Webhooks\WebhookEvent;
use App\Domain\Webhooks\Webhooks;

/**
 * The published description of API v1 (OpenAPI 3.1, served at /api/v1/openapi.json) and the
 * developer page. One source, so the documentation cannot drift from what is built.
 */
final class ApiSpec
{
    /** @return list<array{path: string, scope: string|null, summary: string, filters: array<string, string>, schema: string|null, list: bool}> */
    public static function endpoints(): array
    {
        $paging = ['after' => 'Return records with an id greater than this (use "next_after" from the previous page).', 'limit' => 'Records per page, 1 to 200 (default 100).'];

        return [
            ['path' => '/me', 'scope' => null, 'summary' => 'The key you are using: name, permissions, and expiry. Use it to check a connection.', 'filters' => [], 'schema' => null, 'list' => false],
            ['path' => '/members', 'scope' => 'members.read', 'summary' => 'Members. Email and mobile are included only for keys with members.contact.', 'filters' => ['status' => 'pending, active, dormant, cancelled, or forfeited', 'sponsor_id' => 'Only members enrolled by this member', 'updated_since' => 'ISO 8601 time'] + $paging, 'schema' => 'Member', 'list' => true],
            ['path' => '/members/{id}', 'scope' => 'members.read', 'summary' => 'One member by ID.', 'filters' => [], 'schema' => 'Member', 'list' => false],
            ['path' => '/orders', 'scope' => 'orders.read', 'summary' => 'Books orders (clothing orders stay in Shopify).', 'filters' => ['member_id' => 'One member\'s orders', 'status' => 'pending, paid, failed, voided, refunded, or charged_back', 'since' => 'Created at or after (ISO 8601)'] + $paging, 'schema' => 'Order', 'list' => true],
            ['path' => '/commissions', 'scope' => 'commissions.read', 'summary' => 'Commission ledger lines. The ledger is append-only: corrections are new lines that reverse earlier ones (reverses_id).', 'filters' => ['member_id' => 'One member\'s lines', 'kind' => 'books, clothing, reversal, payout, payout_return, chargeback_fee…', 'since' => 'Earned at or after (ISO 8601)'] + $paging, 'schema' => 'Commission', 'list' => true],
            ['path' => '/cycles', 'scope' => 'cycles.read', 'summary' => 'Members\' 30-day cycles.', 'filters' => ['member_id' => 'One member\'s cycles', 'since' => 'Starting on or after (date)'] + $paging, 'schema' => 'Cycle', 'list' => true],
            ['path' => '/payouts', 'scope' => 'payouts.read', 'summary' => 'Payouts to members.', 'filters' => ['member_id' => 'One member\'s payouts', 'status' => 'pending, sent, paid, or failed', 'since' => 'Created at or after (ISO 8601)'] + $paging, 'schema' => 'Payout', 'list' => true],
            ['path' => '/events', 'scope' => 'events.read', 'summary' => 'Published and cancelled events (never meeting links or check-in codes).', 'filters' => ['member_id' => 'Events hosted by this member', 'status' => 'published or cancelled', 'since' => 'Starting at or after (ISO 8601)'] + $paging, 'schema' => 'Event', 'list' => true],
        ];
    }

    /** @return array<string, array<string, string>> field => type, per record */
    public static function schemas(): array
    {
        return [
            'Member' => ['id' => 'integer', 'username' => 'string|null', 'name' => 'string', 'sponsor_id' => 'integer|null', 'status' => 'string', 'annual_plan' => 'string|null', 'language' => 'string (en, es)', 'link' => 'string (personal link)', 'joined_at' => 'time|null', 'activated_at' => 'time|null', 'dormant_at' => 'time|null', 'restart_deadline' => 'date|null', 'updated_at' => 'time', 'email' => 'string (members.contact only)', 'mobile' => 'string, E.164 (members.contact only)'],
            'Order' => ['id' => 'integer', 'reference' => 'string', 'member_id' => 'integer|null', 'source' => 'string (join, one_time, autoship)', 'status' => 'string', 'books_quantity' => 'integer', 'subtotal_cents' => 'integer', 'shipping_cents' => 'integer', 'tax_cents' => 'integer', 'total_cents' => 'integer', 'currency' => 'string', 'paid_at' => 'time|null', 'refunded_at' => 'time|null', 'created_at' => 'time'],
            'Commission' => ['id' => 'integer', 'member_id' => 'integer', 'kind' => 'string', 'level' => 'integer|null', 'source_ref' => 'string|null', 'buyer_member_id' => 'integer|null', 'rule' => 'string (plain-language reason)', 'gross_cents' => 'integer', 'net_cents' => 'integer', 'plan_version' => 'integer', 'reverses_id' => 'integer|null', 'earned_at' => 'time', 'release_at' => 'time (end of the 13-day hold)'],
            'Cycle' => ['id' => 'integer', 'member_id' => 'integer', 'number' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'has_books' => 'boolean', 'clothing_cents' => 'integer', 'cp_rank' => 'integer|null', 'closed_at' => 'time|null'],
            'Payout' => ['id' => 'integer', 'batch_id' => 'integer', 'member_id' => 'integer', 'amount_cents' => 'integer', 'status' => 'string', 'created_at' => 'time', 'updated_at' => 'time'],
            'Event' => ['id' => 'integer', 'title' => 'string', 'description' => 'string', 'kind' => 'string (online, in_person)', 'language' => 'string', 'host_member_id' => 'integer|null', 'by_cng' => 'boolean', 'starts_at' => 'time', 'minutes' => 'integer', 'capacity' => 'integer|null', 'status' => 'string', 'has_replay' => 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    public static function openApi(): array
    {
        $type = fn (string $t): array => match (true) {
            str_starts_with($t, 'integer') => ['type' => str_contains($t, 'null') ? ['integer', 'null'] : 'integer'],
            str_starts_with($t, 'boolean') => ['type' => 'boolean'],
            str_starts_with($t, 'time') => ['type' => str_contains($t, 'null') ? ['string', 'null'] : 'string', 'format' => 'date-time'],
            str_starts_with($t, 'date') => ['type' => str_contains($t, 'null') ? ['string', 'null'] : 'string', 'format' => 'date'],
            default => ['type' => str_contains($t, 'null') ? ['string', 'null'] : 'string', 'description' => $t],
        };
        $schemas = [];
        foreach (self::schemas() as $name => $fields) {
            $schemas[$name] = ['type' => 'object', 'properties' => array_map($type, $fields)];
        }
        $schemas['Error'] = ['type' => 'object', 'properties' => ['error' => ['type' => 'object', 'properties' => ['code' => ['type' => 'string'], 'message' => ['type' => 'string']]]]];

        $paths = [];
        foreach (self::endpoints() as $e) {
            $params = [];
            foreach ($e['filters'] as $name => $description) {
                $params[] = ['name' => $name, 'in' => 'query', 'required' => false, 'description' => $description, 'schema' => ['type' => in_array($name, ['after', 'limit', 'member_id', 'sponsor_id'], true) ? 'integer' : 'string']];
            }
            if (str_contains($e['path'], '{id}')) {
                $params[] = ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']];
            }
            $item = $e['schema'] === null ? ['type' => 'object'] : ['$ref' => '#/components/schemas/'.$e['schema']];
            $body = $e['list'] ? ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => $item], 'next_after' => ['type' => ['integer', 'null']]]] : ['type' => 'object', 'properties' => ['data' => $item]];
            $paths[$e['path']] = ['get' => [
                'summary' => $e['summary'],
                'description' => $e['scope'] === null ? 'Any key.' : 'Needs the "'.$e['scope'].'" permission.',
                'parameters' => $params,
                'responses' => [
                    '200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => $body]]],
                    '401' => ['description' => 'Missing, wrong, expired, or revoked key', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]],
                    '403' => ['description' => 'The key lacks the permission', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]],
                    '429' => ['description' => 'More than 120 requests a minute; see Retry-After', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]],
                ],
            ]];
        }

        $webhooks = [];
        foreach (WebhookEvent::cases() as $event) {
            $webhooks[$event->value] = ['post' => ['summary' => $event->label(), 'description' => 'Headers: CNG-Event, CNG-Delivery (event id), CNG-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of "t.body" with your signing secret>.', 'requestBody' => ['content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'format' => 'uuid'], 'type' => ['type' => 'string'], 'version' => ['type' => 'string'], 'created_at' => ['type' => 'string', 'format' => 'date-time'], 'data' => ['type' => 'object']]]]]], 'responses' => ['2XX' => ['description' => 'Received']]]];
        }

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Charm Network Global API', 'version' => 'v1 ('.Webhooks::VERSION.')', 'description' => 'Read-only API for CNG\'s own tools. Money is integer US cents; times are UTC. v1 only gains fields and endpoints.'],
            'servers' => [['url' => url('/api/v1')]],
            'security' => [['bearer' => []]],
            'components' => ['securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'API key from Super Admin → API & webhooks, e.g. cng_ab12cd34_…']], 'schemas' => $schemas],
            'paths' => $paths,
            'webhooks' => $webhooks,
        ];
    }
}
