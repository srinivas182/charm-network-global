<?php

declare(strict_types=1);

namespace App\Domain\Disclosure;

use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Builds Income Disclosure figures from the commission ledger (never typed in).
 *
 * Who is counted: every member activated before the end of the period, whatever their
 * status now, including those who earned nothing. The company's own root account is left out.
 * Earnings: Books and clothing commissions earned in the period, less reversals (refunds and
 * chargebacks). Purchases: what the member paid CNG in the period (Books Package, membership,
 * shipping and tax), after refunds.
 * Groups smaller than MIN_GROUP are merged with a neighbour so no one's income can be worked out.
 */
final class DisclosureBuilder
{
    public const MIN_GROUP = 10;

    public function __construct(private readonly PlatformClock $clock) {}

    /** @return array<string, mixed> */
    public function build(string $start, string $end, bool $includePurchases): array
    {
        $tz = $this->clock->timezone();
        $from = CarbonImmutable::parse($start, $tz)->startOfDay();
        $to = CarbonImmutable::parse($end, $tz)->startOfDay()->addDay(); // exclusive

        if ($to <= $from) {
            throw new InvalidArgumentException('The period must end after it starts.');
        }

        $fromUtc = $from->utc();
        $toUtc = $to->utc();

        $members = DB::table('members')->whereNotNull('sponsor_id')->whereNotNull('activated_at')->where('activated_at', '<', $toUtc)
            ->pluck('activated_at', 'id');

        $earned = DB::table('commission_entries')->whereIn('kind', ['books', 'clothing', 'reversal'])
            ->where('earned_at', '>=', $fromUtc)->where('earned_at', '<', $toUtc)
            ->groupBy('member_id')->pluck(DB::raw('SUM(net_cents)'), 'member_id');

        $paid = $includePurchases ? DB::table('orders')->whereNotNull('member_id')->where('status', 'paid')
            ->where('paid_at', '>=', $fromUtc)->where('paid_at', '<', $toUtc)
            ->groupBy('member_id')->pluck(DB::raw('SUM(total_cents)'), 'member_id') : collect();

        $ranks = DB::table('member_cycles')->whereNotNull('cp_rank')
            ->where('starts_on', '<', $to->toDateString())->where('ends_on', '>', $from->toDateString())
            ->groupBy('member_id')->pluck(DB::raw('MAX(cp_rank)'), 'member_id');

        $byRank = [];
        $byTenure = [];
        $allE = [];
        $allP = [];

        foreach ($members as $id => $activatedAt) {
            $e = (int) ($earned[$id] ?? 0);
            $p = (int) ($paid[$id] ?? 0);
            $allE[] = $e;
            $allP[] = $p;

            $rank = isset($ranks[$id]) ? (int) $ranks[$id] : 0;
            $byRank[$rank]['e'][] = $e;
            $byRank[$rank]['p'][] = $p;

            $years = (int) floor(CarbonImmutable::parse((string) $activatedAt)->diffInDays($toUtc) / 365);
            $tenure = min($years, 2);
            $byTenure[$tenure]['e'][] = $e;
            $byTenure[$tenure]['p'][] = $p;
        }

        ksort($byRank);
        ksort($byTenure);

        $rankGroups = [];
        foreach ($byRank as $rank => $g) {
            $rankGroups[] = ['from' => $rank === 0 ? 'No clothing rank' : 'CP'.$rank, 'to' => null, 'e' => $g['e'], 'p' => $g['p']];
        }
        $tenureNames = ['Under 1 year', '1 to 2 years', '2 years or more'];
        $tenureGroups = [];
        foreach ($byTenure as $t => $g) {
            $tenureGroups[] = ['from' => $tenureNames[$t], 'to' => null, 'e' => $g['e'], 'p' => $g['p']];
        }

        $population = count($allE);
        $overall = EarningsStats::of($allE, $allP);

        return [
            'period' => ['start' => $from->toDateString(), 'end' => $to->subDay()->toDateString()],
            'population' => $population,
            'include_purchases' => $includePurchases,
            'min_group' => self::MIN_GROUP,
            'suppressed' => $population < self::MIN_GROUP,
            'overall' => ['label' => 'All members'] + $this->maybeSuppress($overall, $population < self::MIN_GROUP) + ['share_bp' => $population > 0 ? 10000 : 0],
            'sections' => [
                ['key' => 'rank', 'title' => 'By highest clothing rank reached in the period', 'rows' => $this->rows($rankGroups, $population)],
                ['key' => 'tenure', 'title' => 'By time as a member at the end of the period', 'rows' => $this->rows($tenureGroups, $population)],
            ],
        ];
    }

    /**
     * Merges small groups with a neighbour, then computes each row.
     *
     * @param  list<array{from: string, to: string|null, e: list<int>, p: list<int>}>  $groups
     * @return list<array<string, mixed>>
     */
    private function rows(array $groups, int $population): array
    {
        $merged = true;
        while ($merged && count($groups) > 1) {
            $merged = false;
            foreach ($groups as $i => $g) {
                if (count($g['e']) < self::MIN_GROUP) {
                    $j = $i + 1 < count($groups) ? $i + 1 : $i - 1;
                    [$a, $b] = $j > $i ? [$i, $j] : [$j, $i];
                    $groups[$a] = ['from' => $groups[$a]['from'], 'to' => $groups[$b]['to'] ?? $groups[$b]['from'],
                        'e' => [...$groups[$a]['e'], ...$groups[$b]['e']], 'p' => [...$groups[$a]['p'], ...$groups[$b]['p']]];
                    unset($groups[$b]);
                    $groups = array_values($groups);
                    $merged = true;
                    break;
                }
            }
        }

        return array_map(function (array $g) use ($population): array {
            $stats = EarningsStats::of($g['e'], $g['p']);

            return ['label' => $g['to'] === null ? $g['from'] : $g['from'].' to '.$g['to'],
                'share_bp' => $population > 0 ? intdiv($stats['members'] * 10000, $population) : 0]
                + $this->maybeSuppress($stats, $stats['members'] < self::MIN_GROUP);
        }, $groups);
    }

    /**
     * @param  array<string, int>  $stats
     * @return array<string, int|bool|null>
     */
    private function maybeSuppress(array $stats, bool $suppress): array
    {
        if (! $suppress) {
            return $stats + ['suppressed' => false];
        }

        return ['members' => $stats['members'], 'suppressed' => true] + array_fill_keys(array_keys(array_diff_key($stats, ['members' => 0])), null);
    }
}
