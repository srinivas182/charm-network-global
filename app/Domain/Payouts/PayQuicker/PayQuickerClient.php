<?php

declare(strict_types=1);

namespace App\Domain\Payouts\PayQuicker;

use App\Domain\Integrations\IntegrationConfig;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * PayQuicker API v2 over HTTP (no SDK). From PayQuicker's published SDK documentation:
 *   - OAuth 2 client credentials at {base}/auth/connect/token (Basic client id:secret), scopes "readonly modify";
 *   - every call sends the date-based X-MyPayQuicker-Version header;
 *   - POST /users creates a payee and returns its "user-…" token;
 *   - POST /payments with autoAcceptQuote sends money from the funding account ("acct-…") to the payee,
 *     deduplicated by clientPaymentId; GET /payments/{token} reads its status.
 */
final class PayQuickerClient
{
    public const DEFAULT_VERSION = '2026.02.01';

    public const SANDBOX_URL = 'https://api.sandbox.payquicker.io/api/v2';

    public const LIVE_URL = 'https://api.payquicker.io/api/v2';

    public function __construct(private readonly Http $http) {}

    /**
     * Creates the payee and returns their "user-…" token.
     *
     * @param  array<string, string>  $user  CreateOrUpdateUser fields
     */
    public function createUser(IntegrationConfig $config, array $user): string
    {
        $response = $this->api($config)->post('/users', $user);
        $token = (string) $response->json('token');

        if (! $response->successful() || ! str_starts_with($token, 'user-')) {
            throw new RuntimeException('PayQuicker did not create the payee: '.$this->error($response));
        }

        return $token;
    }

    /**
     * Sends a payment and returns the payment object (token, status …).
     * The amount is written as a JSON number from the integer cents, without floats.
     *
     * @return array<string, mixed>
     */
    public function pay(IntegrationConfig $config, string $destinationToken, int $cents, string $clientPaymentId, string $note): array
    {
        $body = (string) json_encode([
            'amount' => '__AMOUNT__',
            'currency' => 'USD',
            'sourceToken' => $config->get('funding_account_token'),
            'destinationToken' => $destinationToken,
            'clientPaymentId' => $clientPaymentId,
            'autoAcceptQuote' => true,
            'purpose' => 'INCOME',
            'note' => $note,
            'memo' => $clientPaymentId,
        ]);
        $body = str_replace('"__AMOUNT__"', intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT), $body);

        $response = $this->api($config)->withBody($body, 'application/json')->post('/payments');

        if (! $response->successful()) {
            throw new PayQuickerRejected($this->error($response), $response->status());
        }

        return (array) $response->json();
    }

    /** @return array<string, mixed> */
    public function payment(IntegrationConfig $config, string $paymentToken): array
    {
        $response = $this->api($config)->get('/payments/'.rawurlencode($paymentToken));

        if (! $response->successful()) {
            throw new RuntimeException('PayQuicker status check failed: '.$this->error($response));
        }

        return (array) $response->json();
    }

    /** Checks the credentials and the funding account. */
    public function check(IntegrationConfig $config): Response
    {
        return $this->api($config)->get('/accounts/'.rawurlencode($config->get('funding_account_token')).'/balances');
    }

    public function token(IntegrationConfig $config, bool $fresh = false): string
    {
        $key = 'payquicker-token:'.hash('sha256', $config->get('api_base_url').'|'.$config->get('client_id').'|'.$config->get('client_secret'));

        if (! $fresh && is_string($cached = Cache::get($key))) {
            return $cached;
        }

        $response = $this->http->asForm()->acceptJson()->timeout(20)
            ->withBasicAuth($config->get('client_id'), $config->get('client_secret'))
            ->post($this->base($config).'/auth/connect/token', ['grant_type' => 'client_credentials', 'scope' => 'readonly modify']);

        $token = (string) $response->json('access_token');

        if (! $response->successful() || $token === '') {
            throw new RuntimeException('PayQuicker did not accept the client ID and secret.');
        }

        Cache::put($key, $token, now()->addSeconds(max(60, (int) $response->json('expires_in', 3600) - 120)));

        return $token;
    }

    private function api(IntegrationConfig $config): PendingRequest
    {
        return $this->http->baseUrl($this->base($config))->acceptJson()->asJson()->timeout(30)
            ->withToken($this->token($config))
            ->withHeaders(['X-MyPayQuicker-Version' => $config->get('api_version', self::DEFAULT_VERSION)]);
    }

    private function base(IntegrationConfig $config): string
    {
        return rtrim($config->get('api_base_url', $config->isLive() ? self::LIVE_URL : self::SANDBOX_URL), '/');
    }

    private function error(Response $response): string
    {
        $detail = $response->json('errors.0.description') ?? $response->json('message') ?? $response->json('title') ?? '';

        return trim('HTTP '.$response->status().' '.mb_substr(is_string($detail) ? $detail : '', 0, 200));
    }
}
