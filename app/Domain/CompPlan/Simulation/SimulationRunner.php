<?php

declare(strict_types=1);

namespace App\Domain\CompPlan\Simulation;

use App\Domain\Commissions\CommissionEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs a simulation: an accuracy replay (history as it happened, must match the ledger), then the
 * draft over the same orders. Stores every line before/after, per-member totals and a summary.
 * Writes nothing to the commission ledger.
 */
final class SimulationRunner
{
    /** Payout as a share of product sales: amber above, red above (direct-selling norm is 35–45%). */
    public const RATIO_AMBER_BP = 4000;

    public const RATIO_RED_BP = 4500;

    public function __construct(private readonly PlanReplay $replay, private readonly PlanChecks $checks) {}

    public function run(PlanSimulation $sim): void
    {
        $sim->forceFill(['status' => PlanSimulation::RUNNING, 'started_at' => now(), 'progress' => 1, 'error' => null])->save();

        try {
            $draft = $sim->draft;
            $plan = $draft->toPlan();

            $baseline = $this->replay->run(null, $sim->period_from, $sim->period_to, fn (int $p) => $this->progress($sim, intdiv($p, 4)));
            $actual = $this->actualLines($baseline['from'], $baseline['to']);
            $accuracy = $this->accuracy($actual, $baseline['lines']);

            $proposed = $this->replay->run($plan, $sim->period_from, $sim->period_to, fn (int $p) => $this->progress($sim, 25 + intdiv($p * 60, 100)));
            $merged = $this->merge($actual, $proposed['lines']);

            DB::transaction(function () use ($sim, $merged, $proposed, $accuracy, $plan): void {
                DB::table('plan_simulation_lines')->where('plan_simulation_id', $sim->id)->delete();
                DB::table('plan_simulation_members')->where('plan_simulation_id', $sim->id)->delete();

                foreach (array_chunk($merged, 1000) as $chunk) {
                    DB::table('plan_simulation_lines')->insert(array_map(fn (array $l): array => [
                        'plan_simulation_id' => $sim->id, 'member_id' => $l['member_id'], 'source_type' => $l['source_type'], 'source_id' => $l['source_id'],
                        'source_ref' => $l['source_ref'] === null ? null : mb_substr((string) $l['source_ref'], 0, 40), 'kind' => $l['kind'], 'level' => $l['level'],
                        'earned_at' => $l['earned_at'], 'current_cents' => $l['current_cents'], 'proposed_cents' => $l['proposed_cents'],
                        'current_detail' => $l['current_detail'] === null ? null : mb_substr($l['current_detail'], 0, 300),
                        'proposed_detail' => $l['proposed_detail'] === null ? null : mb_substr($l['proposed_detail'], 0, 300), 'estimated' => $l['estimated'],
                    ], $chunk));
                }

                $members = [];
                foreach ($merged as $l) {
                    $m = $members[$l['member_id']] ?? ['current' => 0, 'proposed' => 0, 'lines' => 0];
                    $m['current'] += $l['current_cents'];
                    $m['proposed'] += $l['proposed_cents'];
                    $m['lines']++;
                    $members[$l['member_id']] = $m;
                }

                foreach (array_chunk($members, 1000, true) as $chunk) {
                    $rows = [];
                    foreach ($chunk as $id => $m) {
                        $rows[] = ['plan_simulation_id' => $sim->id, 'member_id' => $id, 'current_cents' => $m['current'], 'proposed_cents' => $m['proposed'], 'change_cents' => $m['proposed'] - $m['current'], 'lines' => $m['lines']];
                    }
                    DB::table('plan_simulation_members')->insert($rows);
                }

                $sim->forceFill([
                    'status' => PlanSimulation::DONE, 'progress' => 100, 'finished_at' => now(),
                    'summary' => $this->summary($merged, $members, $proposed['sales_cents'], $proposed['estimated'], $accuracy) + ['checks' => $this->checks->for($plan)],
                ])->save();
            });
        } catch (Throwable $e) {
            $sim->forceFill(['status' => PlanSimulation::FAILED, 'error' => mb_substr($e->getMessage(), 0, 1000), 'finished_at' => now()])->save();

            throw $e;
        }
    }

