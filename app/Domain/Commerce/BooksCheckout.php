<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Members\Member;
use App\Domain\Payments\Billing;
use App\Domain\Payments\ChargeResult;

/**
 * A member buys a one-time Books Package (D6), or restarts from dormancy (D4), with the
 * saved card or a new one. Counts as this cycle's Books purchase. Under plans before 23 Dec 2026
 * clothing also needed auto-ship; from then on any Books purchase opens it (Sprint 25b).
 */
final class BooksCheckout
{
    public function __construct(
        private readonly Pricing $pricing,
        private readonly OrderPayments $payments,
        private readonly BooksOrders $books,
    ) {}

    /** @return array{0: Order, 1: ChargeResult} */
    public function buy(Member $member, Address $shipTo, ?CardDetails $newCard, string $idempotencyKey): array
    {
        $member->loadMissing('user');
        $quote = $this->pricing->booksOnly($shipTo, (string) $member->id);
        $order = $this->payments->open($quote, $idempotencyKey, Order::SOURCE_ONE_TIME, $member, $member->user->email, $shipTo);

        if ($newCard !== null) {
            $result = $this->payments->chargeNewCard($order, $newCard->token, new Billing($member->user->email, $shipTo));

            if ($result->approved() && $result->vaultId !== null) {
                $method = $newCard->saveFor($member->id, $result->vaultId, (string) $order->fresh()?->gateway);
                $order->forceFill(['payment_method_id' => $method->id])->save();
                $member->subscription()->where('status', '!=', Subscription::CANCELLED)->update(['payment_method_id' => $method->id]);
            }
        } else {
            $method = $member->defaultPaymentMethod();
            $result = $method === null
                ? new ChargeResult(ChargeResult::DECLINED, 'No saved card')
                : $this->payments->chargeVault($order, $method);
        }

        if ($result->approved()) {
            $order->setRelation('member', $member);
            $this->books->afterPaid($order);
        }

        return [$order, $result];
    }
}
