<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Domain\Payments\Billing;
use App\Domain\Payments\ChargeResult;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Tax\TaxUnavailable;
use App\Notifications\AutoshipConfirmed;
use App\Notifications\AutoshipUpcoming;
use App\Notifications\PaymentDeclined;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Monthly Books auto-ship (D6, A4).
 *
 * - The renewal is charged on the first day of the member's next cycle, so it always
 *   counts for that cycle.
 * - A declined renewal is retried on the plan's retry days (default 2 and 5 days later:
 *   3 attempts over 5 days). Each decline emails the member a one-tap link to change card;
 *   a new card is charged straight away.
 * - A declined renewal pays no commissions, prints nothing and does not extend Active status.
 * - Members can skip one month, move the date within the cycle, or cancel (with an SMS code).
 */
final class Autoship
{
    public function __construct(
        private readonly CompPlanRepository $plans,
        private readonly PlatformClock $clock,
        private readonly Pricing $pricing,
        private readonly OrderPayments $payments,
        private readonly PaymentGateway $gateway,
        private readonly BooksOrders $books,
        private readonly AuditLogger $audit,
        private readonly AutoshipTerms $terms,
    ) {}

    /**
     * Starts (or restarts) auto-ship. The member has just agreed to the terms (the consent box
     * is required wherever auto-ship is chosen), so the terms version is recorded and the
     * confirmation email they keep is sent (24c).
     */
    public function start(Member $member, Address $shipTo, PaymentMethod $method, CarbonImmutable $firstChargeOn): Subscription
    {
        $subscription = Subscription::query()->updateOrCreate(['member_id' => $member->id], [
            'status' => Subscription::ACTIVE,
            'next_charge_on' => $firstChargeOn->toDateString(),
            'failed_attempts' => 0,
            'next_retry_on' => null,
            'skip_until' => null,
            'ship_to' => $shipTo->toArray(),
            'payment_method_id' => $method->id,
            'cancelled_at' => null,
            'terms_accepted_at' => now(),
            'terms_version' => AutoshipTerms::VERSION,
            'confirmed_at' => now(),
        ]);

        $member->loadMissing('user');
        $member->user->notify(new AutoshipConfirmed($firstChargeOn->toFormattedDateString(), $method->label(), $this->terms->toArray()));

        return $subscription;
    }

    /**
     * Turns auto-ship on for an existing member. If this cycle has no Books purchase yet,
     * the first one is charged now; otherwise it starts with the next cycle.
     */
    public function turnOn(Member $member, Address $shipTo, PaymentMethod $method, string $idempotencyKey): ChargeResult
    {
        $cycle = $member->openCycle();
        $coveredUntil = $member->isActive() && $cycle !== null && $cycle->hasBooks() ? $cycle->ends_on : null;
        $subscription = $this->start($member, $shipTo, $method, $coveredUntil ?? $this->clock->today());
        $this->audit->record('autoship.turned_on', $subscription, null, [], $member->user);

        return $coveredUntil === null
            ? $this->charge($subscription, $this->clock->today(), $idempotencyKey)
            : new ChargeResult(ChargeResult::APPROVED, 'Auto-ship starts on '.$coveredUntil->toFormattedDateString());
    }

    /**
     * Daily: charges renewals and retries that are due.
     *
     * @return array{approved: int, declined: int}
     */
    public function runDue(?CarbonImmutable $today = null): array
    {
        $today ??= $this->clock->today();
        $day = $today->toDateString();
        $counts = ['approved' => 0, 'declined' => 0];

        Subscription::query()
            ->where(fn ($q) => $q->where('status', Subscription::ACTIVE)->where('next_charge_on', '<=', $day))
            ->orWhere(fn ($q) => $q->where('status', Subscription::PAST_DUE)->where('next_retry_on', '<=', $day))
            ->orderBy('id')
            ->each(function (Subscription $subscription) use ($today, &$counts): void {
                $key = AnnualFees::uuidFrom("autoship:{$subscription->id}:{$subscription->next_charge_on->toDateString()}:{$subscription->failed_attempts}:{$today->toDateString()}");
                $this->charge($subscription, $today, $key)->approved() ? $counts['approved']++ : $counts['declined']++;
            });

        return $counts;
    }

