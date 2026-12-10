<?php

declare(strict_types=1);

namespace App\Domain\CompPlan\Simulation;

use App\Domain\Commerce\Order;
use App\Domain\Commerce\Subscription;
use App\Domain\Commissions\Calculators\DeflationCalculator;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\CompPlan\CompPlan;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\CompPlan\CompPlanVersion;
use App\Domain\Cycles\MemberCycle;
use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Member;
use App\Domain\Shopify\ShopifyOrder;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Replays real orders through the commission rules without touching the ledger.
 *
 * It walks the same decisions the engine made (stored as `facts` on every ledger line: who was
 * active, ranks, spends, auto-ship, why someone was skipped) and prices them again:
 *  - baseline (no plan given): each order with the plan that was live at the time and the recorded
 *    decisions. It must reproduce the ledger to the cent; the result is shown as "replay accuracy".
 *  - proposed: every order with the draft plan; ranks and qualification are worked out again from
 *    the recorded spends, so changed brackets and minimums take effect.
 *
 * Where the draft needs an upline the engine never looked at (e.g. roll-up instead of company keeps)
 * or an order the engine did not pay (restart not paid, buyer not qualified), that member's state at
 * the time is estimated from their cycle records and the line is marked "estimated".
 *
 * Deflation and the "difference" clothing method depend on earlier lines in the same cycle, so the
 * replay starts one cycle length before the period and reports only the period.
 */
final class PlanReplay
{
    /** Uplines preloaded per buyer; walks that go deeper look the rest up. */
    private const PRELOAD_DEPTH = 15;

    /** @var array<string, array<string, mixed>> member state estimates, by "id@timestamp" */
    private array $estimates = [];

    /** @var array<int, array<int, array{id: int, depth: int}>> */
    private array $uplineCache = [];

    /** @var array<int, array{from: int, plan: CompPlan}> live and retired plan versions, newest first */
    private array $versions = [];

    public function __construct(
        private readonly CompPlanRepository $plans,
        private readonly GenealogyRepository $genealogy,
        private readonly PlatformClock $clock,
    ) {}

    /**
     * @param  CompPlan|null  $proposed  null replays history as it happened (accuracy check)
     * @param  (callable(int): void)|null  $progress  percentage done
     * @return array{lines: list<array<string, mixed>>, sales_cents: int, estimated: int, from: CarbonImmutable, to: CarbonImmutable}
     */
    public function run(?CompPlan $proposed, CarbonImmutable $from, CarbonImmutable $to, ?callable $progress = null): array
    {
        $this->estimates = [];
        $this->versions = CompPlanVersion::query()->whereIn('status', [CompPlanVersion::STATUS_LIVE, CompPlanVersion::STATUS_RETIRED])
            ->whereNotNull('effective_at')->orderByDesc('effective_at')->get()
            ->map(fn (CompPlanVersion $v): array => ['from' => (int) $v->effective_at?->getTimestamp(), 'plan' => $v->toPlan()])->values()->all();
        $zone = $this->clock->timezone();
        $fromAt = CarbonImmutable::parse($from->toDateString(), $zone)->utc();
        $toAt = CarbonImmutable::parse($to->toDateString(), $zone)->addDay()->utc();
        $replayFrom = $fromAt->subDays(($proposed ?? $this->planAt($fromAt))->cycleDays() + 1);

        $events = $this->events($replayFrom, $toAt, $proposed !== null);
        $this->preloadUplines($events);
        $total = max(1, count($events));
        $state = ['deflation' => [], 'paid' => [], 'proposed' => []];
        $out = [];
        $estimatedLines = 0;

        foreach ($events as $i => $event) {
            if ($event['type'] === 'reversal') {
                foreach ($state['proposed'][$event['key']] ?? [] as $line) {
                    $this->track($state, $line, -1);
                    if ($event['at']->greaterThanOrEqualTo($fromAt)) {
                        $out[] = [...$line, 'kind' => CommissionEntry::REVERSAL, 'proposed_cents' => -$line['proposed_cents'], 'earned_at' => $event['at'], 'detail' => 'Reversed'];
                    }
                }
                unset($state['proposed'][$event['key']]);

                continue;
            }

            $plan = $proposed ?? $this->planAt($event['at']);
            $lines = $this->price($plan, $proposed !== null, $event, $state);
            $state['proposed'][$event['key']] = $lines;

            if ($event['at']->greaterThanOrEqualTo($fromAt)) {
                foreach ($lines as $line) {
                    $estimatedLines += $line['estimated'] ? 1 : 0;
                    $out[] = $line;
                }
            }

            if ($progress !== null && $i % 250 === 0) {
                $progress((int) floor(($i / $total) * 100));
            }
        }

        return ['lines' => $out, 'sales_cents' => $this->sales($fromAt, $toAt), 'estimated' => $estimatedLines, 'from' => $fromAt, 'to' => $toAt];
    }

