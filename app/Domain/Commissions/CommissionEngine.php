<?php

declare(strict_types=1);

namespace App\Domain\Commissions;

use App\Domain\Commerce\Order;
use App\Domain\Commissions\Calculators\DeflationCalculator;
use App\Domain\CompPlan\CompPlan;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Cycles\CycleEngine;
use App\Domain\Cycles\MemberCycle;
use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Member;
use App\Domain\Shopify\ShopifyOrder;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The commission engine (M8). Posts commissions in real time, the moment an order is
 * paid, into the append-only ledger.
 *
 * The walk up the tree (dynamic compression):
 *  - Up to five paying levels. Root 3333 is CNG: the walk stops there and CNG keeps the rest.
 *  - A member who cannot be paid is handled by the plan rule in force (A10):
 *      dormant / not clothing-qualified → roll up (skip, the next upline takes the level)
 *                                       or company (the level is used up, nobody is paid);
 *      forfeited / cancelled            → roll up, company, or root (the walk stops).
 *    Each such decision is written as a $0.00 "skipped" line, so every amount can be explained.
 *
 * Books: flat level amounts. Clothing: lesser of the upline's and the buyer's CP rank at the
 * moment of purchase, paid by the plan's mid-cycle method. Levels 2–5 are deflated per
 * beneficiary cycle in $8,333.33 brackets; Level 1 never is. Every credit is held 13 days
 * from the purchase. Amounts are never recalculated afterwards (spec 3.5.1).
 */
final class CommissionEngine
{
    public function __construct(
        private readonly CompPlanRepository $plans,
        private readonly GenealogyRepository $genealogy,
        private readonly CycleEngine $cycles,
    ) {}

    /** @return list<CommissionEntry> */
    public function postBooks(Order $order, bool $restart = false): array
    {
        if (! $order->isPaid() || ! $order->hasBooks() || $order->member_id === null) {
            return [];
        }

        return $this->once('books_order', $order->id, function () use ($order, $restart): array {
            $at = $order->paid_at ?? CarbonImmutable::now();
            $plan = $this->plans->at($at);

            if ($restart && $plan->rule('restart_purchase_pays') !== true) {
                return ['restart_not_paid', []];
            }

            $buyer = Member::query()->findOrFail($order->member_id);
            $units = max(1, $order->books_quantity);

            $entries = $this->walk($plan, $buyer, $at, 'books', function (Member $upline, int $level) use ($plan, $units): array {
                $gross = $plan->booksAmountForLevel($level)->times($units, 1);

                return [$gross, "Books · Level {$level} · ".$plan->booksAmountForLevel($level)->format().($units > 1 ? " × {$units}" : '')];
            }, ['source_type' => 'books_order', 'source_id' => $order->id, 'source_ref' => $order->reference, 'buyer_cycle_id' => null], ['units' => $units, 'restart' => $restart]);

            return ['posted', $entries];
        });
    }

    /** @return list<CommissionEntry> */
    public function postClothing(ShopifyOrder $order): array
    {
        if ($order->status !== ShopifyOrder::PAID) {
            return [];
        }

        return $this->once('shopify_order', $order->id, function () use ($order): array {
            $at = $order->ordered_at;
            $plan = $this->plans->at($at);

            // Sprint 25d · Customer (non-member) orders through a member's link or website: the month-end
            // retail bonus to that member only; the usual tree commissions only if CNG switches them on.
            if ($order->buyer_member_id === null) {
                return $this->retail($plan, $order, $at);
            }

            $buyer = Member::query()->with('subscription')->findOrFail($order->buyer_member_id);
            $cycle = $order->cycle_id === null ? null : MemberCycle::query()->find($order->cycle_id);

            return $this->clothingWalk($plan, $order, $buyer, $cycle, $at);
        });
    }

