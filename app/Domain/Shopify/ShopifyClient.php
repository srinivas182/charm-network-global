<?php

declare(strict_types=1);

namespace App\Domain\Shopify;

use App\Domain\Integrations\ConnectionTester;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Integrations\TestResult;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * Shopify Admin GraphQL API for an app created in the Dev Dashboard.
 *
 * The app's client ID and secret are exchanged for an access token with the client
 * credentials grant; the token lasts about a day and is refreshed automatically.
 * Webhooks are signed with the client secret (X-Shopify-Hmac-Sha256).
 */
final class ShopifyClient implements ConnectionTester
{
    public const API_VERSION = '2026-10';

    public const TOPICS = ['ORDERS_PAID', 'ORDERS_UPDATED', 'ORDERS_CANCELLED'];

    /** Sprint 29g · Package tracking. Needs the read_fulfillments access scope on the app. */
    public const TRACKING_TOPICS = ['FULFILLMENTS_CREATE', 'FULFILLMENTS_UPDATE'];

    /**
     * Sprint 29h · The access scopes the platform needs from the store, and what each one is for.
     * Test connection compares them with the scopes the store actually granted to the app.
     */
    public const REQUIRED_SCOPES = [
        'read_orders' => 'order updates',
        'read_fulfillments' => 'package tracking',
        'read_customers' => 'linking store customers to members',
        'write_customers' => 'creating store accounts for members',
        'read_discounts' => 'checking the member discount code',
        'write_discounts' => 'creating the member discount code',
        'read_products' => 'product names on orders',
    ];

    public function __construct(
        private readonly Http $http,
        private readonly IntegrationVault $vault,
        private readonly Cache $cache,
    ) {}

    public function test(IntegrationConfig $config): TestResult
    {
        try {
            $this->token($config, fresh: true);
            $shop = $this->graphql($config, '{ shop { name myshopifyDomain } currentAppInstallation { accessScopes { handle } } }');
        } catch (ConnectionException) {
            return TestResult::failed('Could not reach Shopify. Check the store address and the server\'s internet connection.');
        } catch (RuntimeException $e) {
            return TestResult::failed($e->getMessage());
        }

        $name = (string) ($shop['shop']['name'] ?? 'the store');
        $missing = self::missingScopes($shop);

        if ($missing === []) {
            return TestResult::ok('Connected to '.$name.'. Next, select Register webhooks.');
        }

        // Connected, so order sync can still work, but some features will not until the store grants the scopes.
        $list = implode(', ', array_map(fn (string $scope): string => $scope.' ('.self::REQUIRED_SCOPES[$scope].')', $missing));

        return TestResult::ok('Connected to '.$name.', but the store has not granted the app: '.$list.'. '
            .'Add them to the active app version in dev.shopify.com, then in Shopify admin open Settings → Apps → CNG Platform and approve the update. Then select Test connection again.');
    }