    public function charge(Subscription $subscription, CarbonImmutable $today, string $idempotencyKey): ChargeResult
    {
        $subscription->loadMissing('member.user', 'paymentMethod');
        $member = $subscription->member;

        if ($member->status === Member::STATUS_FORFEITED || $member->status === Member::STATUS_CANCELLED) {
            $subscription->forceFill(['status' => Subscription::CANCELLED, 'cancelled_at' => now()])->save();

            return new ChargeResult(ChargeResult::ERROR, 'Membership is no longer active');
        }

        $method = $subscription->paymentMethod;

        if ($method === null) {
            return $this->declined($subscription, $today, new ChargeResult(ChargeResult::DECLINED, 'No saved card'));
        }

        try {
            $quote = $this->pricing->booksOnly($subscription->shipTo(), (string) $member->id);
        } catch (TaxUnavailable) {
            return $this->retryTomorrow($subscription, $today);
        }

        $order = $this->payments->open($quote, $idempotencyKey, Order::SOURCE_AUTOSHIP, $member, $member->user->email, $subscription->shipTo(), $subscription->id);

        if (! $order->wasRecentlyCreated && ! $order->isPaid()) {
            return new ChargeResult(ChargeResult::DECLINED, 'Already attempted');
        }

        $result = $this->payments->chargeVault($order, $method);

        return match (true) {
            $result->approved() => $this->approved($subscription, $order, $result),
            $result->result === ChargeResult::ERROR => $this->retryTomorrow($subscription, $today, $result),
            default => $this->declined($subscription, $today, $result),
        };
    }

    /** Daily: reminds members a few days before their renewal. */
    public function sendUpcomingReminders(?CarbonImmutable $today = null): int
    {
        $today ??= $this->clock->today();
        $date = $today->addDays((int) $this->plans->current()->rule('autoship_reminder_days'))->toDateString();
        $sent = 0;

        Subscription::query()->with('member.user', 'paymentMethod')->where('status', Subscription::ACTIVE)->where('next_charge_on', $date)
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', $today->subDays(20)))
            ->each(function (Subscription $s) use (&$sent): void {
                $s->member->user->notify(new AutoshipUpcoming($s->next_charge_on->toFormattedDateString(), $s->paymentMethod?->label() ?? 'your saved card'));
                $s->forceFill(['reminded_at' => now()])->save();
                $sent++;
            });

        return $sent;
    }

    /** Saves a new card. If the last renewal was declined, it is charged straight away. */
    public function changeCard(Member $member, CardDetails $card, Address $billingAddress, string $idempotencyKey): ChargeResult
    {
        $saved = $this->gateway->saveCard($card->token, new Billing($member->user->email, $billingAddress));

        if (! $saved->approved() || $saved->vaultId === null) {
            return $saved;
        }

        $method = $card->saveFor($member->id, $saved->vaultId, $this->gateway->name());
        $subscription = $member->subscription;
        $this->audit->record('payment_method.changed', $member, null, ['last4' => $card->last4], $member->user);

        if ($subscription === null || $subscription->status === Subscription::CANCELLED) {
            return $saved;
        }

        $subscription->forceFill(['payment_method_id' => $method->id])->save();

        return $subscription->status === Subscription::PAST_DUE
            ? $this->charge($subscription, $this->clock->today(), $idempotencyKey)
            : $saved;
    }

    public function changeAddress(Subscription $subscription, Address $shipTo): void
    {
        $subscription->forceFill(['ship_to' => $shipTo->toArray()])->save();
        $this->audit->record('autoship.address_changed', $subscription, null, [], $subscription->member->user);
    }

    /** Skips the next renewal (one month at a time). */
    public function skipNext(Subscription $subscription): CarbonImmutable
    {
        if ($subscription->status !== Subscription::ACTIVE) {
            throw new InvalidArgumentException('Only an active auto-ship can skip a month.');
        }

        if ($subscription->skip_until !== null && $subscription->skip_until->isFuture()) {
            throw new InvalidArgumentException('You have already skipped the next month. Buy a one-time package if you need one sooner.');
        }

        $next = $subscription->next_charge_on->addDays($this->plans->current()->cycleDays());
        $subscription->forceFill(['next_charge_on' => $next->toDateString(), 'skip_until' => $next->toDateString(), 'reminded_at' => null])->save();
        $this->audit->record('autoship.skipped', $subscription, null, ['next_charge_on' => $next->toDateString()], $subscription->member->user);

        return $next;
    }

