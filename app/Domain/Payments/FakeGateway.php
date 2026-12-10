<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Support\Money\Money;
use Illuminate\Support\Str;

/**
 * Stand-in used outside production until NMI keys are saved (A15).
 *
 * Test tokens from the local card form: "fake-ok" approves, "fake-decline" declines,
 * "fake-vault-decline" approves now but declines every later charge to the saved card.
 * A vault id containing "decline" declines every later charge, which is how tests
 * simulate a failed auto-ship renewal.
 */
final class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'test';
    }

    public function refund(string $transactionId, Money $amount, string $orderReference): ChargeResult
    {
        return new ChargeResult(ChargeResult::APPROVED, 'Refund approved', 'fake-refund-'.Str::random(8));
    }

    public function tokenizationKey(): ?string
    {
        return null;
    }

    public function chargeNewCard(string $paymentToken, Money $amount, string $orderReference, Billing $billing): ChargeResult
    {
        if (str_starts_with($paymentToken, 'fake-decline')) {
            return new ChargeResult(ChargeResult::DECLINED, 'Do not honor', responseCode: '201');
        }

        return new ChargeResult(ChargeResult::APPROVED, 'SUCCESS', 'fake-'.Str::random(10), $this->vaultIdFor($paymentToken), '100');
    }

    public function chargeVault(string $vaultId, Money $amount, string $orderReference): ChargeResult
    {
        if (str_contains($vaultId, 'decline')) {
            return new ChargeResult(ChargeResult::DECLINED, 'Insufficient funds', responseCode: '202');
        }

        return new ChargeResult(ChargeResult::APPROVED, 'SUCCESS', 'fake-'.Str::random(10), $vaultId, '100');
    }

    public function saveCard(string $paymentToken, Billing $billing): ChargeResult
    {
        return new ChargeResult(ChargeResult::APPROVED, 'Customer Added', null, $this->vaultIdFor($paymentToken), '100');
    }

    public function void(string $transactionId): ChargeResult
    {
        return new ChargeResult(ChargeResult::APPROVED, 'Transaction Void Successful', $transactionId);
    }

    private function vaultIdFor(string $token): string
    {
        return 'fake-vault-'.(str_contains($token, 'vault-decline') ? 'decline-' : '').Str::lower(Str::random(8));
    }
}