    /**
     * Sprint 29h · Required scopes the store has not granted. Empty when Shopify did not report scopes,
     * so an older store or API answer never blocks the connection.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function missingScopes(array $data): array
    {
        $nodes = data_get($data, 'currentAppInstallation.accessScopes');

        if (! is_array($nodes)) {
            return [];
        }

        $granted = array_map(fn (mixed $node): string => is_array($node) ? (string) ($node['handle'] ?? '') : '', $nodes);

        // A write scope includes its read scope (write_orders covers read_orders).
        $covers = fn (string $scope): bool => in_array($scope, $granted, true)
            || (str_starts_with($scope, 'read_') && in_array('write_'.substr($scope, 5), $granted, true));

        return array_values(array_filter(array_keys(self::REQUIRED_SCOPES), fn (string $scope): bool => ! $covers($scope)));
    }

    /**
     * Registers the order webhooks, then the package-tracking webhooks. Order webhooks are required;
     * if the app lacks the read_fulfillments scope the tracking topics are reported as missing
     * instead of failing, so order sync keeps working while CNG adds the scope.
     *
     * Sprint 29h · Shopify's own reason for each refused tracking topic is returned in "reasons",
     * so the admin screen shows what Shopify said instead of a guess.
     *
     * @return array{registered: list<string>, missing: list<string>, reasons: array<string, string>}
     */
    public function registerWebhooks(string $url): array
    {
        $config = $this->config();
        $done = [];
        $missing = [];
        $reasons = [];

        foreach ([...self::TOPICS, ...self::TRACKING_TOPICS] as $topic) {
            $tracking = in_array($topic, self::TRACKING_TOPICS, true);

            try {
                $data = $this->graphql($config, 'mutation ($topic: WebhookSubscriptionTopic!, $sub: WebhookSubscriptionInput!) { webhookSubscriptionCreate(topic: $topic, webhookSubscription: $sub) { userErrors { field message } webhookSubscription { id } } }', [
                    'topic' => $topic,
                    'sub' => ['uri' => $url, 'format' => 'JSON'],
                ]);
            } catch (RuntimeException $e) {
                if ($tracking) {
                    $missing[] = $topic;
                    $reasons[$topic] = self::shopifySaid($e->getMessage());

                    continue;
                }

                throw $e;
            }

            $errors = $data['webhookSubscriptionCreate']['userErrors'] ?? [];

            // "Address for this topic has already been taken" means it is already registered.
            if ($errors !== [] && ! str_contains(strtolower((string) ($errors[0]['message'] ?? '')), 'already been taken')) {
                if ($tracking) {
                    $missing[] = $topic;
                    $reasons[$topic] = mb_substr((string) ($errors[0]['message'] ?? 'unknown error'), 0, 200);

                    continue;
                }

                throw new RuntimeException("Shopify refused the {$topic} webhook: ".($errors[0]['message'] ?? 'unknown error'));
            }

            $done[] = $topic;
        }

        return ['registered' => $done, 'missing' => $missing, 'reasons' => $reasons];
    }

    /** Sprint 29h · The first GraphQL error message inside "Shopify returned an error: {...}", or the text itself. */
    private static function shopifySaid(string $error): string
    {
        $json = json_decode((string) strstr($error, '{'), true);
        $message = is_array($json) ? data_get($json, 'errors.0.message', data_get($json, 'errors')) : null;

        return mb_substr(is_string($message) ? $message : $error, 0, 200);
    }

    /**
     * Orders updated since a moment, in the same shape as the webhook payload, for the nightly reconciliation.
     *
     * @return list<array<string, mixed>>
     */
    public function ordersUpdatedSince(CarbonImmutable $since): array
    {
        $config = $this->config();
        $orders = [];
        $cursor = null;
        $withPackages = true;

        do {
            try {
                $data = $this->graphql($config, $this->ordersQuery($withPackages), ['q' => 'updated_at:>='.$since->toIso8601String(), 'after' => $cursor]);
            } catch (RuntimeException $e) {
                // Sprint 29g · without the read_fulfillments scope, still repair orders (packages come by webhook).
                if (! $withPackages) {
                    throw $e;
                }
                $withPackages = false;
                $data = $this->graphql($config, $this->ordersQuery(false), ['q' => 'updated_at:>='.$since->toIso8601String(), 'after' => $cursor]);
            }

            foreach ($data['orders']['nodes'] ?? [] as $node) {
                $orders[] = [
                    'id' => (int) $node['legacyResourceId'],
                    'name' => $node['name'],
                    'email' => $node['email'] ?? ($node['customer']['email'] ?? null),
                    'created_at' => $node['createdAt'],
                    'cancelled_at' => $node['cancelledAt'],
                    'financial_status' => strtolower((string) $node['displayFinancialStatus']),
                    'note_attributes' => array_map(fn (array $a): array => ['name' => $a['key'], 'value' => $a['value']], $node['customAttributes'] ?? []),
                    'current_subtotal_price' => $node['currentSubtotalPriceSet']['shopMoney']['amount'] ?? '0',
                    'fulfillment_status' => $this->fulfillmentStatus((string) ($node['displayFulfillmentStatus'] ?? '')),
                    'line_items' => array_map(fn (array $l): array => [
                        'title' => $l['title'] ?? '',
                        'vendor' => $l['vendor'] ?? null,
                        'quantity' => $l['currentQuantity'] ?? 0,
                        'current_quantity' => $l['currentQuantity'] ?? 0,
                        'price' => $l['originalUnitPriceSet']['shopMoney']['amount'] ?? '0',
                        'total_discount' => $l['totalDiscountSet']['shopMoney']['amount'] ?? '0',
                    ], $node['lineItems']['nodes'] ?? []),
                ] + (array_key_exists('fulfillments', $node) ? ['fulfillments' => array_map(fn (array $f): array => $this->fulfillment($f), (array) $node['fulfillments'])] : []);
            }

            $cursor = ($data['orders']['pageInfo']['hasNextPage'] ?? false) ? $data['orders']['pageInfo']['endCursor'] : null;
        } while ($cursor !== null);

        return $orders;
    }