    /** @return array{from: CarbonImmutable, to: CarbonImmutable} dates the renewal may move to, inside the same cycle */
    public function dateWindow(Subscription $subscription): array
    {
        $plan = $this->plans->current();
        $cycleStart = $subscription->member->openCycle()->ends_on ?? $subscription->next_charge_on;
        $lastRetry = max([0, ...$plan->autoshipRetryDays()]);
        $from = $cycleStart->max($this->clock->today()->addDay());

        return ['from' => $from, 'to' => $cycleStart->addDays($plan->cycleDays() - 1 - $lastRetry)];
    }

    public function changeDate(Subscription $subscription, CarbonImmutable $date): void
    {
        $window = $this->dateWindow($subscription);

        if ($date->lessThan($window['from']) || $date->greaterThan($window['to'])) {
            throw new InvalidArgumentException('Choose a date between '.$window['from']->toFormattedDateString().' and '.$window['to']->toFormattedDateString().', so the renewal still counts for that cycle.');
        }

        $subscription->forceFill(['next_charge_on' => $date->toDateString(), 'reminded_at' => null])->save();
        $this->audit->record('autoship.date_changed', $subscription, null, ['next_charge_on' => $date->toDateString()], $subscription->member->user);
    }

    public function cancel(Subscription $subscription, string $reason): void
    {
        $subscription->forceFill(['status' => Subscription::CANCELLED, 'cancelled_at' => now(), 'next_retry_on' => null])->save();
        $this->audit->record('autoship.cancelled', $subscription, $reason, [], $subscription->member->user);
    }

    private function approved(Subscription $subscription, Order $order, ChargeResult $result): ChargeResult
    {
        DB::transaction(function () use ($subscription, $order): void {
            $next = $subscription->next_charge_on->addDays($this->plans->current()->cycleDays());
            $subscription->forceFill([
                'status' => Subscription::ACTIVE,
                'next_charge_on' => $next->max($this->clock->today()->addDay())->toDateString(),
                'failed_attempts' => 0,
                'next_retry_on' => null,
            ])->save();

            $order->setRelation('member', $subscription->member);
            $this->books->afterPaid($order);
        });

        return $result;
    }

    private function declined(Subscription $subscription, CarbonImmutable $today, ChargeResult $result): ChargeResult
    {
        $retryDays = $this->plans->current()->autoshipRetryDays();
        $attempts = $subscription->failed_attempts + 1;
        $user = $subscription->member->user;

        if ($attempts <= count($retryDays)) {
            $retryOn = $subscription->next_charge_on->addDays($retryDays[$attempts - 1])->max($today->addDay());
            $subscription->forceFill(['status' => Subscription::PAST_DUE, 'failed_attempts' => $attempts, 'next_retry_on' => $retryOn->toDateString()])->save();
            $user->notify(new PaymentDeclined('Books auto-ship', null, 'We will try again on :date (attempt :attempt of :total). Update your card now and we will charge it straight away.', ['date' => $retryOn->toFormattedDateString(), 'attempt' => $attempts + 1, 'total' => count($retryDays) + 1]));

            return $result;
        }

        // All attempts failed: nothing printed, no commissions, status not extended. Try again next cycle.
        $next = $subscription->next_charge_on->addDays($this->plans->current()->cycleDays());
        $subscription->forceFill(['status' => Subscription::ACTIVE, 'failed_attempts' => 0, 'next_retry_on' => null, 'next_charge_on' => $next->toDateString()])->save();
        $user->notify(new PaymentDeclined('Books auto-ship', null, 'We could not take this month\'s payment after :total attempts, so no book will be sent. Buy a one-time Books Package before your cycle ends to stay active.', ['total' => count($retryDays) + 1]));
        $this->audit->record('autoship.renewal_failed', $subscription, $result->message, ['attempts' => $attempts]);

        return $result;
    }

    private function retryTomorrow(Subscription $subscription, CarbonImmutable $today, ?ChargeResult $result = null): ChargeResult
    {
        $subscription->forceFill(['status' => Subscription::PAST_DUE, 'next_retry_on' => $today->addDay()->toDateString()])->save();

        return $result ?? new ChargeResult(ChargeResult::ERROR, 'Tax service unavailable; retrying tomorrow');
    }
}