    /**
     * Every paid order and reversal in time order. Orders the engine did not pay are included only
     * for a proposed plan (it may pay them).
     *
     * @return list<array<string, mixed>>
     */
    private function events(CarbonImmutable $from, CarbonImmutable $to, bool $withUnpaid): array
    {
        $events = [];

        DB::table('commission_entries')
            ->whereIn('kind', [CommissionEntry::BOOKS, CommissionEntry::CLOTHING, CommissionEntry::SKIPPED])
            ->where('earned_at', '>=', $from)->where('earned_at', '<', $to)
            ->orderBy('id')
            ->select(['id', 'member_id', 'kind', 'source_type', 'source_id', 'source_ref', 'buyer_member_id', 'level', 'depth', 'rule_code', 'net_cents', 'member_cycle_id', 'buyer_cycle_id', 'earned_at', 'facts'])
            ->chunkById(5000, function ($rows) use (&$events): void {
                foreach ($rows as $row) {
                    $key = $row->source_type.':'.$row->source_id;
                    $row->facts = is_string($row->facts) ? (array) json_decode($row->facts, true) : [];
                    $events[$key] ??= [
                        'type' => 'order', 'key' => $key, 'at' => CarbonImmutable::parse((string) $row->earned_at, 'UTC'),
                        'source_type' => (string) $row->source_type, 'source_id' => (int) $row->source_id, 'source_ref' => $row->source_ref,
                        'buyer_id' => (int) $row->buyer_member_id, 'buyer_cycle_id' => $row->buyer_cycle_id === null ? null : (int) $row->buyer_cycle_id,
                        'facts' => (array) ($row->facts ?? []), 'trail' => [], 'recorded' => true,
                    ];
                    $events[$key]['trail'][] = [
                        'member_id' => (int) $row->member_id, 'depth' => (int) $row->depth, 'kind' => (string) $row->kind,
                        'level' => (int) $row->level, 'net_cents' => (int) $row->net_cents, 'rule_code' => (string) $row->rule_code,
                        'cycle_id' => $row->member_cycle_id ?? ($row->facts['cycle_id'] ?? null), 'facts' => (array) ($row->facts ?? []),
                    ];
                }
            });

        if ($withUnpaid) {
            foreach ($this->unpaidOrders($from, $to) as $event) {
                $events[$event['key']] ??= $event;
            }
        }

        foreach (CommissionEntry::query()->where('kind', CommissionEntry::REVERSAL)->whereNotNull('reverses_id')
            ->where('earned_at', '>=', $from)->where('earned_at', '<', $to)
            ->groupBy('source_type', 'source_id')->selectRaw('source_type, source_id, min(earned_at) as at')->get() as $r) {
            $events['rev:'.$r->source_type.':'.$r->source_id] = ['type' => 'reversal', 'key' => $r->source_type.':'.$r->source_id, 'at' => CarbonImmutable::parse((string) $r->getAttribute('at'))];
        }

        $list = array_values($events);
        usort($list, fn (array $a, array $b): int => [$a['at']->getTimestamp(), $a['type'] === 'reversal' ? 1 : 0] <=> [$b['at']->getTimestamp(), $b['type'] === 'reversal' ? 1 : 0]);

        foreach ($list as &$event) {
            if (isset($event['trail'])) {
                usort($event['trail'], fn (array $a, array $b): int => $a['depth'] <=> $b['depth']);
            }
        }

        return $list;
    }

