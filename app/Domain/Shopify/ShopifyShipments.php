<?php

declare(strict_types=1);

namespace App\Domain\Shopify;

use App\Domain\Members\Member;
use App\Notifications\ClothingShipped;
use App\Support\TestMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sprint 29g · Keeps each clothing order's packages up to date from Shopify.
 *
 * Packages arrive three ways, all handled here and all safe to repeat:
 *  - the `fulfillments` list inside orders/paid and orders/updated payloads;
 *  - fulfillments/create and fulfillments/update webhooks (carrier status changes such as
 *    "out for delivery" and "delivered" come this way);
 *  - the nightly reconciliation, which reads the same fields through the Admin API.
 *
 * The member who bought the order gets an in-app alert when it ships and when it is delivered
 * (Shopify already emails the customer). Retail customers are never shown tracking in the back office.
 */
final class ShopifyShipments
{
    /** Alerts are only sent for changes this recent, so a first sync of old orders sends nothing. */
    private const ALERT_WITHIN_DAYS = 3;

    /** @param  list<mixed>  $fulfillments  the order payload's `fulfillments` list */
    public function syncFromOrder(ShopifyOrder $order, array $fulfillments): void
    {
        foreach ($fulfillments as $fulfillment) {
            if (is_array($fulfillment)) {
                $this->upsert($order, $fulfillment);
            }
        }
    }

    /**
     * A fulfillments/create or fulfillments/update webhook. Returns null when the order is not
     * synced yet: orders/paid (or the nightly check) brings the order and its packages together.
     *
     * @param  array<string, mixed>  $payload
     */
    public function applyFulfillment(array $payload): ?ShopifyShipment
    {
        $orderId = (int) ($payload['order_id'] ?? 0);

        return DB::transaction(function () use ($orderId, $payload): ?ShopifyShipment {
            $order = ShopifyOrder::query()->where('shopify_order_id', $orderId)->lockForUpdate()->first();

            return $order === null ? null : $this->upsert($order, $payload);
        });
    }

    /** @param  array<string, mixed>  $data  one fulfillment (webhook shape) */
    private function upsert(ShopifyOrder $order, array $data): ?ShopifyShipment
    {
        $id = (int) ($data['id'] ?? 0);

        if ($id === 0) {
            return null;
        }

        $shipment = ShopifyShipment::query()->firstOrNew(['shopify_fulfillment_id' => $id]);
        $updatedAt = $this->time($data['updated_at'] ?? null) ?? $this->time($data['created_at'] ?? null);

        // Webhooks can arrive out of order: never let an older update overwrite a newer one.
        if ($shipment->exists && $updatedAt !== null && $shipment->status_updated_at !== null && $updatedAt->lessThan($shipment->status_updated_at)) {
            return $shipment;
        }

        $shipmentStatus = $this->text($data['shipment_status'] ?? null, 30);
        $lines = array_values(array_filter((array) ($data['line_items'] ?? []), 'is_array'));

        $shipment->fill([
            'shopify_order_id' => $order->id,
            'status' => $this->text($data['status'] ?? null, 20) ?? 'success',
            'shipment_status' => $shipmentStatus === null ? null : strtolower($shipmentStatus),
            'carrier' => $this->text($data['tracking_company'] ?? null, 80),
            'tracking_number' => $this->text($data['tracking_number'] ?? ($data['tracking_numbers'][0] ?? null), 80),
            'tracking_url' => $this->url($data['tracking_url'] ?? ($data['tracking_urls'][0] ?? null)),
            'service' => $this->text($data['service'] ?? null, 80),
            'vendor' => $this->text($lines[0]['vendor'] ?? null, 120),
            'item_count' => min(65535, array_sum(array_map(fn (array $l): int => max(0, (int) ($l['quantity'] ?? 0)), $lines))),
            'shipped_at' => $shipment->shipped_at ?? $this->time($data['created_at'] ?? null) ?? CarbonImmutable::now(),
            'status_updated_at' => $updatedAt ?? CarbonImmutable::now(),
        ]);

        if ($shipment->shipment_status === 'delivered' && $shipment->delivered_at === null) {
            $shipment->delivered_at = $this->time($data['delivered_at'] ?? null) ?? $shipment->status_updated_at;
        }

        if ($shipment->isDirty()) {
            $shipment->save();
        }

        $this->alert($order, $shipment);

        return $shipment;
    }

    /** In-app alert to the member who bought the order, once per state (shipped, then delivered). */
    private function alert(ShopifyOrder $order, ShopifyShipment $shipment): void
    {
        $state = $shipment->state();

        if (! in_array($state, [OrderTracking::SHIPPED, OrderTracking::DELIVERED], true) || $shipment->notified_state === $state
            || ($state === OrderTracking::SHIPPED && $shipment->notified_state === OrderTracking::DELIVERED)) {
            return;
        }

        $recent = $shipment->status_updated_at === null || $shipment->status_updated_at->greaterThan(CarbonImmutable::now()->subDays(self::ALERT_WITHIN_DAYS));
        $member = $this->owner($order);

        if ($recent && $member !== null) {
            $member->loadMissing('user');
            $member->user->notify((new ClothingShipped($order->name, $state === OrderTracking::DELIVERED, $shipment->tracking_url))->afterCommit());
        }

        $shipment->forceFill(['notified_state' => $state])->save();
    }

    /**
     * The member whose own order this is: the buyer, or a member whose account email is the
     * order's email (a store customer who joined later). Never the member who referred a customer.
     */
    public function owner(ShopifyOrder $order): ?Member
    {
        if ($order->buyer_member_id !== null) {
            return Member::query()->find($order->buyer_member_id);
        }

        $email = $order->email;

        if ($email === null) {
            return null;
        }

        return Member::query()->whereHas('user', fn ($q) => $q->whereRaw('lower(email) = ?', [strtolower($email)])
            ->when(! TestMode::on(), fn ($v) => $v->whereNotNull('email_verified_at')))->first();
    }

    private function text(mixed $value, int $max): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /** Only http(s) links are kept, so a tracking link can never run script in the back office. */
    private function url(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 500) {
            return null;
        }

        $value = trim($value);

        return preg_match('#^https?://[^\s<>"]+$#i', $value) === 1 ? $value : null;
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