    /**
     * @return array{0: string, 1: list<CommissionEntry>}
     */
    private function retail(CompPlan $plan, ShopifyOrder $order, CarbonImmutable $at): array
    {
        if ($order->credited_member_id === null) {
            return ['retail_no_member', []];
        }
        $seller = Member::query()->with('subscription')->findOrFail($order->credited_member_id);
        $entries = [];
        $bps = (int) $plan->rule('retail_bonus_bps');

        if ($bps > 0 && ! in_array($seller->status, [Member::STATUS_FORFEITED, Member::STATUS_CANCELLED], true)) {
            $bonus = Money::cents(intdiv($order->volume_cents * $bps, 10000)); // rounds down to the cent (rule 1)
            if ($bonus->isPositive()) {
                $percent = intdiv($bps, 100).($bps % 100 === 0 ? '' : '.'.rtrim(str_pad((string) ($bps % 100), 2, '0', STR_PAD_LEFT), '0'));
                $entries[] = $this->entry($plan, $seller, $seller, 0, 0, $at, app(RetailBonusSchedule::class)->releaseAt($plan, $seller, $at),
                    ['source_type' => 'shopify_order', 'source_id' => $order->id, 'source_ref' => $order->name, 'buyer_cycle_id' => null],
                    'retail.bonus', "Retail bonus {$percent}% · customer order {$order->name} · ".Money::cents($order->volume_cents)->format().' after discount, before tax and shipping · paid at month end',
                    $bonus, $bonus, null, CommissionEntry::CLOTHING, ['retail' => true, 'order_volume' => $order->volume_cents, 'bonus_bps' => $bps]);
            }
        }

        if ($plan->rule('retail_orders_pay_upline')) {
            // The seller stands in the buyer's place for the tree; their own rank and cycle apply.
            $cycle = $this->cycles->cycleOn($seller, app(PlatformClock::class)->local($at)->startOfDay());
            [, $tree] = $this->clothingWalk($plan, $order, $seller, $cycle, $at, retail: true);
            $entries = [...$entries, ...$tree];
        }

        return [$entries === [] ? 'retail_nothing' : 'retail', $entries];
    }

    /**
     * @return array{0: string, 1: list<CommissionEntry>}
     */
    private function clothingWalk(CompPlan $plan, ShopifyOrder $order, Member $buyer, ?MemberCycle $cycle, CarbonImmutable $at, bool $retail = false): array
    {
        // The buyer needs to be clothing-qualified too: active (Books this cycle), own spend over the minimum,
        // and auto-ship on under plans before 23 Dec 2026 (Sprint 25b).
        if ($cycle === null || $cycle->cp_rank === null || ! $this->cycles->isClothingQualified($buyer, $cycle)) {
            return ['buyer_unqualified', []];
        }

        $buyerRank = $cycle->cp_rank;
        // A customer order is priced on its own (it does not raise the seller's rank), and is kept out
        // of the seller's own-purchase "difference" accounting.
        $method = $retail ? 'standalone' : (string) $plan->rule('clothing_mid_cycle_method');
        $ownRank = $plan->clothingRankForSpend(Money::cents($order->volume_cents));

        $entries = $this->walk($plan, $buyer, $at, 'clothing', function (Member $upline, int $level, MemberCycle $uplineCycle) use ($plan, $buyerRank, $cycle, $method, $ownRank, $retail): array {
            $uplineRank = (int) $uplineCycle->cp_rank;
            $pairRank = min($uplineRank, $method === 'standalone' ? (int) $ownRank : $buyerRank);
            $text = ($retail ? 'Customer order · seller ' : 'Clothing · ')."CP{$buyerRank} buyer vs CP{$uplineRank} upline → CP{$pairRank} · Level {$level}";

            if ($method === 'standalone' && $ownRank === null) {
                return [Money::zero(), $text.' · this purchase alone is below CP1'];
            }

            $target = $plan->clothingAmountFor($pairRank, $level);

            if ($method !== 'difference') {
                return [$target, $text.' · '.$target->format()];
            }

            $already = Money::cents((int) CommissionEntry::query()
                ->where('member_id', $upline->id)
                ->where('buyer_cycle_id', $cycle->id)
                ->whereIn('kind', [CommissionEntry::CLOTHING, CommissionEntry::REVERSAL])
                ->where('rule_code', 'like', 'clothing%')
                ->sum('gross_cents'));

            $gross = $target->minus($already);

            return [$gross->isPositive() ? $gross : Money::zero(), $already->isPositive()
                ? $text.' · '.$target->format().' − '.$already->format().' already paid this cycle'
                : $text.' · '.$target->format()];
        }, ['source_type' => 'shopify_order', 'source_id' => $order->id, 'source_ref' => $order->name, 'buyer_cycle_id' => $retail ? null : $cycle->id], [
            'buyer_spend' => $cycle->clothing_cents, 'buyer_rank' => $buyerRank, 'order_volume' => $order->volume_cents, 'method' => $method,
        ]);

        return ['posted', $entries];
    }