    private function ordersQuery(bool $withPackages): string
    {
        $packages = $withPackages
            ? ' fulfillments(first: 20) { legacyResourceId status displayStatus createdAt updatedAt deliveredAt service { handle } trackingInfo(first: 1) { company number url } fulfillmentLineItems(first: 50) { nodes { quantity lineItem { vendor } } } }'
            : '';

        return 'query ($q: String!, $after: String) { orders(first: 100, after: $after, query: $q) { pageInfo { hasNextPage endCursor } nodes { legacyResourceId name email createdAt cancelledAt displayFinancialStatus displayFulfillmentStatus customAttributes { key value } currentSubtotalPriceSet { shopMoney { amount } } customer { email } lineItems(first: 100) { nodes { title vendor currentQuantity originalUnitPriceSet { shopMoney { amount } } totalDiscountSet { shopMoney { amount } } } }'.$packages.' } } }';
    }

    /** GraphQL order fulfillment status to the webhook's fulfillment_status. */
    private function fulfillmentStatus(string $display): ?string
    {
        return match (strtoupper($display)) {
            'FULFILLED' => 'fulfilled',
            'PARTIALLY_FULFILLED' => 'partial',
            'RESTOCKED' => 'restocked',
            default => null,
        };
    }

    /**
     * One GraphQL fulfillment in the webhook's shape.
     *
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    private function fulfillment(array $f): array
    {
        $display = strtolower((string) ($f['displayStatus'] ?? ''));
        $tracking = is_array($f['trackingInfo'][0] ?? null) ? $f['trackingInfo'][0] : [];
        $lines = is_array($f['fulfillmentLineItems']['nodes'] ?? null) ? $f['fulfillmentLineItems']['nodes'] : [];

        return [
            'id' => (int) ($f['legacyResourceId'] ?? 0),
            'status' => strtolower((string) ($f['status'] ?? 'success')),
            'shipment_status' => in_array($display, ['label_printed', 'confirmed', 'in_transit', 'out_for_delivery', 'attempted_delivery', 'delivered', 'failure'], true) ? $display : null,
            'created_at' => $f['createdAt'] ?? null,
            'updated_at' => $f['updatedAt'] ?? null,
            'delivered_at' => $f['deliveredAt'] ?? null,
            'service' => is_array($f['service'] ?? null) ? ($f['service']['handle'] ?? null) : null,
            'tracking_company' => $tracking['company'] ?? null,
            'tracking_number' => $tracking['number'] ?? null,
            'tracking_url' => $tracking['url'] ?? null,
            'line_items' => array_map(fn ($l): array => ['quantity' => is_array($l) ? ($l['quantity'] ?? 0) : 0, 'vendor' => is_array($l) ? ($l['lineItem']['vendor'] ?? null) : null], $lines),
        ];
    }

    /**
     * Sprint 25h · Creates or updates the store customer for a member and adds (or removes) the
     * member tags. Finds an existing customer by email first, so a member who already shopped keeps
     * their order history. Needs the write_customers access scope. Returns the customer's id.
     *
     * @param  list<string>  $tags
     */
    public function syncCustomer(?string $customerId, string $email, string $firstName, string $lastName, array $tags, bool $member): string
    {
        $config = $this->config();

        if ($customerId === null) {
            $found = $this->graphql($config, 'query ($q: String!) { customers(first: 1, query: $q) { nodes { id } } }', ['q' => 'email:"'.addcslashes($email, '"\\').'"']);
            $customerId = $found['customers']['nodes'][0]['id'] ?? null;
        }

        if ($customerId === null) {
            $data = $this->graphql($config, 'mutation ($input: CustomerInput!) { customerCreate(input: $input) { customer { id } userErrors { field message } } }', [
                'input' => ['email' => $email, 'firstName' => $firstName, 'lastName' => $lastName, 'tags' => $tags],
            ]);
            $this->refuseOn($data['customerCreate']['userErrors'] ?? []);

            return (string) ($data['customerCreate']['customer']['id'] ?? throw new RuntimeException('Shopify did not return the new customer.'));
        }

        $data = $this->graphql($config, 'mutation ($input: CustomerInput!) { customerUpdate(input: $input) { customer { id } userErrors { field message } } }', [
            'input' => ['id' => $customerId, 'email' => $email, 'firstName' => $firstName, 'lastName' => $lastName],
        ]);
        $this->refuseOn($data['customerUpdate']['userErrors'] ?? []);

        $mutation = $member ? 'tagsAdd' : 'tagsRemove';
        $data = $this->graphql($config, "mutation (\$id: ID!, \$tags: [String!]!) { {$mutation}(id: \$id, tags: \$tags) { userErrors { field message } } }", ['id' => $customerId, 'tags' => $tags]);
        $this->refuseOn($data[$mutation]['userErrors'] ?? []);

        return $customerId;
    }

