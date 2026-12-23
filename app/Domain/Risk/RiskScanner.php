<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use App\Domain\Commissions\CommissionEntry;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Finds accounts that look linked or abusive and records them as risk cases with evidence.
 *
 *  - shared_tax_id   one SSN/EIN on two accounts (keyed fingerprint, never decrypted)
 *  - shared_card     same card (brand, last 4, expiry) on more accounts than allowed
 *  - shared_device   same browser (device cookie) signed in to more accounts than allowed
 *  - shared_address  same shipping address on more accounts than allowed (nightly scan only)
 *  - self_referral   any of the above linking a member to someone in their own upline (5 levels)
 *  - chargebacks     repeated chargebacks in a period
 *  - join_burst      several accounts joining from one device within hours (nightly scan only)
 *
 * A scan for one member (after a purchase, a tax form or a chargeback) checks only what that
 * member touches; the nightly scan checks everything. Nothing here changes commissions: holding
 * cases only pause payouts until a person decides.
 */
final class RiskScanner
{
    public function __construct(private readonly RiskSettings $settings) {}

    /** @return int cases created or updated */
    public function scanAll(): int
    {
        return $this->run(null);
    }

    public function scanMember(int $memberId): int
    {
        return $this->run([$memberId]);
    }

    /** @param list<int>|null $only */
    private function run(?array $only): int
    {
        $s = $this->settings->get();
        $clusters = [
            ...$this->sharedTaxIds($only),
            ...$this->sharedCards($only, $s['max_accounts_per_card']),
            ...$this->sharedDevices($only, $s['max_accounts_per_device']),
        ];

        if ($only === null) {
            $clusters = [...$clusters, ...$this->sharedAddresses($s['max_accounts_per_address']), ...$this->joinBursts($s['join_burst_accounts'], $s['join_burst_hours']), ...$this->sharedRetailCustomers()];
        }

        $touched = 0;

        foreach ($clusters as $c) {
            $touched += $this->record($c['rule'], $c['key'], $c['members'], $c['summary'], $c['evidence'], $s) ? 1 : 0;

            // Linked accounts where one sits in the other's upline: the classic self-referral.
            if ($c['rule'] !== 'join_burst' && ($pairs = $this->uplinePairs($c['members'])) !== []) {
                $members = array_values(array_unique(array_merge(...array_map(fn (array $p): array => [$p[0], $p[1]], $pairs))));
                $touched += $this->record('self_referral', $c['rule'].':'.$c['key'], $members,
                    count($members).' linked accounts ('.RiskCase::RULES[$c['rule']].') sit in the same upline',
                    $c['evidence'] + ['upline_pairs' => self::capped(array_map(fn (array $p): string => "#{$p[1]} is {$p[2]} level(s) below #{$p[0]}", $pairs))], $s) ? 1 : 0;
            }
        }

        foreach ($this->chargebacks($only, $s['chargebacks'], $s['chargeback_days']) as $c) {
            $touched += $this->record('chargebacks', (string) $c['member'], [$c['member']], "{$c['count']} chargebacks in {$s['chargeback_days']} days", ['chargebacks' => $c['orders']], $s) ? 1 : 0;
        }

        return $touched;
    }

    /**
     * @param  list<int>|null  $only
     * @return list<array{rule: string, key: string, members: list<int>, summary: string, evidence: array<string, mixed>}>
     */
    private function sharedTaxIds(?array $only): array
    {
        $q = DB::table('tax_forms')->whereNotNull('tin_hash')->whereIn('status', ['submitted', 'approved']);

        if ($only !== null) {
            $q->whereIn('tin_hash', DB::table('tax_forms')->whereIn('member_id', $only)->whereNotNull('tin_hash')->select('tin_hash'));
        }

        $out = [];
        foreach ($q->get(['tin_hash', 'member_id', 'tin_last4', 'legal_name'])->groupBy('tin_hash') as $hash => $rows) {
            $members = array_values($rows->pluck('member_id')->map(fn ($id): int => (int) $id)->unique()->all());
            if (count($members) > 1) {
                $out[] = ['rule' => 'shared_tax_id', 'key' => (string) $hash, 'members' => $members,
                    'summary' => count($members).' accounts use the tax number ending '.$rows->firstOrFail()->tin_last4,
                    'evidence' => ['tax_number' => '•••'.$rows->firstOrFail()->tin_last4, 'legal_names' => $rows->pluck('legal_name')->unique()->values()->all()]];
            }
        }

        return $out;
    }