    /**
     * Reverses 100% of an order's commissions on every level (refund, cancellation, chargeback).
     * Held credits leave the hold; released ones reduce the available balance, which may go negative.
     */
    public function reverse(string $sourceType, int $sourceId, string $reason): int
    {
        return DB::transaction(function () use ($sourceType, $sourceId, $reason): int {
            $originals = CommissionEntry::query()
                ->where(['source_type' => $sourceType, 'source_id' => $sourceId])
                ->whereIn('kind', [CommissionEntry::BOOKS, CommissionEntry::CLOTHING])
                ->whereNotIn('id', CommissionEntry::query()->select('reverses_id')->whereNotNull('reverses_id'))
                ->lockForUpdate()->get();

            $now = CarbonImmutable::now();

            foreach ($originals as $entry) {
                CommissionEntry::create([
                    'member_id' => $entry->member_id,
                    'kind' => CommissionEntry::REVERSAL,
                    'source_type' => $entry->source_type,
                    'source_id' => $entry->source_id,
                    'source_ref' => $entry->source_ref,
                    'buyer_member_id' => $entry->buyer_member_id,
                    'level' => $entry->level,
                    'depth' => $entry->depth,
                    'bucket' => $entry->bucket,
                    'rule_code' => $entry->rule_code.'.reversal',
                    'rule_detail' => mb_substr('Reversed: '.$reason.' · was '.Money::cents($entry->net_cents)->format(), 0, 500),
                    'gross_cents' => -$entry->gross_cents,
                    'net_cents' => -$entry->net_cents,
                    'member_cycle_id' => $entry->member_cycle_id,
                    'buyer_cycle_id' => $entry->buyer_cycle_id,
                    'plan_version' => $entry->plan_version,
                    'earned_at' => $now,
                    'release_at' => $entry->release_at->isAfter($now) ? $entry->release_at : $now,
                    'reverses_id' => $entry->id,
                ]);
            }

            DB::table('commission_runs')->where(['source_type' => $sourceType, 'source_id' => $sourceId])->update(['reversed_at' => $now]);

            return $originals->count();
        });
    }

