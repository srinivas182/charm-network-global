<?php

declare(strict_types=1);

namespace App\Domain\Dashboard;

use App\Domain\Members\Member;
use App\Support\Clock\PlatformClock;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 27 · trends for the distributor dashboard (D3/D4): the member's own earnings for the last
 * six months (Books and Clothing, after deflation), and how their team (5 levels) grew month by month.
 * Read-only; months are business months in the platform zone.
 */
final class MemberDashboardTrends
{
    public const MONTHS = 6;

    public function __construct(private readonly PlatformClock $clock) {}

    /** @return array<string, mixed> */
    public function for(Member $member): array
    {
        $start = $this->clock->today()->startOfMonth()->subMonthsNoOverflow(self::MONTHS - 1);
        $entries = fn (string $kind) => (new Buckets($this->clock, $start, self::MONTHS, 'month'))
            ->fill(DB::table('commission_entries')->where('member_id', $member->id)->where('kind', $kind), 'earned_at', 'net_cents');

        $books = $entries('books');
        $clothing = $entries('clothing');
        $reversals = $entries('reversal');
        $net = array_map(fn (int $b, int $c, int $r): int => $b + $c + $r, $books->values(), $clothing->values(), $reversals->values());

        $team = fn () => DB::table('members')->join('genealogy_closure as gc', 'gc.descendant_id', '=', 'members.id')
            ->where('gc.ancestor_id', $member->id)->whereBetween('gc.depth', [1, 5]);
        $joins = (new Buckets($this->clock, $start, self::MONTHS, 'month'))->fill($team(), 'members.joined_at');
        $before = $team()->where('members.joined_at', '<', $joins->from())->count();
        $size = [];
        $running = $before;
        foreach ($joins->values() as $n) {
            $running += $n;
            $size[] = $running;
        }

        return [
            'months' => $books->keys(),
            'books' => $books->values(),
            'clothing' => $clothing->values(),
            'net' => $net,
            'thisMonthCents' => $net[self::MONTHS - 1],
            'lastMonthCents' => $net[self::MONTHS - 2],
            'teamJoins' => $joins->values(),
            'teamSize' => $size,
            'teamActive' => $team()->where('members.status', Member::STATUS_ACTIVE)->count(),
        ];
    }
}
