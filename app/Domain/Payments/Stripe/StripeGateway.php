<?php

declare(strict_types=1);

namespace App\Domain\Payments\Stripe;

use App\Domain\Integrations\ConnectionTester;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Integrations\TestResult;
use App\Domain\Payments\Billing;
use App\Domain\Payments\ChargeResult;
use App\Domain\Payments\PaymentGateway;
use App\Support\Money\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;

/**
 * Stripe as an optional card gateway (mainly for testing), over Stripe's REST API.
 *
 * The browser turns the card into a PaymentMethod (pm_…) with Stripe.js, so card numbers
 * never reach CNG. The saved card is a Stripe Customer with that PaymentMethod; the platform
 * keeps "cus_…|pm_…" as the vault id. Every request carries an idempotency key, so a retry
 * never charges twice.
 */
final class StripeGateway implements ConnectionTester, PaymentGateway
{
    private const API = 'https://api.stripe.com/v1';

    public function __construct(private readonly Http $http, private readonly IntegrationVault $vault) {}

    public function name(): string
    {
        return 'stripe';
    }

    public function tokenizationKey(): string
    {
        return $this->config()->get('publishable_key');
    }

    public function chargeNewCard(string $paymentToken, Money $amount, string $orderReference, Billing $billing): ChargeResult
    {
        $saved = $this->saveCard($paymentToken, $billing);

        if (! $saved->approved() || $saved->vaultId === null) {
            return $saved;
        }

        $charge = $this->chargeVault($saved->vaultId, $amount, $orderReference, offSession: false);

        return new ChargeResult($charge->result, $charge->message, $charge->transactionId, $saved->vaultId, $charge->responseCode);
    }

    public function chargeVault(string $vaultId, Money $amount, string $orderReference, bool $offSession = true): ChargeResult
    {
        [$customer, $method] = array_pad(explode('|', $vaultId, 2), 2, '');

        $response = $this->post('/payment_intents', [
            'amount' => $amount->cents,
            'currency' => 'usd',
            'customer' => $customer,
            'payment_method' => $method,
            'confirm' => 'true',
            'off_session' => $offSession ? 'true' : 'false',
            'automatic_payment_methods[enabled]' => 'true',
            'automatic_payment_methods[allow_redirects]' => 'never',
            'description' => 'Charm Network Global '.$orderReference,
            'metadata[order]' => $orderReference,
        ], 'charge-'.$orderReference);

        if ($response === null) {
            return new ChargeResult(ChargeResult::ERROR, 'No response from Stripe');
        }

        if ($response->successful() && $response->json('status') === 'succeeded') {
            return new ChargeResult(ChargeResult::APPROVED, 'succeeded', (string) $response->json('id'), $vaultId, '100');
        }

        return $this->failure($response);
    }

    public function saveCard(string $paymentToken, Billing $billing): ChargeResult
    {
        $response = $this->post('/customers', [
            'email' => $billing->email,
            'name' => $billing->address->name,
            'payment_method' => $paymentToken,
            'invoice_settings[default_payment_method]' => $paymentToken,
        ], 'customer-'.$paymentToken);

        if ($response === null) {
            return new ChargeResult(ChargeResult::ERROR, 'No response from Stripe');
        }

        return $response->successful()
            ? new ChargeResult(ChargeResult::APPROVED, 'Customer saved', null, $response->json('id').'|'.$paymentToken)
            : $this->failure($response);
    }

    public function void(string $transactionId): ChargeResult
    {
        return $this->refundRequest(['payment_intent' => $transactionId], 'void-'.$transactionId);
    }

    public function refund(string $transactionId, Money $amount, string $orderReference): ChargeResult
    {
        return $this->refundRequest(['payment_intent' => $transactionId, 'amount' => $amount->cents, 'metadata[order]' => $orderReference], 'refund-'.$transactionId.'-'.$amount->cents);
    }

    /** Stripe-Signature: t=<timestamp>,v1=<HMAC-SHA256 of "<t>.<body>">; rejects events older than 5 minutes. */
    public function signatureIsValid(string $body, string $header): bool
    {
        $secret = $this->vault->config(Provider::Stripe)?->get('webhook_secret') ?? '';
        $parts = [];

        foreach (explode(',', $header) as $pair) {
            [$k, $v] = array_pad(explode('=', trim($pair), 2), 2, '');
            $parts[$k][] = $v;
        }

        $timestamp = (int) ($parts['t'][0] ?? 0);

        if ($secret === '' || $timestamp === 0 || abs(time() - $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        foreach ($parts['v1'] ?? [] as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    public function test(IntegrationConfig $config): TestResult
    {
        try {
            $response = $this->http->withToken($config->get('secret_key'))->timeout(15)->get(self::API.'/balance');
        } catch (ConnectionException) {
            return TestResult::failed('Could not reach Stripe. Check the server\'s internet connection and try again.');
        }

        if (! $response->successful()) {
            return TestResult::failed('Stripe did not accept the secret key. Check it was copied in full from Developers → API keys.');
        }

        $live = (bool) $response->json('livemode');

        if ($live !== $config->isLive()) {
            return TestResult::failed($live ? 'These are live keys: enter them on the Live tab.' : 'These are test keys: enter them on the Sandbox tab.');
        }

        $publishable = $config->get('publishable_key');

        if (! str_starts_with($publishable, $live ? 'pk_live_' : 'pk_test_')) {
            return TestResult::failed('The secret key works, but the publishable key is missing or from the other mode.');
        }

        return TestResult::ok('Stripe accepted the keys ('.($live ? 'live' : 'test').' mode).');
    }

    /** @param array<string, int|string> $body */
    private function refundRequest(array $body, string $key): ChargeResult
    {
        $response = $this->post('/refunds', $body, $key);

        if ($response === null) {
            return new ChargeResult(ChargeResult::ERROR, 'No response from Stripe');
        }

        return $response->successful()
            ? new ChargeResult(ChargeResult::APPROVED, (string) $response->json('status', 'succeeded'), (string) $response->json('id'))
            : $this->failure($response);
    }

    /** @param array<string, int|string> $body */
    private function post(string $path, array $body, string $idempotencyKey): ?Response
    {
        try {
            return $this->http->asForm()->timeout(30)
                ->withToken($this->config()->get('secret_key'))
                ->withHeaders(['Idempotency-Key' => hash('sha256', $idempotencyKey)])
                ->post(self::API.$path, $body);
        } catch (ConnectionException) {
            return null;
        }
    }

    private function failure(Response $response): ChargeResult
    {
        $type = (string) $response->json('error.type', '');
        $message = (string) ($response->json('error.message') ?? $response->json('last_payment_error.message') ?? 'Payment not completed');

        if ($response->successful() && $response->json('status') === 'requires_action') {
            return new ChargeResult(ChargeResult::DECLINED, 'Your bank asked for extra authentication, which is not supported here', (string) $response->json('id'));
        }

        return new ChargeResult(
            $type === 'card_error' || $response->status() === 402 ? ChargeResult::DECLINED : ChargeResult::ERROR,
            $message,
            responseCode: (string) $response->json('error.decline_code', $response->json('error.code', '')),
        );
    }

    private function config(): IntegrationConfig
    {
        return $this->vault->config(Provider::Stripe) ?? throw IntegrationNotConfigured::for(Provider::Stripe);
    }
}
