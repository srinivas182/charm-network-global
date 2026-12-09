<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\CompPlan\CompPlan;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Domain\Tax\TaxRequest;
use App\Domain\Tax\TaxService;
use App\Support\Money\Money;

/**
 * Prices Books orders and annual fees from the live comp plan, and asks the tax
 * service for the sales tax on the Books and shipping lines only.
 */
final class Pricing
{
    public function __construct(private readonly CompPlanRepository $plans, private readonly TaxService $tax) {}

    /** The join payment: annual plan (lump sum, or the join fee for instalments) plus the first Books Package. */
    public function join(string $annualPlan, Address $shipTo, string $customerCode): Quote
    {
        $plan = $this->plans->current();
        $fee = $annualPlan === Member::PLAN_LUMP_SUM
            ? $this->line(OrderItem::LUMP_SUM, 'Annual membership (one payment)', $plan->lumpSum())
            : $this->line(OrderItem::JOIN_FEE, 'Annual membership: join fee', $plan->joinFee());

        return $this->books($plan, $shipTo, $customerCode, [$fee]);
    }

    public function booksOnly(Address $shipTo, string $customerCode): Quote
    {
        return $this->books($this->plans->current(), $shipTo, $customerCode);
    }

    public function instalment(int $sequence, Money $amount): Quote
    {
        return new Quote([$this->line(OrderItem::INSTALMENT, "Annual membership: instalment {$sequence}", $amount)], 0, Money::zero());
    }

    /** @param list<array{kind: string, description: string, quantity: int, amount_cents: int, commissionable: bool}> $extra */
    private function books(CompPlan $plan, Address $shipTo, string $customerCode, array $extra = []): Quote
    {
        $books = $plan->booksPrice();
        $shipping = $plan->shippingFor($shipTo->isUnitedStates());
        $tax = $this->tax->quote(new TaxRequest($customerCode, $shipTo, 1, $books, $shipping));

        return new Quote([
            ...$extra,
            $this->line(OrderItem::BOOKS, 'Books Package', $books, commissionable: true),
            $this->line(OrderItem::SHIPPING, $shipTo->isUnitedStates() ? 'Shipping (US)' : 'Shipping (international)', $shipping),
        ], 1, $tax);
    }

    /** @return array{kind: string, description: string, quantity: int, amount_cents: int, commissionable: bool} */
    private function line(string $kind, string $description, Money $amount, bool $commissionable = false): array
    {
        return ['kind' => $kind, 'description' => $description, 'quantity' => 1, 'amount_cents' => $amount->cents, 'commissionable' => $commissionable];
    }
}
