<?php

declare(strict_types=1);

namespace App\Domain\Growth;

use App\Support\Clock\PlatformClock;
use Illuminate\Support\Facades\DB;

/** Counts visits to members' personal links (one row per member per day; no visitor data kept). */
final class LinkVisits
{
    public function __construct(private readonly PlatformClock $clock) {}

    public function record(int $memberId): void
    {
        $day = $this->clock->today()->toDateString();

        DB::table('link_visits')->upsert([['member_id' => $memberId, 'day' => $day, 'visits' => 1]], ['member_id', 'day'], ['visits' => DB::raw('link_visits.visits + 1')]);
    }

    /**
     * Visits and joins per week for the last 8 weeks, oldest first.
     *
     * @return list<array{week: string, visits: int, joins: int}>
     */
    public function weekly(int $memberId): array
    {
        $start = $this->clock->today()->startOfWeek()->subWeeks(7);
        $visits = DB::table('link_visits')->where('member_id', $memberId)->where('day', '>=', $start->toDateString())->get(['day', 'visits']);
        $joins = DB::table('members')->where('sponsor_id', $memberId)->where('joined_at', '>=', $start->utc())->pluck('joined_at');
        $out = [];

        for ($i = 0; $i < 8; $i++) {
            $from = $start->addWeeks($i);
            $to = $from->addWeek();
            $out[] = [
                'week' => $from->toDateString(),
                'visits' => (int) $visits->filter(fn ($v): bool => $v->day >= $from->toDateString() && $v->day < $to->toDateString())->sum('visits'),
                'joins' => $joins->filter(fn ($j): bool => (string) $j >= $from->utc()->toDateTimeString() && (string) $j < $to->utc()->toDateTimeString())->count(),
            ];
        }

        return $out;
    }

    /** @return array{visits: int, joins: int, active: int} last 30 days, and joins now active */
    public function totals(int $memberId): array
    {
        $since = $this->clock->today()->subDays(30);

        return [
            'visits' => (int) DB::table('link_visits')->where('member_id', $memberId)->where('day', '>=', $since->toDateString())->sum('visits'),
            'joins' => DB::table('members')->where('sponsor_id', $memberId)->where('joined_at', '>=', $since->utc())->count(),
            'active' => DB::table('members')->where('sponsor_id', $memberId)->where('status', 'active')->count(),
        ];
    }
}
