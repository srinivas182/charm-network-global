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
use RuntimeException;

/** Zendesk Support API: create tickets for members and read their status back. */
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

    public function test(IntegrationConfig $config): TestResult
    {
        try {
            $response = $this->clientFor($config)->get('/users/me.json');
        } catch (ConnectionException) {
            return TestResult::failed('Could not reach '.$config->get('subdomain').'.zendesk.com. Check the subdomain.');
        }

        if (! $response->successful() || (int) $response->json('user.id') === 0) {
            return TestResult::failed('Zendesk did not accept the email and token. Check that token access is on and the token was copied in full.');
        }

        $role = (string) $response->json('user.role');

        return in_array($role, ['admin', 'agent'], true)
            ? TestResult::ok('Connected to '.$config->get('subdomain').'.zendesk.com as '.$response->json('user.name')." ({$role}).")
            : TestResult::failed('That email belongs to an end user. Use an agent or admin email with the token.');
    }

    private function client(): PendingRequest
    {
        return $this->clientFor($this->vault->config(Provider::Zendesk) ?? throw new RuntimeException('Zendesk is not set up.'));
    }

    private function clientFor(IntegrationConfig $config): PendingRequest
    {
        $sub = preg_replace('/[^a-z0-9-]/', '', strtolower($config->get('subdomain'))) ?? '';

        return $this->http->baseUrl("https://{$sub}.zendesk.com/api/v2")
            ->withBasicAuth($config->get('email').'/token', $config->get('api_token'))
            ->acceptJson()->asJson()->timeout(20);
    }
}
