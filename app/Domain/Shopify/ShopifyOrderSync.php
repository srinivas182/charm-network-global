<?php

declare(strict_types=1);

namespace App\Domain\Shopify;

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Cycles\CycleEngine;
use App\Domain\Cycles\MemberCycle;
use App\Domain\Members\Member;
use App\Domain\Members\SponsorResolver;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use App\Support\TestMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Turns Shopify order payloads (webhook or nightly reconciliation) into clothing orders.
 *
 * Who is credited, in order:
 *  1. The buyer's own member account: their own purchase, which counts for their clothing rank
 *     in the open cycle (mid-cycle upgrades never reset it). Recognized by a verified account
 *     email, or by the member's own link on the cart together with their account email (a member
 *     shopping from their back office before their email is verified).
 *  2. Otherwise the member whose link (?ref=) the buyer used, stored on the cart: a retail sale.
 *  3. Otherwise nobody yet; staff can assign the order on A5 within the plan's limit.
 *
 * Clothing volume = the order's current subtotal (after discounts, edits and refunds,
 * excluding tax and shipping), less shipping protection such as Seel (Sprint 29g). Applying the same payload twice changes nothing.
 */
final class ShopifyOrderSync
{
    private const PAID_STATES = ['paid', 'partially_refunded', 'refunded', 'partially_paid'];

    public function __construct(
        private readonly SponsorResolver $sponsors,
        private readonly CycleEngine $cycles,
        private readonly PlatformClock $clock,
        private readonly CompPlanRepository $plans,
        private readonly AuditLogger $audit,
        private readonly ShopifyShipments $shipments,
    ) {}

    /** @param array<string, mixed> $payload */
    public function apply(array $payload): ?ShopifyOrder
    {
        $id = (int) ($payload['id'] ?? 0);

        if ($id === 0) {
            return null;
        }

        return DB::transaction(function () use ($id, $payload): ?ShopifyOrder {
            $order = ShopifyOrder::query()->where('shopify_order_id', $id)->lockForUpdate()->first();
            $financial = strtolower((string) ($payload['financial_status'] ?? 'paid'));

            if ($order === null && ! in_array($financial, self::PAID_STATES, true)) {
                return null; // not paid yet: wait for orders/paid
            }

            $previousVolume = $order->volume_cents ?? 0;
            $previousStatus = $order->status ?? ShopifyOrder::PAID;
            $status = ($payload['cancelled_at'] ?? null) !== null ? ShopifyOrder::CANCELLED : ShopifyOrder::PAID;
            // Sprint 29g · shipping protection (Seel) and other non-clothing lines never count as clothing volume.
            // A payload without line items (older shape) keeps what was read before.
            $lines = array_key_exists('line_items', $payload) ? OrderLines::read($payload) : ['excludedCents' => $order->excluded_cents ?? 0, 'vendors' => []];
            $volume = Money::of((string) ($payload['current_subtotal_price'] ?? '0'))->cents - $lines['excludedCents'];
            $orderedAt = CarbonImmutable::parse((string) ($payload['created_at'] ?? 'now'));

            $order ??= new ShopifyOrder(['shopify_order_id' => $id]);
            $order->fill([
                'name' => (string) ($payload['name'] ?? '#'.$id),
                'email' => $this->email($payload),
                'status' => $status,
                'volume_cents' => max(0, $volume),
                'ordered_at' => $orderedAt,
                'ref' => $this->ref($payload),
                'financial_status' => $financial === '' ? null : mb_substr($financial, 0, 24),
                'fulfillment_status' => array_key_exists('fulfillment_status', $payload)
                    ? (is_string($payload['fulfillment_status']) ? mb_substr(strtolower($payload['fulfillment_status']), 0, 16) : null)
                    : $order->fulfillment_status,
                'excluded_cents' => $lines['excludedCents'],
            ]);
            if ($lines['vendors'] !== [] || ! $order->exists) {
                $order->vendors = $lines['vendors'];
            }

            if ($order->attribution !== ShopifyOrder::BY_ASSIGNMENT) {
                $this->attribute($order, $this->emails($payload));
            }

            $previousCycle = $order->cycle_id;
            $order->cycle_id = $this->cycleFor($order);
            $order->save();

            foreach (array_unique(array_filter([$previousCycle, $order->cycle_id])) as $cycleId) {
                $cycle = MemberCycle::query()->find($cycleId);

                if ($cycle !== null) {
                    $this->cycles->refreshClothing($cycle);
                }
            }

            $this->shipments->syncFromOrder($order, array_values((array) ($payload['fulfillments'] ?? [])));

            if ($order->wasRecentlyCreated || $order->volume_cents !== $previousVolume || $order->status !== $previousStatus) {
                ClothingOrderSynced::dispatch($order, $previousVolume, $previousStatus);
            }

            return $order;
        });
    }

