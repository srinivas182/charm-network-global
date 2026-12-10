<?php

declare(strict_types=1);

namespace App\Domain\Recognition;

use App\Domain\Academy\Academy;
use App\Domain\Academy\Course;
use App\Domain\Members\Member;
use App\Domain\Sites\MemberSite;
use App\Notifications\BadgeEarned;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Awards badges and builds the celebrations feeds. Reads activity only (orders, cycles, courses,
 * websites, retail log); it never reads commissions or money, and nothing it returns has an amount.
 */
final class Recognition
{
    public function __construct(private readonly Academy $academy, private readonly RecognitionSettings $settings) {}

    /**
     * Awards any badges the member has earned and not yet received. Returns the new badge keys.
     *
     * @return list<string>
     */
    public function evaluate(Member $member, bool $notify = true): array
    {
        $earned = [];
        if ($member->activated_at !== null) {
            $earned[] = 'first_books';
        }

        $streak = 0;
        foreach (DB::table('member_cycles')->where('member_id', $member->id)->whereNotNull('closed_at')->orderByDesc('number')->limit(13)->pluck('books_order_id') as $order) {
            if ($order === null) {
                break;
            }
            $streak++;
        }
        foreach (Badges::STREAKS as $n) {
            if ($streak >= $n) {
                $earned[] = "autoship_{$n}";
            }
        }

        if (DB::table('retail_sales')->where('member_id', $member->id)->exists()) {
            $earned[] = 'first_retail';
        }
        if (MemberSite::query()->where('member_id', $member->id)->where('status', MemberSite::PUBLISHED)->exists()) {
            $earned[] = 'website_live';
        }
        foreach (DB::table('course_completions')->join('courses', 'courses.id', '=', 'course_completions.course_id')->where('member_id', $member->id)->pluck('courses.slug') as $slug) {
            $earned[] = 'academy:'.$slug;
        }
        $helped = Member::query()->where('sponsor_id', $member->id)->get()->filter(fn (Member $m): bool => $this->academy->completedPath($m, 'start'))->count();
        if ($helped >= 3) {
            $earned[] = 'mentor_3';
        }

        $have = DB::table('member_badges')->where('member_id', $member->id)->pluck('badge')->all();
        $new = array_values(array_diff($earned, $have));
        if ($new === []) {
            return [];
        }

        DB::table('member_badges')->insertOrIgnore(array_map(fn (string $b): array => ['member_id' => $member->id, 'badge' => $b, 'earned_at' => now()], $new));
        if ($notify) {
            $member->loadMissing('user');
            // The first Books badge arrives with the order confirmation, so it gets no alert of its own.
            foreach (array_diff($new, ['first_books']) as $badge) {
                $member->user->notify(new BadgeEarned(self::label($badge, $member->user->locale ?? 'en')));
            }
        }

        return $new;
    }

    /** Nightly: catches badges earned from activity the member has not looked at yet. */
    public function evaluateAll(): int
    {
        $count = 0;
        Member::query()->whereNotNull('sponsor_id')->whereNotNull('activated_at')->whereNotIn('status', [Member::STATUS_CANCELLED, Member::STATUS_FORFEITED])
            ->chunkById(500, function ($members) use (&$count): void {
                foreach ($members as $m) {
                    $count += count($this->evaluate($m));
                }
            });

        return $count;
    }

    /** @return list<array{badge: string, label: string, icon: string, description: string, earnedAt: string}> */
    public function badges(Member $member, string $locale): array
    {
        return array_values(DB::table('member_badges')->where('member_id', $member->id)->orderBy('earned_at')->get(['badge', 'earned_at'])
            ->map(fn ($b): array => self::present((string) $b->badge, (string) $b->earned_at, $locale))->all());
    }

    /**
     * Badges earned in the member's team (5 levels) and by the member, newest first.
     *
     * @return list<array{memberId: int, name: string, level: int, mine: bool, badge: string, label: string, icon: string, description: string, earnedAt: string}>
     */
    public function teamFeed(Member $member, string $locale, int $days = 60, int $limit = 40, ?string $group = null): array
    {
        $badges = $group === null ? null : (Badges::GROUPS[$group] ?? null);
        $levels = DB::table('genealogy_closure')->where('ancestor_id', $member->id)->whereBetween('depth', [0, 5])->pluck('depth', 'descendant_id');

        return array_values(DB::table('member_badges')->join('members', 'members.id', '=', 'member_badges.member_id')->join('users', 'users.id', '=', 'members.user_id')
            ->whereIn('member_badges.member_id', $levels->keys())->where('earned_at', '>=', now()->subDays($days))
            ->when($badges !== null, fn ($q) => $q->where(fn ($w) => collect($badges)->each(fn (string $b) => str_ends_with($b, ':') ? $w->orWhere('badge', 'like', $b.'%') : $w->orWhere('badge', $b))))
            ->orderByDesc('earned_at')->orderByDesc('member_badges.id')->limit($limit)
            ->get(['member_badges.member_id', 'users.name', 'badge', 'earned_at'])
            ->map(fn ($r): array => ['memberId' => (int) $r->member_id, 'name' => (string) $r->name, 'level' => (int) $levels[$r->member_id],
                'mine' => (int) $r->member_id === $member->id] + self::present((string) $r->badge, (string) $r->earned_at, $locale))->all());
    }

    /**
     * The company wall: members who chose to appear, first name and last initial only.
     *
     * @return list<array{name: string, badge: string, label: string, icon: string, description: string, earnedAt: string}>|null null when the wall is off
     */
    public function wall(string $locale, int $limit = 50): ?array
    {
        if (! $this->settings->get()['company_wall']) {
            return null;
        }

        return array_values(DB::table('member_badges')->join('members', 'members.id', '=', 'member_badges.member_id')->join('users', 'users.id', '=', 'members.user_id')
            ->where('members.show_on_wall', true)->whereNotIn('members.status', [Member::STATUS_CANCELLED, Member::STATUS_FORFEITED])
            ->where('earned_at', '>=', now()->subDays(30))->orderByDesc('earned_at')->limit($limit)
            ->get(['users.name', 'badge', 'earned_at'])
            ->map(fn ($r): array => ['name' => self::shortName((string) $r->name)] + self::present((string) $r->badge, (string) $r->earned_at, $locale))->all());
    }

    public static function shortName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [$name];

        return count($parts) > 1 ? $parts[0].' '.mb_substr((string) end($parts), 0, 1).'.' : $parts[0];
    }

    public static function label(string $badge, string $locale): string
    {
        $d = self::describe($badge, $locale);

        return $d['course'] !== null ? __('Finished “:course”', ['course' => $d['course']]) : __($d['label']);
    }

    /** @return array{badge: string, label: string, icon: string, description: string, earnedAt: string} */
    private static function present(string $badge, string $earnedAt, string $locale): array
    {
        $d = self::describe($badge, $locale);

        return ['badge' => $badge, 'label' => self::label($badge, $locale), 'icon' => $d['icon'], 'description' => __($d['description']),
            'earnedAt' => CarbonImmutable::parse($earnedAt, 'UTC')->toIso8601String()];
    }

    /** @return array{label: string, icon: string, description: string, course: string|null} */
    private static function describe(string $badge, string $locale): array
    {
        $course = null;
        if (str_starts_with($badge, 'academy:')) {
            $row = Course::query()->where('slug', substr($badge, 8))->first();
            $course = $row === null ? substr($badge, 8) : Course::pick($row->title, $locale);
        }

        return Badges::describe($badge, $course);
    }
}
