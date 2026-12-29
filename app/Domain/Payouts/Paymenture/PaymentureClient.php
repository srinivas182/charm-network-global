<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Paymenture;

use App\Domain\Integrations\IntegrationConfig;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * Paymenture REST API over HTTP (no SDK), from Paymenture's published documentation
 * (paymenture-docs.web.app, read 22 Dec 2026):
 *
 *  - Each service has its own base, {host}/api-{service}; sandbox host https://sandbox-api.tygapay.com,
 *    production https://api.tygabank.com.
 *  - Every call sends x-api-key and x-api-hash = HMAC-SHA256(api-secret, apiPath + query + qs(body)),
 *    where apiPath leaves out the /api-{service} prefix and qs(body) is the body written as
 *    key=value pairs, unencoded, nested keys joined with dots (Node "qs", encode:false, allowDots:true).
 *  - Every call carries a millisecond timestamp (in the body, or in the query string on GET), valid 5 minutes.
 *  - Sprint 29c (Paymenture's answers, 29 Dec 2026): POST /user/{userId}/kyc/session (Users) returns a
 *    url for hosted identity verification; GET /user/{userId} (Users) has kycStatus; GET /transactions/tenant
 *    (Reporting) with type=payout, startDate and endDate lists payouts, up to 30 days per request.
 *  - POST /payout credits the member's Paymenture e-wallet from CNG's Tenant Distribution Wallet,
 *    deduplicated by externalTransactionId (409 on a repeat); GET /payout/{id} reads its status.
 */
final class PaymentureClient
{
    public const SANDBOX_HOST = 'https://sandbox-api.tygapay.com';

    public const LIVE_HOST = 'https://api.tygabank.com';

    public function __construct(private readonly Http $http) {}

    /**
     * Checks the key and secret; returns the tenant id and name.
     *
     * @return array{tenantId: string, tenantName: string}
     */
    public function verify(IntegrationConfig $config): array
    {
        $response = $this->get($config, 'auth', '/verify');

        if (! $response->successful()) {
            throw new PaymentureRejected($this->error($response), $response->status());
        }

        return ['tenantId' => (string) $response->json('tenantId'), 'tenantName' => (string) $response->json('tenantName')];
    }

    /** The Paymenture user id for one of our members, if Paymenture already knows them. */
    public function findUserId(IntegrationConfig $config, string $externalUserId): ?string
    {
        $response = $this->get($config, 'users', '/user', ['externalUserId' => $externalUserId]);

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new PaymentureRejected($this->error($response), $response->status());
        }

        $id = $response->json('userId') ?? $response->json('id') ?? $response->json('user.id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function emailExists(IntegrationConfig $config, string $email): bool
    {
        $response = $this->post($config, 'users', '/user/exists', ['email' => $email]);

        if (! $response->successful()) {
            throw new PaymentureRejected($this->error($response), $response->status());
        }

        return $response->json('emailExists') === true;
    }

    /** Links our member id to a Paymenture user who already has an account with this email; returns their id. */
    public function linkUser(IntegrationConfig $config, string $email, string $externalUserId): string
    {
        $response = $this->post($config, 'users', '/user/link', ['email' => $email, 'externalUserId' => $externalUserId]);
        $id = (string) $response->json('linkedUser.id');

        if (! $response->successful() || $id === '') {
            throw new PaymentureRejected('Paymenture did not link the account: '.$this->error($response), $response->status());
        }

        return $id;
    }

    /**
     * Creates the member's Paymenture user and returns its id.
     *
     * @param  array<string, mixed>  $user  POST /user fields, without null values
     */
    public function createUser(IntegrationConfig $config, array $user): string
    {
        $response = $this->post($config, 'users', '/user', $user);
        $id = (string) $response->json('userId');

        if (! $response->successful() || $id === '') {
            throw new PaymentureRejected('Paymenture did not create the account: '.$this->error($response), $response->status());
        }

        return $id;
    }

    /**
     * Sends a payout. The amount goes as a numeric string made from integer cents, so no float is ever involved.
     *
     * @return array{transactionId: string, status: string}
     */
    public function createPayout(IntegrationConfig $config, string $userId, string $email, int $cents, string $externalTransactionId, string $webhookUrl): array
    {
        $response = $this->post($config, 'transactions', '/payout', [
            'userId' => $userId,
            'amount' => self::amount($cents),
            'currency' => 'USD',
            'externalTransactionId' => $externalTransactionId,
            'webhookUrl' => $webhookUrl,
            'processImmediately' => true, // Finance has already approved the batch in CNG with an SMS code
            'email' => $email,
            'createdBy' => 'cng-platform',
        ]);

        if (! $response->successful()) {
            throw new PaymentureRejected($this->error($response), $response->status());
        }

        return ['transactionId' => (string) $response->json('transactionId'), 'status' => strtolower((string) $response->json('status'))];
    }

    /** Moves a payout still "pending" (manual processing set on the tenant) to "processing". */
    public function confirmPayout(IntegrationConfig $config, string $transactionId, string $externalTransactionId): string
    {
        $response = $this->post($config, 'transactions', '/payout/'.rawurlencode($transactionId).'/confirm', [
            'createdBy' => 'cng-platform',
            'externalTransactionId' => $externalTransactionId,
        ]);

        if (! $response->successful()) {
            throw new PaymentureRejected($this->error($response), $response->status());
        }

        return strtolower((string) $response->json('status'));
    }

    /** @return array<string, mixed> */
    public function payout(IntegrationConfig $config, string $transactionId): array
    {
        $response = $this->get($config, 'transactions', '/payout/'.rawurlencode($transactionId));

        if (! $response->successful()) {
            throw new PaymentureRejected($this->error($response), $response->status());
        }

        return (array) $response->json();
    }

    /** A one-time sign-in link to the member's Paymenture wallet (SSO must be switched on for CNG's tenant). */
    public function loginUrl(IntegrationConfig $config, string $userId, string $externalUserId): string
    {
        $response = $this->post($config, 'auth', '/client-token', ['userId' => $userId, 'externalUserId' => $externalUserId]);
        $url = (string) $response->json('loginUrl');

        if (! $response->successful() || ! str_starts_with($url, 'https://')) {
            throw new PaymentureRejected('Paymenture did not open the wallet: '.$this->error($response), $response->status());
        }

        return $url;
    }

    /** Sprint 29c · Starts hosted identity verification for a Paymenture user; returns the address to send them to. */
    public function kycSession(IntegrationConfig $config, string $userId): string
    {
        $response = $this->post($config, 'users', '/user/'.rawurlencode($userId).'/kyc/session', []);
        $url = $response->json('url') ?? $response->json('sessionUrl') ?? $response->json('session.url');

        if (! $response->successful() || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new PaymentureRejected('Paymenture did not start the identity check: '.$this->error($response), $response->status());
        }

        return $url;
    }

    /** Sprint 29c · The user's identity check status (not_started, pending, verified, rejected, cancelled, expired, blacklisted). */
    public function kycStatus(IntegrationConfig $config, string $userId): string
    {
        $response = $this->get($config, 'users', '/user/'.rawurlencode($userId));

        if (! $response->successful()) {
            throw new PaymentureRejected($this->error($response), $response->status());
        }

        $status = $response->json('kycStatus') ?? $response->json('user.kycStatus');

        return is_string($status) && $status !== '' ? strtolower($status) : 'not_started';
    }

    /**
     * Sprint 29c · Payouts Paymenture recorded for CNG's tenant between two dates (at most 30 days apart).
     *
     * @return list<array<string, mixed>>
     */
    public function tenantPayouts(IntegrationConfig $config, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $response = $this->get($config, 'reporting', '/transactions/tenant', ['type' => 'payout', 'startDate' => $from->toDateString(), 'endDate' => $to->toDateString()]);

        if (! $response->successful()) {
            throw new PaymentureRejected($this->error($response), $response->status());
        }

        $json = $response->json();
        $rows = is_array($json) && array_is_list($json) ? $json : ($response->json('transactions') ?? $response->json('data') ?? []);

        return array_values(array_filter(is_array($rows) ? $rows : [], 'is_array'));
    }

    /** "13333" cents → "133.33". */
    public static function amount(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * The x-api-hash: HMAC-SHA256 of apiPath + query + qs(body), hex.
     *
     * @param  array<string, mixed>  $body
     */
    public static function sign(string $secret, string $apiPath, string $query, array $body): string
    {
        return hash_hmac('sha256', $apiPath.$query.self::qs($body), $secret);
    }

    /**
     * The body as Paymenture signs it: like Node's qs.stringify(body, {encode: false, allowDots: true}).
     * Keys keep their order; nested objects use dots (customerAddress.country=US); booleans are
     * true/false; lists use indexes (a[0]=x); null values are left out by the caller.
     *
     * @param  array<array-key, mixed>  $body
     */
    public static function qs(array $body, string $prefix = ''): string
    {
        $pairs = [];

        foreach ($body as $key => $value) {
            $name = $prefix === '' ? (string) $key : (array_is_list($body) ? $prefix.'['.$key.']' : $prefix.'.'.$key);

            if (is_array($value)) {
                $nested = self::qs($value, $name);
                if ($nested !== '') {
                    $pairs[] = $nested;
                }

                continue;
            }

            $pairs[] = $name.'='.match (true) {
                is_bool($value) => $value ? 'true' : 'false',
                $value === null => '',
                is_scalar($value) => (string) $value,
                default => '',
            };
        }

        return implode('&', $pairs);
    }

    /** @param array<string, string> $query */
    private function get(IntegrationConfig $config, string $service, string $path, array $query = []): Response
    {
        $query['timestamp'] = (string) $this->now();
        $queryString = self::qs($query);

        return $this->http->baseUrl($this->base($config, $service))->timeout(20)->acceptJson()
            ->withHeaders($this->headers($config, self::sign($this->secret($config), $path, $queryString, [])))
            ->get($path.'?'.$queryString);
    }

    /** @param array<string, mixed> $body */
    private function post(IntegrationConfig $config, string $service, string $path, array $body): Response
    {
        $body = array_filter($body, fn ($v): bool => $v !== null) + ['timestamp' => $this->now()];
        $json = (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $this->http->baseUrl($this->base($config, $service))->timeout(30)->acceptJson()
            ->withHeaders($this->headers($config, self::sign($this->secret($config), $path, '', $body)))
            ->withBody($json, 'application/json')->post($path);
    }

    /** @return array<string, string> */
    private function headers(IntegrationConfig $config, string $hash): array
    {
        return ['x-api-key' => $this->key($config), 'x-api-hash' => $hash];
    }

    private function base(IntegrationConfig $config, string $service): string
    {
        $host = rtrim($config->get('api_base_url', $config->isLive() ? self::LIVE_HOST : self::SANDBOX_HOST), '/');

        if (! str_starts_with($host, 'https://')) {
            throw new RuntimeException('The Paymenture API address must start with https://.');
        }

        return $host.'/api-'.$service;
    }

    private function key(IntegrationConfig $config): string
    {
        return $config->get('api_key', $config->get('client_id'));
    }

    private function secret(IntegrationConfig $config): string
    {
        return $config->get('api_secret', $config->get('client_secret'));
    }

    private function now(): int
    {
        return (int) CarbonImmutable::now()->getTimestampMs();
    }

    private function error(Response $response): string
    {
        $message = $response->json('message');

        if (! is_string($message) || $message === '') {
            $errors = $response->json('errors');
            $message = is_array($errors) ? implode('; ', array_map(fn ($e): string => is_array($e) ? trim(($e['instancePath'] ?? '').' '.($e['message'] ?? '')) : (string) $e, $errors)) : '';
        }

        return mb_substr(($message !== '' ? $message : 'HTTP '.$response->status()).($response->json('status') ? ' ('.$response->json('status').')' : ''), 0, 240);
    }
}
