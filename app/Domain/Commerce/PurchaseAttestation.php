<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

/**
 * Books checkout certification ("box 1").
 *
 * Sprint 24d asked members to confirm the book was for their own use. CNG replaced that on
 * 23 Dec 2026 with its "Customer Verification & Auto-Ship Certification": the member promises a
 * genuine retail customer has been arranged before the purchase. It is a promise only; it does not
 * change how commissions are paid. ("For my own use", which would switch commissions off for that
 * order, is left out for now at CNG's request.) Recorded on the order with its version.
 */
final class PurchaseAttestation
{
    public const VERSION = '2026-12-28'; // 28 Dec: US spelling, Oxford comma, first person (meaning unchanged)

    public const FIELD = 'certify_retail_customer';

    /** @return array<string, list<string>> */
    public static function rule(): array
    {
        return [self::FIELD => ['accepted']];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        $message = __('Please check the customer verification certification to continue.');

        return [self::FIELD.'.accepted' => is_string($message) ? $message : ''];
    }

    /** Stamps the order(s) created by this checkout. */
    public static function record(string $idempotencyKey): void
    {
        Order::query()->where('idempotency_key', $idempotencyKey)->whereNull('attested_at')
            ->update(['attested_at' => now(), 'attestation_version' => self::VERSION]);
    }
}
