<?php

use App\Domain\Commerce\Address;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Payments\Billing;
use App\Domain\Payments\Nmi\NmiGateway;
use App\Domain\Tax\AvalaraTax;
use App\Domain\Tax\TaxRequest;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => installPlatform());

it('reads NMI approvals and declines, sending the order reference and saving the card to the vault', function () {
    app(IntegrationVault::class)->save(Provider::Nmi, Mode::Sandbox, ['security_key' => 'sk', 'tokenization_key' => 'pk'], owner());
    Http::fake(['secure.nmi.com/api/transact.php' => Http::sequence()
        ->push('response=1&responsetext=SUCCESS&authcode=123456&transactionid=9001&response_code=100&customer_vault_id=444')
        ->push('response=2&responsetext=DECLINE&transactionid=9002&response_code=200'),
    ]);
    $gateway = app(NmiGateway::class);
    $billing = new Billing('a@example.com', Address::fromArray(shipToUs()));

    $ok = $gateway->chargeNewCard('tok', Money::cents(25332), 'CNG-ABC', $billing);
    $no = $gateway->chargeVault('444', Money::cents(21999), 'CNG-DEF');

    expect($ok->approved())->toBeTrue()->and($ok->vaultId)->toBe('444')->and($ok->transactionId)->toBe('9001')
        ->and($no->approved())->toBeFalse()->and($no->memberMessage())->toContain('DECLINE');

    Http::assertSent(fn ($r) => $r['amount'] === '253.32' && $r['orderid'] === 'CNG-ABC' && $r['customer_vault'] === 'add_customer');
});

it('asks Avalara for tax on Books and shipping only and reads it without floats', function () {
    app(IntegrationVault::class)->save(Provider::Avalara, Mode::Sandbox, ['account_id' => '1', 'license_key' => 'L', 'company_code' => 'CNG', 'origin_line1' => '1 Main', 'origin_city' => 'Miami', 'origin_region' => 'FL', 'origin_postal_code' => '33101'], owner());
    Http::fake(['sandbox-rest.avatax.com/*' => Http::response('{"code":"x","totalTax":15.4,"lines":[]}')]);

    $tax = app(AvalaraTax::class)->quote(new TaxRequest('3334', Address::fromArray(shipToUs()), 1, Money::cents(19999), Money::cents(2000)));

    expect($tax->cents)->toBe(1540)
        ->and(AvalaraTax::taxFrom('{"totalTax":0}')->cents)->toBe(0)
        ->and(AvalaraTax::taxFrom('{"totalTax":12.345}')->cents)->toBe(1234);

    Http::assertSent(fn ($r) => count($r['lines']) === 2 && $r['lines'][1]['taxCode'] === 'FR020100' && $r['type'] === 'SalesOrder');
});