    /**
     * @param  \Closure(Member, int, MemberCycle): array{0: Money, 1: string}  $amount
     * @param  array{source_type: string, source_id: int, source_ref: string, buyer_cycle_id: int|null}  $source
     * @param  array<string, mixed>  $buyerFacts  facts about the order and buyer, stored on every line
     * @return list<CommissionEntry>
     */
    private function walk(CompPlan $plan, Member $buyer, CarbonImmutable $at, string $type, \Closure $amount, array $source, array $buyerFacts = []): array
    {
        $entries = [];
        $level = 1;
        $root = $plan->rootMemberId();
        $release = $at->addDays($plan->holdDays());
        $uplines = $this->genealogy->uplines($buyer->id);
        $uplines->loadMissing('subscription');

        foreach ($uplines as $upline) {
            if ($level > $plan->payableLevels() || $upline->id === $root) {
                break; // root 3333 is CNG: it keeps any remaining levels
            }

            $depth = (int) $upline->getAttribute('depth');
            $cycle = $upline->openCycle();
            $problem = $this->problem($plan, $upline, $type, $cycle);
            $facts = $buyerFacts + $this->uplineFacts($upline, $type, $cycle, $problem);

            if ($problem !== null) {
                [$why, $rule] = $problem;
                $decision = match ($rule) {
                    'roll_up' => 'rolled up to the next qualifying upline',
                    'company' => 'kept by CNG',
                    default => 'kept by CNG (downline treated as under root 3333)',
                };
                $entries[] = $this->entry($plan, $upline, $buyer, $level, $depth, $at, $release, $source, $type.'.skipped.'.$rule, "{$upline->id} {$why} → {$decision}", Money::zero(), Money::zero(), null, CommissionEntry::SKIPPED, $facts);

                if ($rule === 'root') {
                    break;
                }

                if ($rule === 'company') {
                    $level++;
                }

                continue;
            }

            /** @var MemberCycle $cycle */
            [$gross, $text] = $amount($upline, $level, $cycle);

            if ($gross->isPositive()) {
                [$net, $deflation] = $this->deflate($plan, $upline, $cycle, $level, $gross);
                $entries[] = $this->entry($plan, $upline, $buyer, $level, $depth, $at, $release, $source, $type.'.level'.$level, $text.$deflation, $gross, $net, $cycle->id, $type, $facts);
            } else {
                // The level is used but nothing is left to pay (e.g. the rank difference was already paid).
                // Kept as a $0.00 line so every level of the walk can be explained and replayed.
                $entries[] = $this->entry($plan, $upline, $buyer, $level, $depth, $at, $release, $source, $type.'.zero', $text.' · nothing left to pay', Money::zero(), Money::zero(), $cycle->id, CommissionEntry::SKIPPED, $facts);
            }

            $level++;
        }

        return $entries;
    }

    /**
     * The upline's side of the decision, kept on the line so the plan simulator can replay it.
     *
     * @param  array{0: string, 1: string}|null  $problem
     * @return array<string, mixed>
     */
    private function uplineFacts(Member $upline, string $type, ?MemberCycle $cycle, ?array $problem): array
    {
        $reason = null;

        if ($problem !== null) {
            $reason = match (true) {
                in_array($upline->status, [Member::STATUS_FORFEITED, Member::STATUS_CANCELLED], true) => $upline->status,
                ! $upline->isActive() || $cycle === null => $upline->status === Member::STATUS_DORMANT ? 'dormant' : 'not_active',
                (bool) $this->plans->at(now())->rule('clothing_requires_autoship') && ($upline->subscription === null || ! $upline->subscription->isOn()) => 'no_autoship',
                default => 'clothing_under_min',
            };
        }

        return [
            'reason' => $reason,
            'cycle_id' => $cycle?->id,
            'upline_spend' => $type === 'clothing' ? $cycle?->clothing_cents : null,
            'upline_rank' => $type === 'clothing' ? $cycle?->cp_rank : null,
            'upline_autoship' => $type === 'clothing' ? ($upline->subscription !== null && $upline->subscription->isOn()) : null,
        ];
    }

    /** @return array{0: string, 1: string}|null why the upline cannot be paid, and which rule applies */
    private function problem(CompPlan $plan, Member $upline, string $type, ?MemberCycle $cycle): ?array
    {
        if (in_array($upline->status, [Member::STATUS_FORFEITED, Member::STATUS_CANCELLED], true)) {
            return [$upline->status, (string) $plan->rule('forfeited_downline')];
        }

        if (! $upline->isActive() || $cycle === null) {
            return [$upline->status === Member::STATUS_DORMANT ? 'dormant' : 'not active', (string) $plan->rule($type === 'books' ? 'books_unqualified_upline' : 'clothing_unqualified_upline')];
        }

        if ($type === 'clothing' && ($cycle->cp_rank === null || ! $this->cycles->isClothingQualified($upline, $cycle))) {
            $why = $plan->rule('clothing_requires_autoship') && ($upline->subscription === null || ! $upline->subscription->isOn()) ? 'no Books auto-ship' : 'own clothing under the minimum this cycle';

            return [$why, (string) $plan->rule('clothing_unqualified_upline')];
        }

        return null;
    }

