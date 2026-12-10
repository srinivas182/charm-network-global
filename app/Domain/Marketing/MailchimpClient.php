<?php

declare(strict_types=1);

namespace App\Domain\Marketing;

use App\Domain\Integrations\ConnectionTester;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Integrations\TestResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use RuntimeException;

/** Mailchimp Marketing API v3: upsert and unsubscribe audience members. */
final class MailchimpClient implements ConnectionTester
{
    public function __construct(private readonly Http $http, private readonly IntegrationVault $vault) {}

    public function isConfigured(): bool
    {
        return $this->vault->config(Provider::Mailchimp) !== null;
    }

    /**
     * Adds or updates the member as subscribed (or unsubscribed) with name and tags.
     *
     * @param  list<string>  $tags
     */
    public function upsert(string $email, string $firstName, string $lastName, bool $subscribed, array $tags): void
    {
        $config = $this->config();
        $status = $subscribed ? 'subscribed' : 'unsubscribed';
        $response = $this->request($config, 'put', $this->memberPath($config, $email), [
            'email_address' => $email,
            'status_if_new' => $status,
            'status' => $status,
            'merge_fields' => ['FNAME' => $firstName, 'LNAME' => $lastName],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Mailchimp refused the update: '.mb_substr((string) $response->json('detail', $response->body()), 0, 200));
        }

        if ($tags !== []) {
            $this->request($config, 'post', $this->memberPath($config, $email).'/tags', [
                'tags' => array_map(fn (string $t): array => ['name' => $t, 'status' => 'active'], $tags),
            ]);
        }
    }

    /** Permanently removes the contact (used when a member's data is deleted). */
    public function forget(string $email): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $config = $this->config();
        $this->request($config, 'post', $this->memberPath($config, $email).'/actions/delete-permanent', []);
    }

    /** The private code in the webhook address; null until a webhook secret is saved. */
    public function webhookToken(): ?string
    {
        $secret = $this->vault->config(Provider::Mailchimp)?->get('webhook_secret') ?? '';

        return $secret === '' ? null : substr(hash_hmac('sha256', 'mailchimp-webhook', $secret), 0, 40);
    }

    public function test(IntegrationConfig $config): TestResult
    {
        if (preg_match('/-([a-z]+\d+)$/', $config->get('api_key')) !== 1) {
            return TestResult::failed('The API key should end with your data centre, e.g. -us21. Copy the whole key from Mailchimp.');
        }

        try {
            $response = $this->request($config, 'get', '/lists/'.rawurlencode($config->get('audience_id')).'?fields=id,name,stats.member_count', null);
        } catch (ConnectionException) {
            return TestResult::failed('Could not reach Mailchimp. Check the server\'s internet connection and try again.');
        }

        return match (true) {
            $response->status() === 401 => TestResult::failed('Mailchimp did not accept the API key.'),
            $response->status() === 404 => TestResult::failed('The key works, but there is no audience with that ID.'),
            ! $response->successful() => TestResult::failed('Mailchimp answered with an error ('.$response->status().').'),
            default => TestResult::ok('Connected to the audience "'.$response->json('name').'" ('.(int) $response->json('stats.member_count').' contacts).'),
        };
    }

    /** @param array<string, mixed>|null $body */
    private function request(IntegrationConfig $config, string $method, string $path, ?array $body): Response
    {
        $key = $config->get('api_key');
        $dc = preg_match('/-([a-z]+\d+)$/', $key, $m) === 1 ? $m[1] : 'us1';
        $client = $this->http->withBasicAuth('cng', $key)->acceptJson()->timeout(20);
        $url = "https://{$dc}.api.mailchimp.com/3.0{$path}";

        return match ($method) {
            'get' => $client->get($url),
            'put' => $client->put($url, $body ?? []),
            default => $client->post($url, $body ?? []),
        };
    }

    /** Mailchimp accepts the email address in place of the subscriber hash. */
    private function memberPath(IntegrationConfig $config, string $email): string
    {
        return '/lists/'.rawurlencode($config->get('audience_id')).'/members/'.rawurlencode(mb_strtolower($email));
    }

    private function config(): IntegrationConfig
    {
        return $this->vault->config(Provider::Mailchimp) ?? throw new RuntimeException('Mailchimp is not set up.');
    }
}