    /**
     * @param  list<int>|null  $only
     * @return list<array{rule: string, key: string, members: list<int>, summary: string, evidence: array<string, mixed>}>
     */
    private function sharedCards(?array $only, int $max): array
    {
        $q = DB::table('payment_methods')->whereNotNull('last4')->whereNotNull('expiry');

        if ($only !== null) {
            $own = DB::table('payment_methods')->whereIn('member_id', $only)->whereNotNull('last4')->get(['brand', 'last4', 'expiry']);
            if ($own->isEmpty()) {
                return [];
            }
            $q->where(function ($w) use ($own): void {
                foreach ($own as $c) {
                    $w->orWhere(fn ($x) => $x->where('last4', $c->last4)->where('expiry', $c->expiry)->where('brand', $c->brand));
                }
            });
        }

        $out = [];
        foreach ($q->get(['member_id', 'brand', 'last4', 'expiry'])->groupBy(fn ($r): string => strtolower((string) $r->brand).'|'.$r->last4.'|'.$r->expiry) as $card => $rows) {
            $members = array_values($rows->pluck('member_id')->map(fn ($id): int => (int) $id)->unique()->all());
            if (count($members) > $max) {
                $first = $rows->firstOrFail();
                $out[] = ['rule' => 'shared_card', 'key' => hash('sha256', 'card|'.$card), 'members' => $members,
                    'summary' => count($members).' accounts use '.ucfirst((string) $first->brand).' ending '.$first->last4,
                    'evidence' => ['card' => ucfirst((string) $first->brand).' ending '.$first->last4.', expires '.$first->expiry]];
            }
        }

        return $out;
    }

    /**
     * @param  list<int>|null  $only
     * @return list<array{rule: string, key: string, members: list<int>, summary: string, evidence: array<string, mixed>}>
     */
    private function sharedDevices(?array $only, int $max): array
    {
        $q = DB::table('known_devices')->join('members', 'members.user_id', '=', 'known_devices.user_id');

        if ($only !== null) {
            $q->whereIn('device_hash', DB::table('known_devices')->join('members', 'members.user_id', '=', 'known_devices.user_id')->whereIn('members.id', $only)->select('device_hash'));
        }

        $out = [];
        foreach ($q->get(['device_hash', 'members.id as member_id', 'known_devices.user_agent', 'known_devices.ip'])->groupBy('device_hash') as $hash => $rows) {
            $members = array_values($rows->pluck('member_id')->map(fn ($id): int => (int) $id)->unique()->all());
            if (count($members) > $max) {
                $out[] = ['rule' => 'shared_device', 'key' => (string) $hash, 'members' => $members,
                    'summary' => count($members).' accounts signed in from the same browser',
                    'evidence' => ['browser' => mb_substr((string) $rows->firstOrFail()->user_agent, 0, 120), 'ips' => $rows->pluck('ip')->filter()->unique()->take(5)->values()->all()]];
            }
        }

        return $out;
    }

    /**
     * Sprint 25c · The same "retail customer" email on Honesty Receipts of several members: one
     * person passed around to make receipts, or a member's own address.
     *
     * @return list<array{rule: string, key: string, members: list<int>, summary: string, evidence: array<string, mixed>}>
     */
    private function sharedRetailCustomers(): array
    {
        $rows = DB::table('retail_sales')->whereNotNull('customer_email')->where('sold_on', '>=', now()->subYear()->toDateString())
            ->get(['customer_email', 'member_id'])->groupBy(fn ($r): string => mb_strtolower((string) $r->customer_email));

        $out = [];
        foreach ($rows as $email => $group) {
            $members = array_values($group->pluck('member_id')->map(fn ($id): int => (int) $id)->unique()->sort()->all());
            if (count($members) > 1) {
                $out[] = ['rule' => 'shared_retail_customer', 'key' => hash('sha256', (string) $email), 'members' => $members,
                    'summary' => count($members).' members recorded receipts for the same customer email',
                    'evidence' => ['customer_email' => self::maskEmail((string) $email), 'receipts' => $group->count()]];
            }
        }

        return $out;
    }

