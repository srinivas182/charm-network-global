<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Domain\Integrations\ConnectionTester;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Integrations\TestResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Zendesk Support API: create tickets for members and read their status back.
 *
 * Signs in with an OAuth client (client credentials grant). Zendesk stopped new API tokens on
 * 27 Oct 2026 and switches all of them off on 30 Apr 2027. Each access token lasts about 30
 * minutes; a new one is requested with the same client ID and secret when it runs out.
 */
final class ZendeskClient implements ConnectionTester
{
    public function __construct(private readonly Http $http, private readonly IntegrationVault $vault) {}

    public function isConfigured(): bool
    {
        return $this->vault->config(Provider::Zendesk) !== null;
    }

    /** Creates the ticket (idempotent on the CNG ticket id) and returns the Zendesk id. */
    public function create(SupportTicket $ticket): int
    {
        $user = $ticket->user;
        $lines = [$ticket->body, '', '—', 'Member number: '.($ticket->member_id ?? 'staff / none')];

        if ($ticket->order_reference !== null) {
            $lines[] = 'Order: '.$ticket->order_reference;
        }

        $response = $this->client()->post('/tickets.json', ['ticket' => [
            'subject' => $ticket->subject,
            'comment' => ['body' => implode("\n", $lines)],
            'requester' => ['name' => $user->name, 'email' => $user->email],
            'external_id' => 'cng-ticket-'.$ticket->id,
            'tags' => ['cng', 'cng_'.$ticket->category],
        ]]);

        if (! $response->successful()) {
            throw new RuntimeException('Zendesk refused the ticket ('.$response->status().').');
        }

        return (int) $response->json('ticket.id');
    }

    /**
     * Current status of up to 100 tickets.
     *
     * @param  list<int>  $ids
     * @return array<int, string> Zendesk id => status
     */
    public function statuses(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $response = $this->client()->get('/tickets/show_many.json', ['ids' => implode(',', array_slice($ids, 0, 100))]);

        if (! $response->successful()) {
            throw new RuntimeException('Zendesk refused the status check ('.$response->status().').');
        }

        $out = [];

        foreach ((array) $response->json('tickets', []) as $t) {
            $out[(int) $t['id']] = (string) $t['status'];
        }

        return $out;
    }

    /**
     * Sprint 29f · One page of Help Center articles in a locale (cursor pagination, 100 per page).
     *
     * @return array{articles: list<array<string, mixed>>, next: string|null}
     */
    public function helpCenterArticles(string $locale, ?string $after = null): array
    {
        $query = ['page[size]' => 100] + ($after === null ? [] : ['page[after]' => $after]);
        $response = $this->client()->get('/help_center/'.rawurlencode($locale).'/articles.json', $query);

        if ($response->status() === 404) {
            return ['articles' => [], 'next' => null]; // no Help Center, or no articles in this language
        }

        if (! $response->successful()) {
            throw new RuntimeException('Zendesk refused the Help Center articles ('.$response->status().').');
        }

        $articles = array_values(array_filter((array) $response->json('articles', []), 'is_array'));
        $next = $response->json('meta.has_more') === true ? $response->json('meta.after_cursor') : null;

        return ['articles' => $articles, 'next' => is_string($next) && $next !== '' ? $next : null];
    }

    public function test(IntegrationConfig $config): TestResult
    {
        try {
            $response = $this->clientFor($config, fresh: true)->get('/users/me.json');
        } catch (ConnectionException) {
            return TestResult::failed('Could not reach '.self::subdomain($config).'.zendesk.com. Check the subdomain.');
        } catch (RuntimeException $e) {
            return TestResult::failed($e->getMessage());
        }

        if (! $response->successful() || (int) $response->json('user.id') === 0) {
            return TestResult::failed('Zendesk did not accept the sign-in. Check the client ID and secret, and that the OAuth client is the "Confidential" kind.');
        }

        $role = (string) $response->json('user.role');

        return in_array($role, ['admin', 'agent'], true)
            ? TestResult::ok('Connected to '.self::subdomain($config).'.zendesk.com as '.$response->json('user.name')." ({$role}).")
            : TestResult::failed('The OAuth client was created by an end user. Create it while signed in as a Zendesk admin.');
    }

    private function client(): PendingRequest
    {
        return $this->clientFor($this->vault->config(Provider::Zendesk) ?? throw new RuntimeException('Zendesk is not set up.'));
    }

    private function clientFor(IntegrationConfig $config, bool $fresh = false): PendingRequest
    {
        $sub = self::subdomain($config);
        $request = $this->http->baseUrl("https://{$sub}.zendesk.com/api/v2")->acceptJson()->asJson()->timeout(20);

        // Keys saved before the OAuth change (email + API token) keep working until Zendesk ends them.
        if ($config->get('client_id') === '' && $config->get('api_token') !== '') {
            return $request->withBasicAuth($config->get('email').'/token', $config->get('api_token'));
        }

        return $request->withToken($this->accessToken($config, $fresh));
    }

    /** An OAuth access token, reused until shortly before it runs out. */
    private function accessToken(IntegrationConfig $config, bool $fresh): string
    {
        $sub = self::subdomain($config);
        $key = 'zendesk-token:'.hash('sha256', $sub.'|'.$config->get('client_id').'|'.$config->get('client_secret'));
        if ($fresh) {
            Cache::forget($key);
        }
        $cached = Cache::get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->http->asForm()->acceptJson()->timeout(20)->post("https://{$sub}.zendesk.com/oauth/tokens", [
            'grant_type' => 'client_credentials',
            'client_id' => $config->get('client_id'),
            'client_secret' => $config->get('client_secret'),
            'scope' => 'read write',
        ]);
        $token = (string) $response->json('access_token', '');
        if (! $response->successful() || $token === '') {
            $why = (string) ($response->json('error_description') ?? $response->json('error') ?? ('HTTP '.$response->status()));
            throw new RuntimeException($response->status() === 404
                ? 'No Zendesk account answered at '.$sub.'.zendesk.com (HTTP 404). Check the subdomain: for charmnetwork.zendesk.com enter charmnetwork.'
                : 'Zendesk refused the OAuth sign-in ('.$why.'). Check the client ID and secret, and that the client kind is Confidential.');
        }
        $ttl = max(60, (int) $response->json('expires_in', 1800) - 120);
        Cache::put($key, $token, $ttl);

        return $token;
    }

    /**
     * "charmnetwork", "charmnetwork.zendesk.com" or "https://charmnetwork.zendesk.com/" all mean the same
     * account (test observation: the full address was entered and the dots were stripped, giving HTTP 404).
     */
    public static function subdomain(IntegrationConfig $config): string
    {
        $value = strtolower(trim($config->get('subdomain')));
        $value = (string) preg_replace('#^https?://#', '', $value);
        $value = explode('/', $value)[0];
        $value = (string) preg_replace('/\.zendesk\.com$/', '', $value);

        return preg_replace('/[^a-z0-9-]/', '', $value) ?? '';
    }
}
