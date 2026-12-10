<?php

declare(strict_types=1);

namespace App\Domain\Recognition;

use App\Domain\Academy\Academy;
use App\Domain\Members\Member;
use App\Domain\Team\TeamActions;
use App\Support\Clock\PlatformClock;
use Illuminate\Support\Facades\DB;

/**
 * Leader insights: how the member's team (5 levels) is doing and who needs help today.
 * Status only: no contact details, no cards, no money for anyone in the team.
 */
final class TeamHealth
{
    public const LEVELS = 5;

    public function __construct(private readonly TeamActions $actions, private readonly PlatformClock $clock, private readonly Academy $academy) {}

    /** @return array<string, mixed> */
    public function for(Member $leader): array
    {
        $ids = DB::table('genealogy_closure')->where('ancestor_id', $leader->id)->whereBetween('depth', [1, self::LEVELS])->pluck('descendant_id')->all();
        $today = $this->clock->today();
        $statuses = DB::table('members')->whereIn('id', $ids)->groupBy('status')->pluck(DB::raw('COUNT(*)'), 'status')->map(fn ($n): int => (int) $n);
        $actions = $this->actions->for($leader, 200);
        $atRisk = count($actions['autoship_failed']) + count($actions['near_dormant']);

        // Six months: members active at each month's end (a cycle covering that day with a Books purchase), and joins in the month.
        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = $today->startOfMonth()->subMonths($i);
            $end = $i === 0 ? $today : $month->endOfMonth();
            $trend[] = [
                'month' => $month->format('Y-m'),
                'active' => $ids === [] ? 0 : DB::table('member_cycles')->whereIn('member_id', $ids)->whereNotNull('books_order_id')
                    ->where('starts_on', '<=', $end->toDateString())->where('ends_on', '>', $end->toDateString())->distinct()->count('member_id'),
                'joined' => $ids === [] ? 0 : DB::table('members')->whereIn('id', $ids)
                    ->where('joined_at', '>=', $month->utc())->where('joined_at', '<', $month->addMonth()->utc())->count(),
            ];
        }

        $directs = Member::query()->with('user:id,name')->where('sponsor_id', $leader->id)->whereIn('status', [Member::STATUS_ACTIVE, Member::STATUS_PENDING])->get();
        $startedIds = DB::table('lesson_progress')->whereIn('member_id', $directs->pluck('id'))->distinct()->pluck('member_id')->all();
        $notStarted = $directs->filter(fn (Member $m): bool => ! in_array($m->id, $startedIds, true) && $m->joined_at->lt(now()->subDays(3)))
            ->take(20)->map(fn (Member $m): array => ['id' => $m->id, 'name' => $m->user->name, 'level' => 1, 'reason' => 'academy',
                'detail' => __('Joined :days days ago and has not started “First 7 days”', ['days' => (int) $m->joined_at->diffInDays(now())])])->values()->all();
        $finishedStart = $directs->filter(fn (Member $m): bool => $this->academy->completedPath($m, 'start'))->count();

        return [
            'size' => count($ids),
            'counts' => [
                'active' => (int) ($statuses['active'] ?? 0), 'atRisk' => $atRisk, 'dormant' => (int) ($statuses['dormant'] ?? 0),
                'pending' => (int) ($statuses['pending'] ?? 0),
                'new30' => $ids === [] ? 0 : DB::table('members')->whereIn('id', $ids)->where('joined_at', '>=', now()->subDays(30))->count(),
            ],
            'trend' => $trend,
            'academy' => ['directs' => $directs->count(), 'finishedStart' => $finishedStart],
            'suggestions' => [
                'autoship_failed' => array_slice($actions['autoship_failed'], 0, 5),
                'near_dormant' => array_slice($actions['near_dormant'], 0, 5),
                'dormant' => array_slice($actions['dormant'], 0, 5),
                'academy' => array_slice($notStarted, 0, 5),
            ],
        ];
    }
}
