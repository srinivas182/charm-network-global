<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Members\Member;
use App\Domain\Payments\Billing;
use App\Domain\Payments\ChargeResult;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentGateways;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Creates orders from quotes and charges them, exactly once per checkout.
 *
 * The browser sends a fresh idempotency key with each checkout page. A double click or
 * a retried request finds the same order and never charges twice.
 */
final class OrderPayments
{
    public function __construct(private readonly PaymentGateways $gateways) {}

    public function open(Quote $quote, string $idempotencyKey, string $source, ?Member $member, string $email, ?Address $shipTo = null, ?int $subscriptionId = null): Order
    {
        $existing = Order::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($quote, $idempotencyKey, $source, $member, $email, $shipTo, $subscriptionId): Order {
                $order = Order::create([
                    'reference' => Order::newReference(),
                    'idempotency_key' => $idempotencyKey,
                    'member_id' => $member?->id,
                    'source' => $source,
                    'books_quantity' => $quote->booksQuantity,
                    'subtotal_cents' => $quote->sum(OrderItem::BOOKS, OrderItem::JOIN_FEE, OrderItem::LUMP_SUM, OrderItem::INSTALMENT)->cents,
                    'shipping_cents' => $quote->sum(OrderItem::SHIPPING)->cents,
                    'tax_cents' => $quote->tax->cents,
                    'total_cents' => $quote->total()->cents,
                    'tax_status' => $quote->booksQuantity > 0 ? 'quoted' : 'none',
                    'ship_to' => $shipTo?->toArray(),
                    'email' => $email,
                    'subscription_id' => $subscriptionId,
                ]);

                $order->items()->createMany($quote->lines);

                return $order;
            });
        } catch (QueryException) {
            // A concurrent request with the same key won the race.
            return Order::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();
        }
    }

    public function chargeNewCard(Order $order, string $paymentToken, Billing $billing): ChargeResult
    {
        $gateway = $this->gateways->active();

        return $this->settle($order, $gateway, fn (): ChargeResult => $gateway->chargeNewCard($paymentToken, $order->total(), $order->reference, $billing));
    }

    public function chargeVault(Order $order, PaymentMethod $method): ChargeResult
    {
        $order->forceFill(['payment_method_id' => $method->id])->save();

        $gateway = $this->gateways->named($method->gateway);

        return $this->settle($order, $gateway, fn (): ChargeResult => $gateway->chargeVault($method->vault_id, $order->total(), $order->reference));
    }

    /** Cancels an approved charge that could not be completed (e.g. the email was taken meanwhile). */
    public function void(Order $order): void
    {
        $sale = $order->transactions()->where(['type' => 'sale', 'result' => ChargeResult::APPROVED])->latest('id')->first();

        if ($sale?->provider_transaction_id !== null) {
            $result = $this->gateways->named((string) ($order->gateway ?? 'test'))->void((string) $sale->provider_transaction_id);
            $this->record($order, 'void', $result);
        }

        $order->forceFill(['status' => Order::STATUS_VOIDED])->save();
    }

    /** @param \Closure(): ChargeResult $charge */
    private function settle(Order $order, PaymentGateway $gateway, \Closure $charge): ChargeResult
    {
        if ($order->isPaid()) {
            return new ChargeResult(ChargeResult::APPROVED, 'Already paid');
        }

        if ($order->status !== Order::STATUS_PENDING) {
            // Never charge the same order twice; a new attempt needs a new checkout key.
            return new ChargeResult(ChargeResult::DECLINED, 'This payment attempt has already been processed');
        }

        $result = $charge();
        $this->record($order, 'sale', $result);

        $order->forceFill(['gateway' => $gateway->name()] + ($result->approved()
            ? ['status' => Order::STATUS_PAID, 'paid_at' => now(), 'provider_transaction_id' => $result->transactionId]
            : ['status' => Order::STATUS_FAILED]))->save();

        return $result;
    }

    public function record(Order $order, string $type, ChargeResult $result, ?int $amountCents = null): void
    {
        $order->transactions()->create([
            'type' => $type,
            'result' => $result->result,
            'provider_transaction_id' => $result->transactionId,
            'response_code' => $result->responseCode,
            'message' => mb_substr($result->message, 0, 255),
            'amount_cents' => $amountCents ?? $order->total_cents,
        ]);
    }
}
