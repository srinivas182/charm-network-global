<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Settings\CompanyDetails;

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
    /** Sprint 25b · CNG's box 2 wording (23 Dec 2026): optional, one-click cancel, support contact. */
    public const VERSION = '2026-12-28'; // 28 Dec: US spelling, Oxford commas, first person (meaning unchanged)

    /** Business days before a charge by which a cancellation through support must arrive. */
    public const SUPPORT_NOTICE_BUSINESS_DAYS = 2;

    public function __construct(private readonly CompPlanRepository $plans, private readonly CompanyDetails $company) {}

    /**
     * @return array{version: string, priceCents: int, shippingUsCents: int, shippingInternationalCents: int, cycleDays: int, reminderDays: int, retryDays: list<int>, support: string, descriptor: string|null, noticeBusinessDays: int, cancelUrl: string}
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
            'support' => $this->support(),
            'descriptor' => $this->company->get()['billing_descriptor'],
            'noticeBusinessDays' => self::SUPPORT_NOTICE_BUSINESS_DAYS,
            'cancelUrl' => url('/books').'#autoship',
        ];
    }

    /** How to reach support: the email and phone CNG entered on A23, or the help center. */
    public function support(): string
    {
        $c = $this->company->get();
        $parts = array_values(array_filter([$c['support_email'], $c['support_phone']]));

        return $parts === [] ? url('/help') : implode(' / ', $parts);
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
