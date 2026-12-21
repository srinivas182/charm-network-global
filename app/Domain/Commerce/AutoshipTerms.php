<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\CompPlan\CompPlanRepository;

/**
 * Sprint 24c · The auto-ship terms a member agrees to, built from the live comp plan so the
 * words always match what is charged. Shown next to the consent box (join step 4 and Books &
 * auto-ship) and repeated in the confirmation email the member keeps.
 *
 * Wording TO BE CONFIRMED by CNG and its counsel. When the wording changes, raise VERSION so
 * each subscription records which version the member agreed to.
 */
final class AutoshipTerms
{
    public const VERSION = '2026-12-21';

    public function __construct(private readonly CompPlanRepository $plans) {}

    /**
     * @return array{version: string, priceCents: int, shippingUsCents: int, shippingInternationalCents: int, cycleDays: int, reminderDays: int, retryDays: list<int>}
     */
    public function toArray(): array
    {
        $plan = $this->plans->current();
        $prices = $plan->publicPrices();

        return [
            'version' => self::VERSION,
            'priceCents' => $prices['books_cents'],
            'shippingUsCents' => $prices['shipping_us_cents'],
            'shippingInternationalCents' => $prices['shipping_international_cents'],
            'cycleDays' => $plan->cycleDays(),
            'reminderDays' => (int) $plan->rule('autoship_reminder_days'),
            'retryDays' => $plan->autoshipRetryDays(),
        ];
    }

    /**
     * Validation rule: the consent box must be ticked whenever auto-ship is chosen.
     *
     * @return array<string, list<string>>
     */
    public static function consentRule(): array
    {
        return ['autoship_terms' => ['accepted_if:autoship,true']];
    }
}