    /**
     * Level 2–5 deflation within the beneficiary's cycle. Locks the beneficiary so that two
     * orders at once cannot both claim the same bracket room.
     *
     * @return array{0: Money, 1: string}
     */
    private function deflate(CompPlan $plan, Member $upline, MemberCycle $cycle, int $level, Money $gross): array
    {
        if (! in_array($level, $plan->deflatedLevels(), true)) {
            return [$gross, ''];
        }

        Member::query()->whereKey($upline->id)->lockForUpdate()->first();

        $earned = Money::cents((int) CommissionEntry::query()
            ->where('member_cycle_id', $cycle->id)
            ->where('bucket', CommissionEntry::BUCKET_L2_5)
            ->whereIn('kind', [CommissionEntry::BOOKS, CommissionEntry::CLOTHING, CommissionEntry::REVERSAL])
            ->sum('gross_cents'));

        $parts = (new DeflationCalculator($plan))->split($earned, $gross);
        $net = Money::zero();
        $notes = [];

        foreach ($parts as $part) {
            $net = $net->plus($part['net']);
            $notes[] = "bracket {$part['bracket']} · ".DeflationCalculator::percentText($part['denominator']).'%';
        }

        $first = $parts[0] ?? null;

        return [$net, $first !== null && ($first['denominator'] > 1 || count($parts) > 1) ? ' · deflation '.implode(' + ', $notes) : ''];
    }

    /**
     * @param  array{source_type: string, source_id: int, source_ref: string, buyer_cycle_id: int|null}  $source
     * @param  array<string, mixed>  $facts
     */
    private function entry(CompPlan $plan, Member $upline, Member $buyer, int $level, int $depth, CarbonImmutable $at, CarbonImmutable $release, array $source, string $code, string $detail, Money $gross, Money $net, ?int $cycleId, string $kind, array $facts = []): CommissionEntry
    {
        return CommissionEntry::create([
            'member_id' => $upline->id,
            'kind' => $kind,
            'buyer_member_id' => $buyer->id,
            'level' => $level,
            'depth' => $depth,
            'bucket' => $level === 1 ? CommissionEntry::BUCKET_L1 : CommissionEntry::BUCKET_L2_5,
            'rule_code' => mb_substr($code, 0, 40),
            'rule_detail' => mb_substr($detail, 0, 500),
            'gross_cents' => $gross->cents,
            'net_cents' => $net->cents,
            'member_cycle_id' => $cycleId,
            'plan_version' => $plan->version,
            'facts' => $facts === [] ? null : $facts,
            'earned_at' => $at,
            'release_at' => $release,
        ] + $source);
    }

    /**
     * Runs a posting exactly once per order, inside one transaction.
     *
     * @param  \Closure(): array{0: string, 1: list<CommissionEntry>}  $post
     * @return list<CommissionEntry>
     */
    private function once(string $type, int $id, \Closure $post): array
    {
        return DB::transaction(function () use ($type, $id, $post): array {
            $inserted = DB::table('commission_runs')->insertOrIgnore([
                'source_type' => $type,
                'source_id' => $id,
                'outcome' => 'running',
                'posted_at' => now(),
            ]);

            if ($inserted === 0) {
                return []; // already posted
            }

            [$outcome, $entries] = $post();
            DB::table('commission_runs')->where(['source_type' => $type, 'source_id' => $id])->update(['outcome' => $outcome, 'entries' => count($entries)]);

            return $entries;
        });
    }
}