    /**
     * Sprint 25d · Creates (or finds) a member's personal percentage discount code for the whole
     * store, and switches it on or off. Needs the write_discounts access scope. Returns its id.
     */
    public function syncDiscountCode(?string $discountId, string $code, string $title, int $percent, bool $active): string
    {
        $config = $this->config();

        if ($discountId === null) {
            $found = $this->graphql($config, 'query ($code: String!) { codeDiscountNodeByCode(code: $code) { id } }', ['code' => $code]);
            $discountId = $found['codeDiscountNodeByCode']['id'] ?? null;
        }

        if ($discountId === null) {
            if (! $active) {
                return '';
            }
            $data = $this->graphql($config, 'mutation ($d: DiscountCodeBasicInput!) { discountCodeBasicCreate(basicCodeDiscount: $d) { codeDiscountNode { id } userErrors { field message } } }', [
                'd' => [
                    'title' => $title, 'code' => $code, 'startsAt' => now()->toIso8601String(),
                    'context' => ['all' => 'ALL'],
                    'customerGets' => ['value' => ['percentage' => $percent / 100], 'items' => ['all' => true]],
                    'appliesOncePerCustomer' => false,
                    'combinesWith' => ['shippingDiscounts' => true, 'orderDiscounts' => false, 'productDiscounts' => false],
                ],
            ]);
            $this->refuseOn($data['discountCodeBasicCreate']['userErrors'] ?? []);

            return (string) ($data['discountCodeBasicCreate']['codeDiscountNode']['id'] ?? throw new RuntimeException('Shopify did not return the discount.'));
        }

        $mutation = $active ? 'discountCodeActivate' : 'discountCodeDeactivate';
        $data = $this->graphql($config, "mutation (\$id: ID!) { {$mutation}(id: \$id) { userErrors { field message } } }", ['id' => $discountId]);
        $this->refuseOn($data[$mutation]['userErrors'] ?? []);

        return $discountId;
    }

