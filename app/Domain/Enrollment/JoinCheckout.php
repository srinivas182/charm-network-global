<?php

declare(strict_types=1);

namespace App\Domain\Enrollment;

use App\Domain\Commerce\Address;
use App\Domain\Commerce\AnnualFees;
use App\Domain\Commerce\Autoship;
use App\Domain\Commerce\BooksOrders;
use App\Domain\Commerce\CardDetails;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\OrderPayments;
use App\Domain\Commerce\Pricing;
use App\Domain\Commerce\Quote;
use App\Domain\Members\Member;
use App\Domain\Payments\Billing;
use App\Domain\Payments\ChargeResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * D1 step 4: one payment for the annual plan and the first Books Package.
 *
 * Nothing is created until the card is approved. Then, in one transaction: the account
 * and member ID, placement under the sponsor, the saved card, the fee schedule, the
 * auto-ship (Option 1), and the first cycle. If anything fails after approval (e.g. the
 * email was taken by another sign-up meanwhile) the charge is voided.
 */
final class JoinCheckout
{
    public function __construct(
        private readonly Pricing $pricing,
        private readonly OrderPayments $payments,
        private readonly EnrollmentService $enrollment,
        private readonly AnnualFees $fees,
        private readonly Autoship $autoship,
        private readonly BooksOrders $books,
    ) {}

    public function quote(EnrollmentDraft $draft, Address $shipTo): Quote
    {
        return $this->pricing->join((string) $draft->annual_plan, $shipTo, $draft->email);
    }

    /**
     * @param  array{ip?: string|null, user_agent?: string|null}  $context  for the agreement records
     * @return array{0: ?Member, 1: ChargeResult}
     */
    public function pay(EnrollmentDraft $draft, bool $autoship, Address $shipTo, CardDetails $card, string $idempotencyKey, array $context): array
    {
        $this->enrollment->assertCanComplete($draft);

        $order = $this->payments->open($this->quote($draft, $shipTo), $idempotencyKey, Order::SOURCE_JOIN, null, $draft->email, $shipTo);
        $result = $this->payments->chargeNewCard($order, $card->token, new Billing($draft->email, $shipTo));

        if (! $result->approved()) {
            return [null, $result];
        }

        if ($order->member_id !== null) {
            return [Member::query()->findOrFail($order->member_id), $result]; // a repeated submit of a completed join
        }

        try {
            $member = DB::transaction(function () use ($draft, $order, $autoship, $shipTo, $card, $result, $context): Member {
                $member = $this->enrollment->complete($draft, $context);
                $order->forceFill(['member_id' => $member->id])->save();

                if ($result->vaultId === null) {
                    throw new \RuntimeException('The card was approved but not saved in the vault.');
                }

                $method = $card->saveFor($member->id, $result->vaultId, (string) $order->fresh()?->gateway);
                $order->forceFill(['payment_method_id' => $method->id])->save();

                $this->fees->scheduleAtJoin($member, $order);

                $order->setRelation('member', $member);
                $this->books->afterPaid($order);

                if ($autoship) {
                    $member->refresh();
                    $this->autoship->start($member, $shipTo, $method, $member->openCycle()->ends_on ?? now()->addDays(30)->toImmutable());
                }

                return $member;
            });
        } catch (Throwable $e) {
            $this->payments->void($order);

            if ($e instanceof ValidationException) {
                throw $e;
            }

            throw ValidationException::withMessages(['card' => 'Something went wrong after your card was approved, so the payment was cancelled. Please try again.']);
        }

        return [$member, $result];
    }
}