    /**
     * Paid orders the engine decided not to pay (restart purchase not paid, buyer not clothing-qualified).
     *
     * @return list<array<string, mixed>>
     */
    private function unpaidOrders(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $out = [];
        $runs = DB::table('commission_runs')->whereIn('outcome', ['restart_not_paid', 'buyer_unqualified'])->get(['source_type', 'source_id']);

        foreach ($runs as $run) {
            if ($run->source_type === 'books_order') {
                $order = Order::query()->whereKey($run->source_id)->first();
                if ($order === null || $order->paid_at === null || $order->paid_at->lt($from) || $order->paid_at->gte($to) || $order->member_id === null) {
                    continue;
                }
                $out[] = ['type' => 'order', 'key' => 'books_order:'.$order->id, 'at' => $order->paid_at, 'source_type' => 'books_order', 'source_id' => $order->id,
                    'source_ref' => $order->reference, 'buyer_id' => $order->member_id, 'buyer_cycle_id' => null,
                    'facts' => ['units' => max(1, $order->books_quantity), 'restart' => true], 'trail' => [], 'recorded' => false];
            } else {
                $order = ShopifyOrder::query()->whereKey($run->source_id)->first();
                if ($order === null || $order->buyer_member_id === null || $order->ordered_at->lt($from) || $order->ordered_at->gte($to)) {
                    continue;
                }
                $cycle = $order->cycle_id === null ? null : MemberCycle::query()->find($order->cycle_id);
                $buyer = $this->estimate($order->buyer_member_id, $order->ordered_at);
                $out[] = ['type' => 'order', 'key' => 'shopify_order:'.$order->id, 'at' => $order->ordered_at, 'source_type' => 'shopify_order', 'source_id' => $order->id,
                    'source_ref' => $order->name, 'buyer_id' => $order->buyer_member_id, 'buyer_cycle_id' => $cycle?->id,
                    'facts' => ['buyer_spend' => $cycle === null ? 0 : $cycle->clothing_cents, 'buyer_rank' => $cycle?->cp_rank, 'order_volume' => $order->volume_cents,
                        'buyer_autoship' => $buyer['autoship'], 'buyer_active' => $buyer['reason'] === null], 'trail' => [], 'recorded' => false];
            }
        }

        return $out;
    }