    /**
     * Sprint 25c · Opens (or updates) one case outside the scheduled scan, e.g. when a customer
     * answers "No" on an Honesty Receipt.
     *
     * @param  list<int>  $members
     * @param  array<string, mixed>  $evidence
     */
    public function flag(string $rule, string $key, array $members, string $summary, array $evidence): bool
    {
        return $this->record($rule, $key, $members, $summary, $evidence, $this->settings->get());
    }

    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'•••@'.$domain;
    }

    /** @return list<array{rule: string, key: string, members: list<int>, summary: string, evidence: array<string, mixed>}> */
    private function sharedAddresses(int $max): array
    {
        $byAddress = [];

        $collect = function ($rows) use (&$byAddress): void {
            foreach ($rows as $row) {
                $a = json_decode((string) $row->ship_to, true);
                $a = is_array($a) ? array_map(fn ($v): string => is_scalar($v) ? (string) $v : '', $a) : [];
                $line1 = $a['line1'] ?? '';
                if ($line1 === '') {
                    continue;
                }
                $norm = strtolower(preg_replace('/[^a-z0-9]/i', '', $line1.($a['line2'] ?? '').($a['postal_code'] ?? '').($a['country'] ?? '')) ?? '');
                $byAddress[$norm]['members'][(int) $row->member_id] = true;
                $byAddress[$norm]['label'] = trim($line1.', '.($a['city'] ?? '').' '.($a['region'] ?? '').' '.($a['postal_code'] ?? ''));
            }
        };

        DB::table('orders')->whereNotNull('member_id')->whereNotNull('ship_to')->where('status', 'paid')->select(['id', 'member_id', 'ship_to'])->orderBy('id')->chunk(5000, $collect);
        DB::table('subscriptions')->whereNotNull('ship_to')->select(['id', 'member_id', 'ship_to'])->orderBy('id')->chunk(5000, $collect);

        $out = [];
        foreach ($byAddress as $norm => $a) {
            if (count($a['members']) > $max) {
                $members = array_keys($a['members']);
                $out[] = ['rule' => 'shared_address', 'key' => hash('sha256', 'address|'.$norm), 'members' => $members,
                    'summary' => count($members).' accounts ship to '.$a['label'], 'evidence' => ['address' => $a['label']]];
            }
        }

        return $out;
    }

    /** @return list<array{rule: string, key: string, members: list<int>, summary: string, evidence: array<string, mixed>}> */
    private function joinBursts(int $accounts, int $hours): array
    {
        $rows = DB::table('known_devices')->join('members', 'members.user_id', '=', 'known_devices.user_id')
            ->where('members.joined_at', '>=', now()->subDays(30))
            ->get(['device_hash', 'members.id as member_id', 'members.joined_at']);
        $out = [];

        foreach ($rows->groupBy('device_hash') as $hash => $group) {
            $joins = $group->unique('member_id')->sortBy('joined_at')->values();
            for ($i = 0; $i + $accounts - 1 < $joins->count(); $i++) {
                $start = CarbonImmutable::parse((string) $joins[$i]->joined_at);
                $end = CarbonImmutable::parse((string) $joins[$i + $accounts - 1]->joined_at);
                if ($start->diffInHours($end) <= $hours) {
                    $members = array_values($joins->pluck('member_id')->map(fn ($id): int => (int) $id)->all());
                    $out[] = ['rule' => 'join_burst', 'key' => (string) $hash, 'members' => $members,
                        'summary' => count($members)." accounts joined from one browser ({$accounts}+ within {$hours} hours)",
                        'evidence' => ['joined' => self::capped(array_values($joins->map(fn ($j): string => '#'.$j->member_id.' '.CarbonImmutable::parse((string) $j->joined_at)->toDayDateTimeString())->all()))]];
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<int>|null  $only
     * @return list<array{member: int, count: int, orders: list<string>}>
     */
    private function chargebacks(?array $only, int $threshold, int $days): array
    {
        $rows = DB::table('chargebacks')->join('orders', 'orders.id', '=', 'chargebacks.order_id')
            ->whereNotNull('chargebacks.member_id')->where('chargebacks.created_at', '>=', now()->subDays($days))
            ->when($only !== null, fn ($q) => $q->whereIn('chargebacks.member_id', $only))
            ->get(['chargebacks.member_id', 'orders.reference', 'chargebacks.amount_cents', 'chargebacks.created_at']);
        $out = [];

        foreach ($rows->groupBy('member_id') as $member => $group) {
            if ($group->count() >= $threshold) {
                $out[] = ['member' => (int) $member, 'count' => $group->count(),
                    'orders' => self::capped(array_values($group->map(fn ($r): string => $r->reference.' · '.Money::cents((int) $r->amount_cents)->format())->all()))];
            }
        }

        return $out;
    }

    /**
     * Pairs where one linked member is in the other's upline (within five levels).
     *
     * @param  list<int>  $members
     * @return list<array{0: int, 1: int, 2: int}> [upline, downline, levels apart]
     */
    private function uplinePairs(array $members): array
    {
        if (count($members) < 2) {
            return [];
        }

        return array_values(DB::table('genealogy_closure')->whereIn('ancestor_id', $members)->whereIn('descendant_id', $members)->whereBetween('depth', [1, 5])
            ->get(['ancestor_id', 'descendant_id', 'depth'])
            ->map(fn ($r): array => [(int) $r->ancestor_id, (int) $r->descendant_id, (int) $r->depth])->all());
    }

    /**
     * Creates or refreshes a case. A cleared case stays cleared unless new accounts join the pattern;
     * then it opens again for a fresh look.
     *
     * @param  list<int>  $members
     * @param  array<string, mixed>  $evidence
     * @param  array<string, mixed>  $settings
     */
    private function record(string $rule, string $key, array $members, string $summary, array $evidence, array $settings): bool
    {
        sort($members);
        $fingerprint = hash('sha256', $rule.'|'.$key);
        $amount = (int) CommissionEntry::query()->whereIn('member_id', $members)
            ->whereIn('kind', [CommissionEntry::BOOKS, CommissionEntry::CLOTHING, CommissionEntry::REVERSAL])->sum('net_cents');

        return DB::transaction(function () use ($rule, $fingerprint, $members, $summary, $evidence, $settings, $amount): bool {
            $case = RiskCase::query()->where(['rule' => $rule, 'fingerprint' => $fingerprint])->lockForUpdate()->first();
            $severity = in_array($rule, ['shared_tax_id', 'self_referral', 'chargebacks'], true) ? RiskCase::HIGH : RiskCase::MEDIUM;
            $now = now();

            if ($case === null) {
                $case = RiskCase::create([
                    'rule' => $rule, 'fingerprint' => $fingerprint, 'severity' => $severity, 'status' => RiskCase::OPEN,
                    'hold' => (bool) ($settings['hold'][$rule] ?? false), 'summary' => mb_substr($summary, 0, 300), 'evidence' => $evidence,
                    'amount_cents' => max(0, $amount), 'first_seen_at' => $now, 'last_seen_at' => $now,
                ]);
                $case->members()->sync($members);

                return true;
            }

            $known = $case->members()->pluck('members.id')->map(fn ($id): int => (int) $id)->all();
            $new = array_diff($members, $known);
            $update = ['summary' => mb_substr($summary, 0, 300), 'evidence' => $evidence, 'amount_cents' => max(0, $amount), 'last_seen_at' => $now];

            if ($new !== [] && $case->status === RiskCase::CLEARED) {
                $update += ['status' => RiskCase::OPEN, 'hold' => (bool) ($settings['hold'][$rule] ?? false), 'decision_note' => 'Reopened: new accounts joined this pattern'];
            }

            $case->forceFill($update)->save();
            $case->members()->syncWithoutDetaching($members);

            return $new !== [];
        });
    }

    /**
     * Keeps evidence lists readable: the first 20 lines, then a count of the rest.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private static function capped(array $lines, int $max = 20): array
    {
        return count($lines) <= $max ? $lines : [...array_slice($lines, 0, $max), 'and '.(count($lines) - $max).' more'];
    }
}