    private function progress(PlanSimulation $sim, int $percent): void
    {
        $percent = max(1, min(99, $percent));

        if ($percent > $sim->progress) {
            $sim->forceFill(['progress' => $percent])->saveQuietly();
        }
    }

    /**
     * What the ledger really paid in the period: commission lines and reversals.
     *
     * @return array<string, array<string, mixed>>
     */
    private function actualLines(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $out = [];

        DB::table('commission_entries')->whereIn('kind', [CommissionEntry::BOOKS, CommissionEntry::CLOTHING, CommissionEntry::REVERSAL])
            ->whereNotNull('source_type')->where('earned_at', '>=', $from)->where('earned_at', '<', $to)
            ->where(fn ($q) => $q->where('kind', '!=', CommissionEntry::REVERSAL)->orWhereNotNull('reverses_id'))
            ->select(['id', 'member_id', 'kind', 'source_type', 'source_id', 'source_ref', 'level', 'earned_at', 'net_cents', 'rule_detail'])
            ->chunkById(5000, function ($rows) use (&$out): void {
                foreach ($rows as $e) {
                    $kind = $e->kind === CommissionEntry::REVERSAL ? 'reversal' : (string) $e->kind;
                    $level = $e->level === null ? null : (int) $e->level;
                    $key = self::key($kind, (string) $e->source_type, (int) $e->source_id, (int) $e->member_id, $level);
                    $out[$key] = [
                        'member_id' => (int) $e->member_id, 'source_type' => (string) $e->source_type, 'source_id' => (int) $e->source_id, 'source_ref' => $e->source_ref,
                        'kind' => $kind, 'level' => $level, 'earned_at' => (string) $e->earned_at,
                        'current_cents' => (int) ($out[$key]['current_cents'] ?? 0) + (int) $e->net_cents, 'current_detail' => $e->rule_detail,
                    ];
                }
            });

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $actual
     * @param  list<array<string, mixed>>  $replayed
     * @return array{lines: int, matched: int, mismatched: int, ledger_cents: int, replay_cents: int}
     */
    private function accuracy(array $actual, array $replayed): array
    {
        $byKey = [];
        foreach ($replayed as $l) {
            $key = self::key($l['kind'], $l['source_type'], $l['source_id'], $l['member_id'], $l['level']);
            $byKey[$key] = (int) ($byKey[$key] ?? 0) + $l['proposed_cents'];
        }

        $keys = array_unique([...array_keys($actual), ...array_keys($byKey)]);
        $matched = 0;
        foreach ($keys as $key) {
            $matched += (int) ($actual[$key]['current_cents'] ?? 0) === (int) ($byKey[$key] ?? 0) ? 1 : 0;
        }

        return [
            'lines' => count($keys), 'matched' => $matched, 'mismatched' => count($keys) - $matched,
            'ledger_cents' => array_sum(array_column($actual, 'current_cents')), 'replay_cents' => array_sum($byKey),
        ];
    }

    /**
     * Current (ledger) and proposed side by side, one row per member per order per level.
     *
     * @param  array<string, array<string, mixed>>  $actual
     * @param  list<array<string, mixed>>  $proposed
     * @return list<array<string, mixed>>
     */
    private function merge(array $actual, array $proposed): array
    {
        $rows = [];

        foreach ($actual as $key => $a) {
            $rows[$key] = $a + ['proposed_cents' => 0, 'proposed_detail' => null, 'estimated' => false];
        }

        foreach ($proposed as $p) {
            $key = self::key($p['kind'], $p['source_type'], $p['source_id'], $p['member_id'], $p['level']);
            $row = $rows[$key] ?? [
                'member_id' => $p['member_id'], 'source_type' => $p['source_type'], 'source_id' => $p['source_id'], 'source_ref' => $p['source_ref'],
                'kind' => $p['kind'], 'level' => $p['level'], 'earned_at' => $p['earned_at'], 'current_cents' => 0, 'current_detail' => null, 'proposed_cents' => 0, 'estimated' => false,
            ];
            $row['proposed_cents'] += $p['proposed_cents'];
            $row['proposed_detail'] = $p['detail'];
            $row['estimated'] = $row['estimated'] || $p['estimated'];
            $rows[$key] = $row;
        }

        return array_values(array_filter($rows, fn (array $r): bool => $r['current_cents'] !== 0 || $r['proposed_cents'] !== 0));
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<int, array{current: int, proposed: int, lines: int}>  $members
     * @param  array{lines: int, matched: int, mismatched: int, ledger_cents: int, replay_cents: int}  $accuracy
     * @return array<string, mixed>
     */
    private function summary(array $lines, array $members, int $sales, int $estimated, array $accuracy): array
    {
        $current = array_sum(array_column($lines, 'current_cents'));
        $proposed = array_sum(array_column($lines, 'proposed_cents'));
        /** @var array<string, array{0: int, 1: int}> $byType */
        $byType = ['books' => [0, 0], 'clothing' => [0, 0], 'reversal' => [0, 0]];
        /** @var array<int, array{0: int, 1: int}> $byLevel */
        $byLevel = [];

        foreach ($lines as $l) {
            $kind = (string) $l['kind'];
            $byType[$kind] = [$byType[$kind][0] + (int) $l['current_cents'], $byType[$kind][1] + (int) $l['proposed_cents']];
            if ($kind !== 'reversal' && $l['level'] !== null) {
                $lv = (int) $l['level'];
                $prev = $byLevel[$lv] ?? [0, 0];
                $byLevel[$lv] = [$prev[0] + (int) $l['current_cents'], $prev[1] + (int) $l['proposed_cents']];
            }
        }
        ksort($byLevel);

        $gain = $lose = $same = 0;
        $buckets = ['−$100 or more' => 0, '−$10 to −$100' => 0, 'Under −$10' => 0, 'No change' => 0, 'Under +$10' => 0, '+$10 to +$100' => 0, '+$100 or more' => 0];

        foreach ($members as $m) {
            $c = $m['proposed'] - $m['current'];
            $c > 0 ? $gain++ : ($c < 0 ? $lose++ : $same++);
            $label = match (true) {
                $c <= -10000 => '−$100 or more', $c <= -1000 => '−$10 to −$100', $c < 0 => 'Under −$10', $c === 0 => 'No change',
                $c < 1000 => 'Under +$10', $c < 10000 => '+$10 to +$100', default => '+$100 or more',
            };
            $buckets[$label]++;
        }

        $ratio = fn (int $cents): ?int => $sales > 0 ? intdiv($cents * 10000, $sales) : null;
        $proposedRatio = $ratio($proposed);

        return [
            'current_cents' => $current, 'proposed_cents' => $proposed, 'change_cents' => $proposed - $current,
            'change_bp' => $current !== 0 ? intdiv(($proposed - $current) * 10000, abs($current)) : null,
            'sales_cents' => $sales, 'current_ratio_bp' => $ratio($current), 'proposed_ratio_bp' => $proposedRatio,
            'ratio_level' => $proposedRatio === null ? 'unknown' : ($proposedRatio > self::RATIO_RED_BP ? 'red' : ($proposedRatio > self::RATIO_AMBER_BP ? 'amber' : 'ok')),
            'by_type' => array_map(fn (array $v): array => ['current_cents' => $v[0], 'proposed_cents' => $v[1]], $byType),
            'by_level' => array_map(fn (array $v): array => ['current_cents' => $v[0], 'proposed_cents' => $v[1]], $byLevel),
            'members' => ['total' => count($members), 'gain' => $gain, 'lose' => $lose, 'same' => $same],
            'distribution' => $buckets,
            'lines' => count($lines), 'estimated_lines' => $estimated,
            'accuracy' => $accuracy,
        ];
    }

    private static function key(string $kind, string $sourceType, int $sourceId, int $memberId, ?int $level): string
    {
        return ($kind === 'reversal' ? 'r' : 'p').'|'.$sourceType.'|'.$sourceId.'|'.$memberId.'|'.(int) $level;
    }
}