    /** A5: credits an unlinked order to a member, within the plan's time limit. */
    public function assign(ShopifyOrder $order, Member $member, string $reason, User $actor): void
    {
        $limit = (int) $this->plans->current()->rule('shopify_manual_assign_days');

        if ($order->ordered_at->addDays($limit)->isPast()) {
            throw new InvalidArgumentException("Orders can only be assigned within {$limit} days of the order date.");
        }

        if (! $member->canSponsor()) {
            throw new InvalidArgumentException('That member is forfeited or canceled and cannot be credited.');
        }

        $from = $order->credited_member_id;
        $order->forceFill(['credited_member_id' => $member->id, 'attribution' => ShopifyOrder::BY_ASSIGNMENT])->save();
        $this->audit->record('shopify.order_assigned', $order, $reason, ['order' => $order->name, 'from' => $from, 'to' => $member->id], $actor);
        ClothingOrderSynced::dispatch($order, $order->volume_cents, $order->status);
    }

    /** @param  list<string>  $emails  the Shopify customer account email first, then the order's contact email */
    private function attribute(ShopifyOrder $order, array $emails): void
    {
        // Normally only a verified account email proves the order is the member's own. During pre-launch
        // testing no verification email can be sent yet, so the account email is enough.
        $buyer = null;
        foreach ($emails as $email) {
            $buyer = Member::query()
                ->whereHas('user', fn ($q) => $q->whereRaw('lower(email) = ?', [$email])
                    ->when(! TestMode::on(), fn ($v) => $v->whereNotNull('email_verified_at')))
                ->first();
            if ($buyer !== null) {
                break;
            }
        }

        // The member's own link with their own account email: their own order, even if the email is not verified yet.
        $referrer = $order->ref === null ? null : $this->sponsors->find($order->ref);
        if ($buyer === null && $referrer !== null) {
            $referrer->loadMissing('user:id,email');
            if (in_array(strtolower((string) $referrer->user->email), $emails, true)) {
                $buyer = $referrer;
            }
        }

        if ($buyer !== null) {
            $order->forceFill(['buyer_member_id' => $buyer->id, 'credited_member_id' => $buyer->id, 'attribution' => ShopifyOrder::BY_MEMBER_EMAIL]);

            return;
        }

        if ($referrer !== null && $referrer->canSponsor()) {
            $order->forceFill(['buyer_member_id' => null, 'credited_member_id' => $referrer->id, 'attribution' => ShopifyOrder::BY_CART_REF]);

            return;
        }

        $order->forceFill(['buyer_member_id' => null, 'credited_member_id' => null, 'attribution' => ShopifyOrder::NONE]);
    }

    /** Only a member's own purchases count toward their clothing rank. */
    private function cycleFor(ShopifyOrder $order): ?int
    {
        if ($order->buyer_member_id === null) {
            return null;
        }

        $buyer = Member::query()->find($order->buyer_member_id);

        return $buyer === null ? null : $this->cycles->cycleOn($buyer, $this->clock->local($order->ordered_at)->startOfDay())?->id;
    }

    /** @param array<string, mixed> $payload */
    private function ref(array $payload): ?string
    {
        foreach ((array) ($payload['note_attributes'] ?? []) as $attribute) {
            if (is_array($attribute) && ($attribute['name'] ?? null) === 'cng_ref' && is_string($attribute['value'] ?? null)) {
                $ref = strtolower(trim($attribute['value']));

                return preg_match('/^[a-z0-9-]{1,40}$/', $ref) === 1 ? $ref : null;
            }
        }

        // Sprint 25d · No link remembered (another device, cookies cleared): a member's personal code
        // ("CNG-<id>") on the order still tells us whose customer it is.
        foreach ((array) ($payload['discount_codes'] ?? []) as $discount) {
            if (is_array($discount) && is_string($discount['code'] ?? null) && preg_match('/^CNG-(\d{1,10})$/i', trim($discount['code']), $m) === 1) {
                return $m[1];
            }
        }

        return null;
    }

    /**
     * Every email on the order, most reliable first: the Shopify customer account the buyer signed in
     * with, then the checkout contact email. They differ with Google Pay / Apple Pay, which put the
     * wallet's email on the order (test observation).
     *
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function emails(array $payload): array
    {
        $found = [];
        foreach ([$payload['customer']['email'] ?? null, $payload['email'] ?? null, $payload['contact_email'] ?? null] as $email) {
            if (is_string($email) && trim($email) !== '') {
                $found[] = strtolower(trim($email));
            }
        }

        return array_values(array_unique($found));
    }

    /** @param array<string, mixed> $payload */
    private function email(array $payload): ?string
    {
        $email = $payload['email'] ?? $payload['contact_email'] ?? ($payload['customer']['email'] ?? null);

        return is_string($email) && $email !== '' ? strtolower(trim($email)) : null;
    }
}
