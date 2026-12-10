<?php

declare(strict_types=1);

namespace App\Domain\Tax;

use App\Domain\Commerce\Address;
use App\Domain\Commerce\Order;
use App\Domain\Integrations\ConnectionTester;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Integrations\TestResult;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;

/**
 * Avalara AvaTax REST v2.
 *
 * Quotes use a SalesOrder (nothing recorded). Paid orders are committed with
 * createoradjust and the order reference as the document code, so a retried commit
 * updates the same document instead of reporting the sale twice.
 */
final class AvalaraTax implements ConnectionTester, TaxService
{
    public function __construct(
        private readonly Http $http,
        private readonly IntegrationVault $vault,
        private readonly PlatformClock $clock,
    ) {}

    public function quote(TaxRequest $request): Money
    {
        $config = $this->config();

        try {
            $response = $this->client($config)->timeout(8)->post('/api/v2/transactions/create', $this->document($config, 'SalesOrder', 'quote', $request, $this->clock->today()->toDateString()));
        } catch (ConnectionException) {
            throw new TaxUnavailable('We could not work out the sales tax just now. You have not been charged. Please try again in a minute.');
        }

        if (! $response->successful()) {
            $message = (string) ($response->json('error.details.0.description') ?? $response->json('error.message') ?? 'Address could not be checked');

            throw new TaxUnavailable('Sales tax could not be calculated for this address: '.$message);
        }

        return self::taxFrom($response->body());
    }

    /** Reads totalTax from the raw JSON, so the amount never passes through a float. */
    public static function taxFrom(string $json): Money
    {
        if (preg_match('/"totalTax"\s*:\s*(\d+)(?:\.(\d{1,2})\d*)?/', $json, $m) !== 1) {
            return Money::zero();
        }

        return Money::of($m[1].'.'.str_pad($m[2] ?? '0', 2, '0'));
    }

    public function commit(Order $order): string
    {
        $config = $this->config();
        $shipTo = Address::fromArray($order->ship_to ?? []);
        $request = new TaxRequest(
            (string) ($order->member_id ?? $order->email),
            $shipTo,
            $order->books_quantity,
            Money::cents($order->subtotalFor('books')),
            Money::cents($order->subtotalFor('shipping')),
        );

        $document = $this->document($config, 'SalesInvoice', $order->reference, $request, $this->clock->businessDate($order->paid_at ?? now()));
        $document['commit'] = true;

        $response = $this->client($config)->timeout(20)->post('/api/v2/transactions/createoradjust', ['createTransactionModel' => $document]);
        $response->throw();

        return (string) $response->json('code', $order->reference);
    }

    public function void(Order $order): void
    {
        $config = $this->config();
        $code = rawurlencode((string) ($order->tax_document_code ?? $order->reference));
        $company = rawurlencode($config->get('company_code'));

        $response = $this->client($config)->timeout(20)->post("/api/v2/companies/{$company}/transactions/{$code}/void", ['code' => 'DocVoided']);

        // Already voided, or never committed: nothing left to undo.
        if (! $response->successful() && $response->status() !== 404 && ! str_contains($response->body(), 'CannotModifyLockedTransaction')) {
            $response->throw();
        }
    }

    public function test(IntegrationConfig $config): TestResult
    {
        try {
            $response = $this->client($config)->timeout(15)->get('/api/v2/utilities/ping');
        } catch (ConnectionException) {
            return TestResult::failed('Could not reach Avalara. Check the server\'s internet connection and try again.');
        }

        if ($response->successful() && $response->json('authenticated') === true) {
            return TestResult::ok('Avalara accepted the Account ID and license key.');
        }

        return TestResult::failed('Avalara did not accept the Account ID and license key. Check both, and that they are from the '.($config->isLive() ? 'live' : 'sandbox').' portal.');
    }

    /** @return array<string, mixed> */
    private function document(IntegrationConfig $config, string $type, string $code, TaxRequest $r, string $date): array
    {
        $lines = [];

        if ($r->booksQuantity > 0) {
            $lines[] = ['number' => '1', 'quantity' => $r->booksQuantity, 'amount' => (float) $r->books->toDecimal(), 'itemCode' => 'BOOKS-PACKAGE', 'description' => 'Books Package', 'taxCode' => $config->get('books_tax_code') ?: null];
        }

        if ($r->shipping->isPositive()) {
            $lines[] = ['number' => '2', 'quantity' => 1, 'amount' => (float) $r->shipping->toDecimal(), 'itemCode' => 'SHIPPING', 'description' => 'Shipping', 'taxCode' => $config->get('shipping_tax_code', 'FR020100')];
        }

        return [
            'type' => $type,
            'code' => $code,
            'companyCode' => $config->get('company_code'),
            'date' => $date,
            'customerCode' => $r->customerCode,
            'currencyCode' => 'USD',
            'addresses' => [
                'shipFrom' => ['line1' => $config->get('origin_line1'), 'city' => $config->get('origin_city'), 'region' => $config->get('origin_region'), 'postalCode' => $config->get('origin_postal_code'), 'country' => 'US'],
                'shipTo' => ['line1' => $r->shipTo->line1, 'line2' => $r->shipTo->line2, 'city' => $r->shipTo->city, 'region' => $r->shipTo->region, 'postalCode' => $r->shipTo->postalCode, 'country' => $r->shipTo->country],
            ],
            'lines' => $lines,
        ];
    }

    private function client(IntegrationConfig $config): PendingRequest
    {
        return $this->http->baseUrl($config->isLive() ? 'https://rest.avatax.com' : 'https://sandbox-rest.avatax.com')
            ->withBasicAuth($config->get('account_id'), $config->get('license_key'))
            ->withHeaders(['X-Avalara-Client' => 'CharmNetworkGlobal; 1.0; Laravel; 1.0'])
            ->acceptJson();
    }

    private function config(): IntegrationConfig
    {
        return $this->vault->config(Provider::Avalara) ?? throw IntegrationNotConfigured::for(Provider::Avalara);
    }
}
