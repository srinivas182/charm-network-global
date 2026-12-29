<?php

declare(strict_types=1);

namespace App\Domain\Shopify;

use App\Domain\Commerce\Fulfilment;
use App\Domain\Commerce\Order;
use App\Domain\Members\Member;
use App\Support\TestMode;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sprint 29g · "My orders": every order a distributor bought (clothing from billyisaac.shop and
 * Books from the platform) with its packages and tracking, and the orders of customers who
 * bought through their link, with status only.
 *
 * Privacy: a customer's package belongs to the customer, so customer orders never show the
 * address, carrier or tracking link, only the order number, date, amount and delivery state.
 */
final class MemberOrders
{
    private const LIMIT = 200;

    /**
     * @return array{mine: list<array<string, mixed>>, customers: list<array<string, mixed>>, counts: array<string, int>}
     */
    public function for(Member $member): array
    {
        $member->loadMissing('user:id,email,email_verified_at');
        $mine = [...$this->clothing($member), ...$this->books($member)];
        usort($mine, fn (array $a, array $b): int => strcmp((string) $b['orderedAt'], (string) $a['orderedAt']));

        $customers = array_values(ShopifyOrder::query()->with('shipments')
            ->where('credited_member_id', $member->id)->where('attribution', '!=', ShopifyOrder::BY_MEMBER_EMAIL)
            ->latest('ordered_at')->limit(self::LIMIT)->get()
            ->map(fn (ShopifyOrder $o): array => [
                'name' => $o->name,
                'orderedAt' => $o->ordered_at->toIso8601String(),
                'amountCents' => $o->volume_cents,
                'state' => $o->trackingState(),
                'packages' => $o->shipments->filter(fn (ShopifyShipment $s): bool => $s->isActive())->count(),
            ])->all());

        $counts = ['all' => count($mine), 'onTheWay' => 0, 'delivered' => 0];
        foreach ($mine as $row) {
            $counts['onTheWay'] += in_array($row['state'], [OrderTracking::SHIPPED, OrderTracking::PARTLY_SHIPPED, OrderTracking::OUT_FOR_DELIVERY, OrderTracking::PREPARING], true) ? 1 : 0;
            $counts['delivered'] += $row['state'] === OrderTracking::DELIVERED ? 1 : 0;
        }

        return ['mine' => array_slice($mine, 0, self::LIMIT), 'customers' => $customers, 'counts' => $counts];
    }

    /** @return list<array<string, mixed>> */
    private function clothing(Member $member): array
    {
        $email = strtolower((string) $member->user->email);
        // A store customer who joined later sees their earlier orders too (same email, verified).
        $sameEmail = $email !== '' && ($member->user->email_verified_at !== null || TestMode::on());

        return array_values(ShopifyOrder::query()->with('shipments')
            ->where(fn (Builder $q) => $q->where('buyer_member_id', $member->id)
                ->when($sameEmail, fn (Builder $w) => $w->orWhere(fn (Builder $e) => $e->whereNull('buyer_member_id')->whereRaw('lower(email) = ?', [$email]))))
            ->latest('ordered_at')->limit(self::LIMIT)->get()
            ->map(fn (ShopifyOrder $o): array => [
                'kind' => 'clothing',
                'name' => $o->name,
                'orderedAt' => $o->ordered_at->toIso8601String(),
                'amountCents' => $o->volume_cents,
                'state' => $o->trackingState(),
                'countsForRank' => $o->buyer_member_id === $member->id,
                'packages' => $o->shipments->map(fn (ShopifyShipment $s): array => [
                    'id' => $s->id,
                    'state' => $s->state(),
                    'shipper' => $s->shipper(),
                    'carrier' => $s->carrier,
                    'trackingNumber' => $s->tracking_number,
                    'trackingUrl' => $s->tracking_url,
                    'items' => $s->item_count,
                    'shippedAt' => $s->shipped_at?->toIso8601String(),
                    'deliveredAt' => $s->delivered_at?->toIso8601String(),
                    'updatedAt' => $s->status_updated_at?->toIso8601String(),
                ])->values()->all(),
            ])->all());
    }

    /** @return list<array<string, mixed>> */
    private function books(Member $member): array
    {
        return array_values(Order::query()->with('fulfilment')->where('member_id', $member->id)->where('books_quantity', '>', 0)
            ->whereIn('status', [Order::STATUS_PAID, Order::STATUS_REFUNDED, Order::STATUS_CHARGED_BACK])
            ->latest('id')->limit(self::LIMIT)->get()
            ->map(function (Order $o): array {
                $print = $o->fulfilment;
                $state = match (true) {
                    $o->status !== Order::STATUS_PAID => OrderTracking::REFUNDED,
                    $print === null => OrderTracking::PREPARING,
                    $print->status === Fulfilment::SHIPPED => OrderTracking::SHIPPED,
                    $print->status === Fulfilment::PROBLEM => OrderTracking::PROBLEM,
                    $print->status === Fulfilment::CANCELLED => OrderTracking::CANCELED,
                    default => OrderTracking::PREPARING,
                };

                return [
                    'kind' => 'books',
                    'name' => $o->reference,
                    'orderedAt' => ($o->paid_at ?? $o->created_at)?->toIso8601String(),
                    'amountCents' => $o->total_cents,
                    'state' => $state,
                    'countsForRank' => false,
                    'packages' => $print === null || $print->status !== Fulfilment::SHIPPED ? [] : [[
                        'id' => -$print->id,
                        'state' => OrderTracking::SHIPPED,
                        'shipper' => 'Lulu',
                        'carrier' => null,
                        'trackingNumber' => null,
                        'trackingUrl' => $print->tracking_url,
                        'items' => $o->books_quantity,
                        'shippedAt' => $print->updated_at?->toIso8601String(),
                        'deliveredAt' => null,
                        'updatedAt' => $print->updated_at?->toIso8601String(),
                    ]],
                ];
            })->all());
    }
}
