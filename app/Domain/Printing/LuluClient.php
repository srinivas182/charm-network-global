<?php

declare(strict_types=1);

namespace App\Domain\Printing;

use App\Domain\Commerce\Address;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Product;
use App\Domain\Integrations\ConnectionTester;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Integrations\TestResult;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use RuntimeException;

/**
 * Lulu Print API. Uses OAuth client credentials; the access token is cached until
 * shortly before it expires. Status updates arrive by webhook, signed with the
 * client secret (header Lulu-HMAC-SHA256).
 */
final class LuluClient implements ConnectionTester, PrintService
{
    public function __construct(
        private readonly Http $http,
        private readonly IntegrationVault $vault,
        private readonly Cache $cache,
    ) {}

    public function createJob(Order $order, Product $product): string
    {
        $config = $this->config();
        $to = Address::fromArray($order->ship_to ?? []);

        if (! $product->isPrintReady()) {
            throw new RuntimeException('The Books product is missing its Lulu spec code or PDF files.');
        }

        $response = $this->client($config)->post('/print-jobs/', [
            'external_id' => $order->reference,
            'contact_email' => $config->get('contact_email'),
            'shipping_level' => $config->get('shipping_level', 'MAIL'),
            'line_items' => [[
                'external_id' => $order->reference.'-1',
                'title' => $product->name,
                'quantity' => max(1, $order->books_quantity),
                'printable_normalization' => [
                    'pod_package_id' => $product->lulu_pod_package_id,
                    'cover' => ['source_url' => $product->fileUrl('cover')],
                    'interior' => ['source_url' => $product->fileUrl('interior')],
                ],
            ]],
            'shipping_address' => [
                'name' => $to->name,
                'street1' => $to->line1,
                'street2' => $to->line2,
                'city' => $to->city,
                'state_code' => $to->region,
                'country_code' => $to->country,
                'postcode' => $to->postalCode,
                'phone_number' => $to->phone !== '' ? $to->phone : '0000000000',
                'email' => (string) $order->email,
            ],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Lulu refused the print job: '.mb_substr($response->body(), 0, 300));
        }

        return (string) $response->json('id');
    }

    public function cancel(string $jobId): bool
    {
        $response = $this->client($this->config())->put('/print-jobs/'.rawurlencode($jobId).'/status/', ['name' => 'CANCELED']);

        return $response->successful();
    }

    public function registerWebhook(string $url): void
    {
        $response = $this->client($this->config())->post('/webhooks/', ['topics' => ['PRINT_JOB_STATUS_CHANGED'], 'url' => $url]);

        if (! $response->successful()) {
            throw new RuntimeException('Lulu did not accept the webhook: '.mb_substr($response->body(), 0, 300));
        }
    }

    public function signatureIsValid(string $body, string $signature): bool
    {
        $config = $this->vault->config(Provider::Lulu);

        return $config !== null && $signature !== '' && hash_equals(hash_hmac('sha256', $body, $config->get('client_secret')), strtolower($signature));
    }

    public function test(IntegrationConfig $config): TestResult
    {
        try {
            $this->token($config, fresh: true);
        } catch (ConnectionException) {
            return TestResult::failed('Could not reach Lulu. Check the server\'s internet connection and try again.');
        } catch (RuntimeException) {
            return TestResult::failed('Lulu did not accept the client key and secret. Check they come from the '.($config->isLive() ? 'live' : 'sandbox').' developer site.');
        }

        return TestResult::ok('Lulu accepted the keys. Print jobs can be created.');
    }

    private function client(IntegrationConfig $config): PendingRequest
    {
        return $this->http->baseUrl($this->baseUrl($config))->withToken($this->token($config))->acceptJson()->timeout(30);
    }

    private function token(IntegrationConfig $config, bool $fresh = false): string
    {
        $key = 'lulu.token.'.$config->mode->value.'.'.hash('sha256', $config->get('client_key'));

        if (! $fresh && is_string($cached = $this->cache->get($key))) {
            return $cached;
        }

        $response = $this->http->asForm()->timeout(15)
            ->withBasicAuth($config->get('client_key'), $config->get('client_secret'))
            ->post($this->baseUrl($config).'/auth/realms/glasstree/protocol/openid-connect/token', ['grant_type' => 'client_credentials']);

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token)) {
            throw new RuntimeException('Lulu token request failed.');
        }

        $this->cache->put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 120));

        return $token;
    }

    private function baseUrl(IntegrationConfig $config): string
    {
        return $config->isLive() ? 'https://api.lulu.com' : 'https://api.sandbox.lulu.com';
    }

    private function config(): IntegrationConfig
    {
        return $this->vault->config(Provider::Lulu) ?? throw IntegrationNotConfigured::for(Provider::Lulu);
    }
}