    /**
     * Prices one order: walks its uplines with the plan's rules and amounts.
     *
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $state
     * @return list<array<string, mixed>>
     */
    private function price(CompPlan $plan, bool $proposedMode, array $event, array &$state): array
    {
        $type = $event['source_type'] === 'books_order' ? 'books' : 'clothing';

        if ($event['recorded'] && ! self::hasFacts($event)) {
            return $this->legacy($plan, $proposedMode, $type, $event, $state);
        }
        $facts = $event['facts'];
        $orderEstimated = ! $event['recorded'];

        if ($type === 'books' && ($facts['restart'] ?? false) && $plan->rule('restart_purchase_pays') !== true) {
            return [];
        }

        $buyerRank = null;
        $ownRank = null;
        $method = (string) $plan->rule('clothing_mid_cycle_method');

        if ($type === 'clothing') {
            $buyerSpend = (int) ($facts['buyer_spend'] ?? 0);
            $buyerRank = $proposedMode ? $plan->clothingRankForSpend(Money::cents($buyerSpend)) : ($facts['buyer_rank'] ?? null);
            $ownRank = $plan->clothingRankForSpend(Money::cents((int) ($facts['order_volume'] ?? 0)));
            $method = $proposedMode ? $method : (string) ($facts['method'] ?? $method);

            if ($buyerRank === null || ($proposedMode && $buyerSpend < $plan->clothingQualifyingMinimum()->cents)
                || (! $event['recorded'] && (! ($facts['buyer_autoship'] ?? false) || ! ($facts['buyer_active'] ?? false)))) {
                return [];
            }
        }

        $trail = $this->trail($event);
        $lines = [];
        $level = 1;
        $root = $plan->rootMemberId();
        $units = max(1, (int) ($facts['units'] ?? 1));

        foreach ($trail as $step) {
            if ($level > $plan->payableLevels() || $step['member_id'] === $root) {
                break;
            }

            $estimated = $orderEstimated || $step['estimated'];
            $f = $step['facts'] ?? $this->estimate($step['member_id'], $event['at']);
            $reason = $f['reason'] ?? null;
            $uplineRank = null;

            if ($type === 'clothing' && ! in_array($reason, ['forfeited', 'cancelled', 'dormant', 'not_active'], true)) {
                $uplineRank = $proposedMode ? $plan->clothingRankForSpend(Money::cents((int) ($f['upline_spend'] ?? 0))) : ($f['upline_rank'] ?? null);
                $qualified = ($f['upline_autoship'] ?? false) === true && $uplineRank !== null
                    && (! $proposedMode || (int) ($f['upline_spend'] ?? 0) >= $plan->clothingQualifyingMinimum()->cents);
                $reason = $qualified ? null : (($f['upline_autoship'] ?? false) ? 'clothing_under_min' : 'no_autoship');
                if (! $proposedMode && ($f['reason'] ?? null) !== null) {
                    $reason = $f['reason']; // as recorded
                }
            }

            if ($reason !== null) {
                $rule = in_array($reason, ['forfeited', 'cancelled'], true)
                    ? (string) $plan->rule('forfeited_downline')
                    : (string) $plan->rule($type === 'books' ? 'books_unqualified_upline' : 'clothing_unqualified_upline');

                if ($rule === 'root') {
                    break;
                }
                if ($rule === 'company') {
                    $level++;
                    if ($level > $plan->payableLevels()) {
                        break; // every level is used: no need to look further up
                    }
                }

                continue;
            }

            $cycleId = $f['cycle_id'] ?? $step['cycle_id'] ?? null;

            if ($type === 'books') {
                $gross = $plan->booksAmountForLevel($level)->times($units, 1);
                $detail = 'Books · Level '.$level.' · '.$plan->booksAmountForLevel($level)->format().($units > 1 ? " × {$units}" : '');
            } else {
                $pair = min((int) $uplineRank, $method === 'standalone' ? (int) $ownRank : (int) $buyerRank);
                $detail = "Clothing · CP{$buyerRank} buyer vs CP{$uplineRank} upline → CP{$pair} · Level {$level}";

                if ($method === 'standalone' && $ownRank === null) {
                    $gross = Money::zero();
                } else {
                    $target = $plan->clothingAmountFor($pair, $level);
                    $paidKey = $step['member_id'].'|'.$event['buyer_cycle_id'];
                    $already = $method === 'difference' ? (int) ($state['paid'][$paidKey] ?? 0) : 0;
                    $gross = Money::cents(max(0, $target->cents - $already));
                    $detail .= ' · '.$target->format().($already > 0 ? ' − '.Money::cents($already)->format().' already paid' : '');
                }
            }

            if ($gross->isPositive()) {
                $net = $gross;

                if ($level > 1 && $cycleId !== null && in_array($level, $plan->deflatedLevels(), true)) {
                    $earned = (int) ($state['deflation'][$cycleId] ?? 0);
                    $net = (new DeflationCalculator($plan))->net(Money::cents($earned), $gross);
                    if ($net->cents !== $gross->cents) {
                        $detail .= ' · deflated';
                    }
                }

                $line = [
                    'member_id' => $step['member_id'], 'source_type' => $event['source_type'], 'source_id' => $event['source_id'], 'source_ref' => $event['source_ref'],
                    'kind' => $type, 'level' => $level, 'earned_at' => $event['at'], 'cycle_id' => $cycleId, 'buyer_cycle_id' => $event['buyer_cycle_id'],
                    'gross_cents' => $gross->cents, 'proposed_cents' => $net->cents, 'detail' => $detail, 'estimated' => $estimated,
                ];
                $this->track($state, $line, 1);
                $lines[] = $line;
            }

            $level++;
            if ($level > $plan->payableLevels()) {
                break;
            }
        }

        return $lines;
    }