    /** @param  array<mixed>  $errors */
    private function refuseOn(array $errors): void
    {
        if ($errors !== []) {
            $first = is_array($errors[0] ?? null) ? $errors[0] : [];

            throw new RuntimeException('Shopify refused the customer: '.mb_substr((string) ($first['message'] ?? 'unknown error'), 0, 200));
        }
    }

    public function signatureIsValid(string $body, string $signature): bool
    {
        $config = $this->vault->config(Provider::Shopify);

        return $config !== null && $signature !== ''
            && hash_equals(base64_encode(hash_hmac('sha256', $body, $config->get('client_secret'), true)), $signature);
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    private function graphql(IntegrationConfig $config, string $query, array $variables = []): array
    {
        $response = $this->http->timeout(30)
            ->withHeaders(['X-Shopify-Access-Token' => $this->token($config)])
            ->post('https://'.$this->domain($config).'/admin/api/'.self::API_VERSION.'/graphql.json', ['query' => $query, 'variables' => (object) $variables]);

        if (! $response->successful() || $response->json('errors') !== null) {
            throw new RuntimeException('Shopify returned an error: '.mb_substr($response->body(), 0, 300));
        }

        return (array) $response->json('data', []);
    }

    private function token(IntegrationConfig $config, bool $fresh = false): string
    {
        $key = 'shopify.token.'.hash('sha256', $this->domain($config).$config->get('client_id'));

        if (! $fresh && is_string($cached = $this->cache->get($key))) {
            return $cached;
        }

        $response = $this->http->asForm()->timeout(15)->post('https://'.$this->domain($config).'/admin/oauth/access_token', [
            'grant_type' => 'client_credentials',
            'client_id' => $config->get('client_id'),
            'client_secret' => $config->get('client_secret'),
        ]);

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token)) {
            $error = (string) ($response->json('error') ?? '');

            throw new RuntimeException(match ($error) {
                'shop_not_permitted' => 'Shopify refused: the app must be created in the same Shopify organization as the store (see step 1).',
                'app_not_installed' => 'Shopify says the app is not installed on '.$this->domain($config).'. In dev.shopify.com, open the app, select Install app, and choose this store (see step 3).',
                'application_cannot_be_found' => 'Shopify could not find an app with this client ID. Copy the Client ID from the app\'s Settings in dev.shopify.com (not the number in the web address).',
                'invalid_client' => 'Shopify did not accept the client secret. Copy it again from the app\'s Settings in dev.shopify.com.',
                default => $response->status() === 404
                    ? 'No Shopify store was found at '.$this->domain($config).'. Check the .myshopify.com address in Shopify admin → Settings → Domains.'
                    : 'Shopify did not accept the keys (HTTP '.$response->status().($error !== '' ? ', '.$error : '').'). Shopify said: “'.$this->reason($response).'”. Check the client ID and secret, and that the app is installed on this store.',
            });
        }

        $this->cache->put($key, $token, max(60, (int) $response->json('expires_in', 86399) - 300));

        return $token;
    }

    private function domain(IntegrationConfig $config): string
    {
        $domain = strtolower(trim(preg_replace('#^https?://#', '', $config->get('shop_domain')) ?? '', '/'));

        if (! preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/', $domain)) {
            throw new RuntimeException('The store address must end in .myshopify.com (Shopify admin → Settings → Domains).');
        }

        return $domain;
    }

    private function config(): IntegrationConfig
    {
        return $this->vault->config(Provider::Shopify) ?? throw IntegrationNotConfigured::for(Provider::Shopify);
    }

    /** Shopify's own explanation of a refused request, kept short and free of markup. */
    private function reason(Response $response): string
    {
        $json = $response->json();
        $text = match (true) {
            is_array($json) && is_string($json['error_description'] ?? null) => $json['error_description'],
            is_array($json) && is_string($json['errors'] ?? null) => $json['errors'],
            is_array($json) && is_array($json['errors'] ?? null) => (string) json_encode($json['errors']),
            default => $response->body(),
        };
        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags($text)));

        return $text === '' ? 'no details given' : mb_substr($text, 0, 200);
    }
}
