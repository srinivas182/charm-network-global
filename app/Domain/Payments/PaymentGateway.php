<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Support\Money\Money;

/**
 * Card payments. Card numbers never reach CNG's servers: the browser exchanges them
 * for a one-time payment token (NMI Collect.js), and saved cards live in NMI's
 * Customer Vault, of which the platform keeps only the vault id.
 */
interface PaymentGateway
{
    /** nmi, stripe or test: stored on saved cards and orders, so renewals and refunds go back to the same gateway. */
    public function name(): string;

    /** Public key for the secure card fields, or null when the test card form is in use. */
    public function tokenizationKey(): ?string;

    /** Charges a new card and saves it in the vault for auto-ship and installments. */
    public function chargeNewCard(string $paymentToken, Money $amount, string $orderReference, Billing $billing): ChargeResult;

    /** Charges a card already saved in the vault. */
    public function chargeVault(string $vaultId, Money $amount, string $orderReference): ChargeResult;

    /** Saves a new card in the vault without charging it (change card). */
    public function saveCard(string $paymentToken, Billing $billing): ChargeResult;

    /** Cancels an approved charge before it settles. */
    public function void(string $transactionId): ChargeResult;

    /** Returns money for a settled charge (full or partial). */
    public function refund(string $transactionId, Money $amount, string $orderReference): ChargeResult;
}
