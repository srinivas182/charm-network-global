<?php

declare(strict_types=1);

namespace App\Domain\Team;

use App\Domain\Commerce\Subscription;
use App\Domain\Enrollment\EnrollmentDraft;
use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Member;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The follow-up list: people in a member's team (5 levels) who need a nudge, most urgent first.
 * Shows names and member IDs only; contact details are never exposed (notes go through the platform).
 */
final class TeamActions
{
    public const NEAR_DORMANT_DAYS = 5;

    public const NEW_JOIN_DAYS = 7;

    public function __construct(private readonly GenealogyRepository $genealogy, private readonly PlatformClock $clock) {}

    /**
     * @return array{
     *   autoship_failed: list<array{id: int, name: string, level: int, reason: string, detail: string, notedAt: string|null}>,
     *   near_dormant: list<array{id: int, name: string, level: int, reason: string, detail: string, notedAt: string|null}>,
     *   dormant: list<array{id: int, name: string, level: int, reason: string, detail: string, notedAt: string|null}>,
     *   new_joins: list<array{id: int, name: string, level: int, reason: string, detail: string, notedAt: string|null}>,
     *   stalled_joins: int
     * }
     */
    public function for(Member $member, int $limit = 50): array
    {
        $today = $this->clock->today();
        /** @var array<int, string> $noted */
        $noted = DB::table('team_notes')->where('sender_member_id', $member->id)->where('created_at', '>=', now()->subDays(7))
            ->groupBy('recipient_member_id')->selectRaw('recipient_member_id, max(created_at) as at')->pluck('at', 'recipient_member_id')
            ->map(fn ($at): string => (string) $at)->all();

        $row = fn (Member $m, string $reason, string $detail): array => [
            'id' => $m->id,
            'name' => $m->user->name,
            'level' => (int) $m->getAttribute('depth'),
            'reason' => $reason,
            'detail' => $detail,
            'notedAt' => $noted[$m->id] ?? null,
        ];

        $failed = $this->base($member)->whereHas('subscription', fn ($q) => $q->where('status', Subscription::PAST_DUE))
            ->orderBy('depth')->limit($limit)->get()
            ->map(function (Member $m) use ($row): array {
                $retry = $m->subscription?->next_retry_on;

                return $row($m, 'autoship_failed', $retry !== null ? __('Auto-ship payment declined · next try :date', ['date' => self::day($retry)]) : __('Auto-ship payment declined'));
            })->values()->all();

        $nearDormant = $this->base($member)->where('status', Member::STATUS_ACTIVE)
            ->whereHas('cycles', fn ($q) => $q->whereNull('closed_at')->whereNull('books_order_id')
                ->where('ends_on', '<=', $today->addDays(self::NEAR_DORMANT_DAYS)->toDateString()))
            ->whereDoesntHave('subscription', fn ($q) => $q->where('status', Subscription::ACTIVE))
            ->orderBy('depth')->limit($limit)->get()
            ->map(function (Member $m) use ($row, $today): array {
                $ends = $m->openCycle()?->ends_on;
                $days = $ends === null ? 0 : max(0, (int) $today->diffInDays($ends));

                return $row($m, 'near_dormant', trans_choice('{0} No Books yet · cycle resets today|{1} No Books yet · cycle resets in 1 day|[2,*] No Books yet · cycle resets in :count days', $days));
            })->values()->all();

        $dormant = $this->base($member)->where('status', Member::STATUS_DORMANT)->whereNotNull('restart_deadline')
            ->where('restart_deadline', '>=', $today->toDateString())
            ->orderBy('restart_deadline')->limit($limit)->get()
            ->map(fn (Member $m): array => $row($m, 'dormant', __('Dormant · restart by :date', ['date' => $m->restart_deadline === null ? '' : self::day($m->restart_deadline)])))
            ->values()->all();

        $newJoins = $this->base($member)->where('joined_at', '>=', now()->subDays(self::NEW_JOIN_DAYS))
            ->orderByDesc('joined_at')->limit($limit)->get()
            ->map(fn (Member $m): array => $row($m, 'welcome', (int) $m->getAttribute('depth') === 1 ? __('Joined :date with your link', ['date' => self::day($m->joined_at)]) : __('Joined :date', ['date' => self::day($m->joined_at)])))
            ->values()->all();

        // Started joining with this member's link but did not finish; no personal details are shown.
        $stalled = EnrollmentDraft::query()->where('sponsor_id', $member->id)->whereNull('member_id')
            ->where('created_at', '<=', now()->subDay())->where('expires_at', '>', now())->count();

        return ['autoship_failed' => array_values($failed), 'near_dormant' => array_values($nearDormant), 'dormant' => array_values($dormant), 'new_joins' => array_values($newJoins), 'stalled_joins' => $stalled];
    }

    /** People who need a follow-up now (dashboard card). */
    public function count(Member $member): int
    {
        $a = $this->for($member, 200);

        return count($a['autoship_failed']) + count($a['near_dormant']) + count($a['dormant']);
    }

    /** @return Builder<Member> */
    private function base(Member $member): Builder
    {
        return $this->genealogy->downline($member->id)->with(['subscription', 'user:id,name']);
    }

    /** A short date in the member's language, e.g. "Dec 12, 2026" / "12 dic 2026". */
    private static function day(CarbonInterface $date): string
    {
        return $date->locale(app()->getLocale())->isoFormat('ll');
    }
}
