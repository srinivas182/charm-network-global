<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Api\ApiResources;
use App\Domain\Commissions\CommissionEngine;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Domain\Payments\ChargeResult;
use App\Domain\Payments\PaymentGateways;
use App\Domain\Webhooks\WebhookEvent;
use App\Domain\Webhooks\Webhooks;
use App\Jobs\CancelPrintJob;
use App\Jobs\ScanMemberRisk;
use App\Jobs\VoidOrderTax;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Refunds and chargebacks (M10). One action reverses everything (spec 3.6):
 *  - the money, through the gateway that took the payment;
 *  - 100% of the order's commissions on every level (reversing ledger lines; released money
 *    makes the earner's balance negative, which freezes withdrawals until recovered);
 *  - the Avalara record (voided on the queue);
 *  - the print job, if Lulu has not started it.
 * A chargeback also records the $50.00 fee against the buyer's wallet.
 *
 * TO BE CONFIRMED by William: whether a refunded Books order still counts as the cycle's
 * Books purchase. Until then, status is not changed by a refund.
 */
final class Refunds
{
    public function __construct(
        private readonly PaymentGateways $gateways,
        private readonly OrderPayments $payments,
        private readonly CommissionEngine $commissions,
        private readonly CompPlanRepository $plans,
        private readonly AuditLogger $audit,
        private readonly Webhooks $webhooks,
    ) {}

    /**
     * Refunds a paid platform order in full. When $atGateway is false the money was already
     * returned outside the platform (e.g. in the NMI or Stripe dashboard) and only the
     * reversals are recorded.
     */
    public function refund(Order $order, string $reason, ?User $actor, bool $atGateway = true, bool $cancelMembership = false): ChargeResult
    {
        if ($order->status !== Order::STATUS_PAID) {
            throw new InvalidArgumentException('Only paid orders can be refunded (this one is '.$order->status.').');
        }

        if ($atGateway) {
            $result = $order->provider_transaction_id === null
                ? new ChargeResult(ChargeResult::ERROR, 'No gateway transaction is recorded for this order')
                : $this->gateways->named((string) ($order->gateway ?? 'test'))->refund($order->provider_transaction_id, $order->total(), $order->reference);

            $this->payments->record($order, 'refund', $result);

            if (! $result->approved()) {
                return $result;
            }
        } else {
            $result = new ChargeResult(ChargeResult::APPROVED, 'Refunded outside the platform');
        }

        DB::transaction(function () use ($order, $reason, $actor, $cancelMembership): void {
            $order->forceFill(['status' => Order::STATUS_REFUNDED, 'refunded_at' => now()])->save();
            $reversed = $this->reverseEverything($order, 'Refund of '.$order->reference.': '.$reason);

            if ($cancelMembership && $order->member !== null) {
                $this->cancelMembership($order->member);
            }

            $this->webhooks->emit(WebhookEvent::OrderRefunded, ['order' => ApiResources::order($order), 'kind' => 'refund'], $order->member);
            $this->audit->record('order.refunded', $order, $reason, [
                'amount' => $order->total()->format(),
                'commission_lines_reversed' => $reversed,
                'membership_cancelled' => $cancelMembership,
            ], $actor);
        });

        return $result;
    }

    /** Records a chargeback (from a gateway notification or entered by staff). Safe to receive twice. */
    public function chargeback(Order $order, string $gateway, ?string $providerRef, string $reason, ?User $actor = null): Chargeback
    {
        if ($providerRef !== null) {
            $existing = Chargeback::query()->where(['gateway' => $gateway, 'provider_ref' => $providerRef])->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($order, $gateway, $providerRef, $reason, $actor): Chargeback {
            $fee = Money::cents((int) ($this->plans->current()->toArray()['fees']['chargeback_fee_cents'] ?? 5000));
            $wasPaid = $order->status === Order::STATUS_PAID;

            $chargeback = Chargeback::create([
                'order_id' => $order->id,
                'member_id' => $order->member_id,
                'gateway' => $gateway,
                'provider_ref' => $providerRef,
                'amount_cents' => $order->total_cents,
                'fee_cents' => $fee->cents,
                'reason' => mb_substr($reason, 0, 500),
                'recorded_by' => $actor?->id,
            ]);

            $order->forceFill(['status' => Order::STATUS_CHARGED_BACK, 'refunded_at' => $order->refunded_at ?? now()])->save();
            $this->webhooks->emit(WebhookEvent::OrderRefunded, ['order' => ApiResources::order($order), 'kind' => 'chargeback'], $order->member);

            if ($order->member_id !== null) {
                ScanMemberRisk::dispatch($order->member_id)->afterCommit(); // repeated chargebacks hold payouts
            }

            if ($wasPaid) {
                $this->reverseEverything($order, 'Chargeback on '.$order->reference);
            }

            if ($order->member_id !== null && $fee->isPositive()) {
                $now = CarbonImmutable::now();
                CommissionEntry::create([
                    'member_id' => $order->member_id,
                    'kind' => CommissionEntry::CHARGEBACK_FEE,
                    'source_type' => 'books_order',
                    'source_id' => $order->id,
                    'source_ref' => $order->reference,
                    'rule_code' => 'chargeback_fee',
                    'rule_detail' => 'Chargeback fee for order '.$order->reference,
                    'gross_cents' => -$fee->cents,
                    'net_cents' => -$fee->cents,
                    'plan_version' => $this->plans->current()->version,
                    'earned_at' => $now,
                    'release_at' => $now,
                ]);
            }

            $this->audit->record('order.charged_back', $order, $reason, ['gateway' => $gateway, 'provider_ref' => $providerRef, 'fee' => $fee->format()], $actor);

            return $chargeback;
        });
    }

    private function reverseEverything(Order $order, string $why): int
    {
        $reversed = $this->commissions->reverse('books_order', $order->id, $why);

        if ($order->tax_status === 'committed') {
            VoidOrderTax::dispatch($order->id)->afterCommit();
        }

        if ($order->hasBooks()) {
            CancelPrintJob::dispatch($order->id)->afterCommit();
        }

        return $reversed;
    }

    /** 3-day cancellation of a new membership: the account is closed and auto-ship stops. */
    private function cancelMembership(Member $member): void
    {
        $member->forceFill(['status' => Member::STATUS_CANCELLED])->save();
        $member->subscription?->forceFill(['status' => Subscription::CANCELLED, 'cancelled_at' => now()])->save();
        FeeSchedule::query()->where(['member_id' => $member->id, 'status' => FeeSchedule::DUE])->update(['status' => FeeSchedule::WAIVED]);
    }
}
