<?php

declare(strict_types=1);

namespace App\Domain\Payments\Nmi;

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

/**
 * NMI Payment API (transact.php) with Customer Vault. Test and live accounts use the
 * same address; the security key decides which account is charged.
 */
final class NmiGateway implements ConnectionTester, PaymentGateway
{
    private const TRANSACT_URL = 'https://secure.nmi.com/api/transact.php';

    private const QUERY_URL = 'https://secure.nmi.com/api/query.php';

    public function __construct(private readonly Http $http, private readonly IntegrationVault $vault) {}

    public function name(): string
    {
        return 'nmi';
    }

    public function refund(string $transactionId, Money $amount, string $orderReference): ChargeResult
    {
        return $this->send(['type' => 'refund', 'transactionid' => $transactionId, 'amount' => $amount->toDecimal(), 'orderid' => $orderReference]);
    }

    /** NMI webhooks: header "Webhook-Signature: t=<nonce>,s=<signature>", HMAC-SHA256 of "<nonce>.<body>" with the signing key. */
    public function signatureIsValid(string $body, string $header): bool
    {
        $key = $this->vault->config(Provider::Nmi)?->get('webhook_signing_key') ?? '';

        if ($key === '' || preg_match('/t=([^,]+),s=([0-9a-f]+)/i', $header, $m) !== 1) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $m[1].'.'.$body, $key), strtolower($m[2]));
    }

    public function tokenizationKey(): string
    {
        return $this->config()->get('tokenization_key');
    }

    public function chargeNewCard(string $paymentToken, Money $amount, string $orderReference, Billing $billing): ChargeResult
    {
        return $this->send(['type' => 'sale', 'payment_token' => $paymentToken, 'customer_vault' => 'add_customer', 'amount' => $amount->toDecimal(), 'orderid' => $orderReference] + $this->billingFields($billing));
    }

    public function chargeVault(string $vaultId, Money $amount, string $orderReference): ChargeResult
    {
        return $this->send(['type' => 'sale', 'customer_vault_id' => $vaultId, 'amount' => $amount->toDecimal(), 'orderid' => $orderReference]);
    }

    public function saveCard(string $paymentToken, Billing $billing): ChargeResult
    {
        return $this->send(['customer_vault' => 'add_customer', 'payment_token' => $paymentToken] + $this->billingFields($billing));
    }

    public function void(string $transactionId): ChargeResult
    {
        return $this->send(['type' => 'void', 'transactionid' => $transactionId]);
    }

    public function test(IntegrationConfig $config): TestResult
    {
        try {
            $response = $this->http->asForm()->timeout(15)->post(self::QUERY_URL, [
                'security_key' => $config->get('security_key'),
                'report_type' => 'customer_vault',
                'result_limit' => 1,
            ]);
        } catch (ConnectionException) {
            return TestResult::failed('Could not reach NMI. Check the server\'s internet connection and try again.');
        }

        $body = $response->body();

        if (! $response->successful() || str_contains($body, 'error_response') || str_contains($body, 'Authentication Failed')) {
            return TestResult::failed('NMI did not accept the private security key. Check it was copied in full, with the API permission checked.');
        }

        if ($config->get('tokenization_key') === '') {
            return TestResult::failed('The private key works, but the public tokenization key is missing.');
        }

        return TestResult::ok('NMI accepted the key. Card payments and the Customer Vault are ready.');
    }

    /** @param array<string, string> $fields */
    private function send(array $fields): ChargeResult
    {
        try {
            $response = $this->http->asForm()->timeout(30)->post(self::TRANSACT_URL, ['security_key' => $this->config()->get('security_key')] + $fields);
        } catch (ConnectionException) {
            return new ChargeResult(ChargeResult::ERROR, 'No response from NMI');
        }

        $data = self::parse($response->body());

        $result = match ((string) ($data['response'] ?? '3')) {
            '1' => ChargeResult::APPROVED,
            '2' => ChargeResult::DECLINED,
            default => ChargeResult::ERROR,
        };

        return new ChargeResult(
            $result,
            (string) ($data['responsetext'] ?? 'No response text'),
            isset($data['transactionid']) && $data['transactionid'] !== '' ? (string) $data['transactionid'] : null,
            isset($data['customer_vault_id']) && $data['customer_vault_id'] !== '' ? (string) $data['customer_vault_id'] : null,
            isset($data['response_code']) ? (string) $data['response_code'] : null,
        );
    }

    /**
     * NMI answers with a query string (response=1&responsetext=SUCCESS&…).
     *
     * @return array<string, string>
     */
    public static function parse(string $body): array
    {
        $data = [];

        foreach (explode('&', trim($body)) as $pair) {
            if ($pair === '') {
                continue;
            }

            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $data[urldecode($key)] = urldecode($value);
        }

        return $data;
    }

    /** @return array<string, string> */
    private function billingFields(Billing $billing): array
    {
        $a = $billing->address;

        return [
            'first_name' => $a->firstName(),
            'last_name' => $a->lastName(),
            'address1' => $a->line1,
            'address2' => $a->line2,
            'city' => $a->city,
            'state' => $a->region,
            'zip' => $a->postalCode,
            'country' => $a->country,
            'phone' => $a->phone,
            'email' => $billing->email,
        ];
    }

    private function config(): IntegrationConfig
    {
        return $this->vault->config(Provider::Nmi) ?? throw IntegrationNotConfigured::for(Provider::Nmi);
    }
}