    /**
     * Lines written before the engine stored its decision facts (development data only).
     *
     * @param  array<string, mixed>  $event
     */
    private static function hasFacts(array $event): bool
    {
        foreach ($event['trail'] as $step) {
            if (array_key_exists('reason', $step['facts'])) {
                return true;
            }
        }

        return $event['trail'] === [];
    }

    /**
     * Orders posted before decision facts were stored: kept as paid. A proposed plan reprices Books
     * lines by level (same payees); clothing stays as paid. Marked estimated.
     *
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $state
     * @return list<array<string, mixed>>
     */
    private function legacy(CompPlan $plan, bool $proposedMode, string $type, array $event, array &$state): array
    {
        $lines = [];

        foreach ($event['trail'] as $step) {
            if ($step['kind'] === CommissionEntry::SKIPPED) {
                continue;
            }

            $net = $step['net_cents'];
            $detail = 'As paid (recorded before replay details were kept)';

            if ($proposedMode && $type === 'books' && $step['level'] >= 1 && $step['level'] <= $plan->payableLevels()) {
                $net = $plan->booksAmountForLevel($step['level'])->cents;
                $detail = 'Books · Level '.$step['level'].' · '.Money::cents($net)->format().' (estimated: no deflation applied)';
            }

            $line = [
                'member_id' => $step['member_id'], 'source_type' => $event['source_type'], 'source_id' => $event['source_id'], 'source_ref' => $event['source_ref'],
                'kind' => $type, 'level' => $step['level'], 'earned_at' => $event['at'], 'cycle_id' => $step['cycle_id'], 'buyer_cycle_id' => $event['buyer_cycle_id'],
                'gross_cents' => $net, 'proposed_cents' => $net, 'detail' => $detail, 'estimated' => $proposedMode,
            ];
            $this->track($state, $line, 1);
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * The uplines the engine walked for this order (with what it knew), then, if the plan needs
     * more, the next uplines from the tree with their state estimated at the time.
     *
     * @param  array<string, mixed>  $event
     * @return \Generator<int, array{member_id: int, depth: int, cycle_id: int|null, facts: array<string, mixed>|null, estimated: bool}>
     */
    private function trail(array $event): \Generator
    {
        $last = 0;

        foreach ($event['trail'] as $step) {
            $last = $step['depth'];
            $facts = $step['facts'];

            if (! array_key_exists('reason', $facts)) {
                // Lines written before decision facts were stored: derive from the line itself.
                $facts = ['reason' => $step['kind'] === CommissionEntry::SKIPPED ? 'not_active' : null, 'cycle_id' => $step['cycle_id']]
                    + $this->estimate($step['member_id'], $event['at']);
            }

            yield ['member_id' => $step['member_id'], 'depth' => $step['depth'], 'cycle_id' => $step['cycle_id'], 'facts' => $facts, 'estimated' => ! array_key_exists('reason', $step['facts'])];
        }

        $uplines = $this->uplineCache[$event['buyer_id']] ?? null;

        if ($uplines === null || ($uplines !== [] && end($uplines)['depth'] >= self::PRELOAD_DEPTH)) {
            $uplines = $this->genealogy->uplines($event['buyer_id'])
                ->map(fn (Member $m): array => ['id' => $m->id, 'depth' => (int) $m->getAttribute('depth')])->values()->all();
        }

        foreach ($uplines as $upline) {
            if ($upline['depth'] <= $last) {
                continue;
            }

            // State is estimated only if the walk actually needs this upline (not for root 3333).
            yield ['member_id' => $upline['id'], 'depth' => $upline['depth'], 'cycle_id' => null, 'facts' => null, 'estimated' => true];
        }
    }

    /**
     * A member's state at a moment, from their records (used only where the engine left no decision).
     *
     * @return array{reason: string|null, cycle_id: int|null, upline_spend: int, upline_rank: int|null, upline_autoship: bool, autoship: bool}
     */
    private function estimate(int $memberId, CarbonImmutable $at): array
    {
        $key = $memberId.'@'.$at->getTimestamp();

        if (isset($this->estimates[$key])) {
            /** @var array{reason: string|null, cycle_id: int|null, upline_spend: int, upline_rank: int|null, upline_autoship: bool, autoship: bool} */
            return $this->estimates[$key];
        }

        $member = Member::query()->with('subscription')->find($memberId);
        $day = $this->clock->local($at)->toDateString();
        $cycle = MemberCycle::query()->where('member_id', $memberId)->where('starts_on', '<=', $day)->where('ends_on', '>', $day)->orderByDesc('id')->first();
        $sub = $member?->subscription;
        $autoship = $sub !== null && $sub->created_at !== null && $sub->created_at->lte($at)
            && ($sub->status !== Subscription::CANCELLED || ($sub->cancelled_at !== null && $sub->cancelled_at->gt($at)));

        $reason = match (true) {
            $member === null => 'not_active',
            $member->forfeited_at !== null && $member->forfeited_at->lte($at) => 'forfeited',
            $member->status === Member::STATUS_CANCELLED => 'cancelled',
            $cycle === null || $member->activated_at === null || $member->activated_at->gt($at) => $member->dormant_at !== null && $member->dormant_at->lte($at) ? 'dormant' : 'not_active',
            default => null,
        };

        return $this->estimates[$key] = [
            'reason' => $reason, 'cycle_id' => $cycle?->id, 'upline_spend' => (int) ($cycle->clothing_cents ?? 0),
            'upline_rank' => $cycle?->cp_rank, 'upline_autoship' => $autoship, 'autoship' => $autoship,
        ];
    }

    /**
     * Loads every buyer's nearest uplines in a few queries, so walking past the recorded trail
     * does not cost a query per order. Deeper walks fall back to a full lookup.
     *
     * @param  list<array<string, mixed>>  $events
     */
    private function preloadUplines(array $events): void
    {
        $this->uplineCache = [];
        $buyers = array_values(array_unique(array_filter(array_map(fn (array $e): ?int => isset($e['buyer_id']) ? (int) $e['buyer_id'] : null, $events))));

        foreach (array_chunk($buyers, 900) as $chunk) {
            foreach (DB::table('genealogy_closure')->whereIn('descendant_id', $chunk)->whereBetween('depth', [1, self::PRELOAD_DEPTH])
                ->orderBy('descendant_id')->orderBy('depth')->get(['descendant_id', 'ancestor_id', 'depth']) as $row) {
                $this->uplineCache[(int) $row->descendant_id][] = ['id' => (int) $row->ancestor_id, 'depth' => (int) $row->depth];
            }
            foreach ($chunk as $buyer) {
                $this->uplineCache[$buyer] ??= [];
            }
        }
    }

    private function planAt(CarbonImmutable $at): CompPlan
    {
        foreach ($this->versions as $v) {
            if ($v['from'] <= $at->getTimestamp()) {
                return $v['plan'];
            }
        }

        return $this->plans->at($at);
    }

    /**
     * Keeps the running totals that later lines depend on: Level 2–5 gross per cycle (deflation)
     * and clothing already paid per upline per buyer cycle ("difference" method).
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $line
     */
    private function track(array &$state, array $line, int $sign): void
    {
        if ($line['level'] > 1 && $line['cycle_id'] !== null) {
            $state['deflation'][$line['cycle_id']] = (int) ($state['deflation'][$line['cycle_id']] ?? 0) + $sign * $line['gross_cents'];
        }

        if ($line['kind'] === 'clothing') {
            $key = $line['member_id'].'|'.$line['buyer_cycle_id'];
            $state['paid'][$key] = (int) ($state['paid'][$key] ?? 0) + $sign * $line['gross_cents'];
        }
    }

    /** Product sales in the period: Books (before shipping and tax) and member clothing volume. */
    private function sales(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $books = (int) Order::query()->where('books_quantity', '>', 0)->whereNotNull('paid_at')
            ->where('paid_at', '>=', $from)->where('paid_at', '<', $to)->where('status', 'paid')->sum('subtotal_cents');
        $clothing = (int) ShopifyOrder::query()->where('status', ShopifyOrder::PAID)
            ->where('ordered_at', '>=', $from)->where('ordered_at', '<', $to)->sum('volume_cents');

        return $books + $clothing;
    }
}
