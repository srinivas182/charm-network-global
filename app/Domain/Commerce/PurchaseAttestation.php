<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

/**
 * Sprint 24d · Checkout attestation: at every Books checkout the member confirms the purchase is
 * for their own use, not bought only to qualify or to stockpile (an inventory-loading safeguard).
 * Recorded on the order. Wording TO BE CONFIRMED by CNG's counsel.
 */
final class PurchaseAttestation
{
    /** @return array<string, list<string>> */
    public static function rule(): array
    {
        return ['attest_personal_use' => ['accepted']];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['attest_personal_use.accepted' => 'Please confirm the book is for your own use.'];
    }

    /** Stamps the order(s) created by this checkout. */
    public static function record(string $idempotencyKey): void
    {
        Order::query()->where('idempotency_key', $idempotencyKey)->whereNull('attested_at')->update(['attested_at' => now()]);
    }
}
