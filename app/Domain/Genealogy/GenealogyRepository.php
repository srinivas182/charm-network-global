<?php

declare(strict_types=1);

namespace App\Domain\Genealogy;

use App\Domain\Members\Member;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read side of the genealogy (closure table, ADR-0004).
 * Every query here is a single indexed lookup, whatever the size of the tree.
 */
final class GenealogyRepository
{
    /**
     * Uplines of a member, nearest first, up to $maxDepth levels (depth 1 = sponsor).
     * The commission engine later filters these for active/qualified members (compression).
     *
     * @return Collection<int, Member>
     */
    public function uplines(int $memberId, ?int $maxDepth = null): Collection
    {
        /** @var array<int, int> $depths ancestor id => depth */
        $depths = DB::table('genealogy_closure')
            ->where('descendant_id', $memberId)
            ->where('depth', '>', 0)
            ->when($maxDepth !== null, fn ($q) => $q->where('depth', '<=', $maxDepth))
            ->orderBy('depth')
            ->pluck('depth', 'ancestor_id')
            ->map(fn ($d): int => (int) $d)
            ->all();

        $members = Member::query()->findMany(array_keys($depths))->keyBy('id');
        $ordered = new Collection;

        foreach ($depths as $id => $depth) {
            $member = $members->get($id);
            if ($member instanceof Member) {
                $member->setAttribute('depth', $depth);
                $ordered->push($member);
            }
        }

        return $ordered;
    }

    /**
     * Number of members on each level below a member, e.g. [1 => 14, 2 => 38, ...].
     *
     * @return array<int, int>
     */
    public function levelCounts(int $memberId, int $levels = 5): array
    {
        $rows = DB::table('genealogy_closure')
            ->where('ancestor_id', $memberId)
            ->whereBetween('depth', [1, $levels])
            ->groupBy('depth')
            ->selectRaw('depth, count(*) as total')
            ->pluck('total', 'depth');

        $counts = [];
        for ($level = 1; $level <= $levels; $level++) {
            $counts[$level] = (int) ($rows[$level] ?? 0);
        }

        return $counts;
    }

    /**
     * Status counts per level, e.g. [1 => ['active' => 14, 'dormant' => 2], ...].
     *
     * @return array<int, array<string, int>>
     */
    public function levelStatusCounts(int $memberId, int $levels = 5): array
    {
        $result = array_fill_keys(range(1, $levels), []);

        DB::table('genealogy_closure as gc')
            ->join('members as m', 'm.id', '=', 'gc.descendant_id')
            ->where('gc.ancestor_id', $memberId)
            ->whereBetween('gc.depth', [1, $levels])
            ->groupBy('gc.depth', 'm.status')
            ->selectRaw('gc.depth as depth, m.status as status, count(*) as total')
            ->get()
            ->each(function (object $row) use (&$result): void {
                /** @var object{depth: int|string, status: string, total: int|string} $row */
                $result[(int) $row->depth][$row->status] = (int) $row->total;
            });

        return $result;
    }

    public function downlineSize(int $memberId): int
    {
        return DB::table('genealogy_closure')->where('ancestor_id', $memberId)->where('depth', '>', 0)->count();
    }

    /** Is $descendantId inside $ancestorId's downline (or the same member)? */
    public function isInDownline(int $ancestorId, int $descendantId, ?int $maxDepth = null): bool
    {
        return DB::table('genealogy_closure')
            ->where('ancestor_id', $ancestorId)
            ->where('descendant_id', $descendantId)
            ->when($maxDepth !== null, fn ($q) => $q->where('depth', '<=', $maxDepth))
            ->exists();
    }

    /** Depth of $descendantId below $ancestorId, or null when not in the downline. */
    public function depthBetween(int $ancestorId, int $descendantId): ?int
    {
        $depth = DB::table('genealogy_closure')
            ->where('ancestor_id', $ancestorId)
            ->where('descendant_id', $descendantId)
            ->value('depth');

        return $depth === null ? null : (int) $depth;
    }

    /**
     * Direct children of a member with the size of each child's own downline.
     *
     * @return Collection<int, Member>
     */
    public function children(int $memberId, int $limit = 200): Collection
    {
        return Member::query()
            ->with('user:id,name')
            ->where('sponsor_id', $memberId)
            ->withCount(['directs'])
            ->selectSub(
                DB::table('genealogy_closure')->selectRaw('count(*) - 1')->whereColumn('ancestor_id', 'members.id'),
                'team_size',
            )
            ->addSelect('members.*')
            ->tap(fn (Builder $q) => self::withCard($q))
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Sprint 25f · What a tree card shows besides the name: the clothing rank of the member's
     * latest cycle and their published website photo (already checked when the site went live).
     *
     * @param  Builder<Member>  $query
     * @return Builder<Member>
     */
    public static function withCard(Builder $query): Builder
    {
        return $query
            ->selectSub(DB::table('member_cycles')->select('cp_rank')->whereColumn('member_cycles.member_id', 'members.id')->orderByDesc('number')->limit(1), 'cp_rank')
            ->selectSub(DB::table('member_sites')->select('live_photo')->whereColumn('member_sites.member_id', 'members.id')
                ->whereNotNull('live')->where('status', '!=', 'unpublished')->limit(1), 'card_photo')
            ->selectSub(DB::table('users')->select('avatar_path')->whereColumn('users.id', 'members.user_id')->limit(1), 'card_avatar')
            // Sprint 28b · people who joined their team (5 levels) since the 1st, shown on the card.
            ->selectSub(DB::table('genealogy_closure as nc')->join('members as nm', 'nm.id', '=', 'nc.descendant_id')
                ->whereColumn('nc.ancestor_id', 'members.id')->whereBetween('nc.depth', [1, 5])
                ->where('nm.joined_at', '>=', app(PlatformClock::class)->today()->startOfMonth()->utc())
                ->selectRaw('count(*)'), 'card_new');
    }

    /**
     * Sprint 25f · Summary tiles for My team: size (5 levels), new this month, active, and the
     * team's purchase volume this month (Books and clothing). Never anyone's earnings.
     *
     * @return array{size: int, newThisMonth: int, active: int, volumeCents: int}
     */
    public function summary(int $memberId, CarbonImmutable $monthStart, int $levels = 5): array
    {
        $ids = DB::table('genealogy_closure')->where('ancestor_id', $memberId)->whereBetween('depth', [1, $levels])->select('descendant_id');
        $from = $monthStart->utc();

        $row = DB::table('members')->whereIn('id', $ids)
            ->selectRaw('count(*) as size, sum(case when joined_at >= ? then 1 else 0 end) as new_count, sum(case when status = ? then 1 else 0 end) as active', [$from, Member::STATUS_ACTIVE])
            ->first();

        $books = (int) DB::table('orders')->whereIn('member_id', $ids)->where('status', 'paid')->where('paid_at', '>=', $from)->sum('subtotal_cents');
        $clothing = (int) DB::table('shopify_orders')->whereIn('buyer_member_id', $ids)->where('status', 'paid')->where('ordered_at', '>=', $from)->sum('volume_cents');

        return ['size' => (int) ($row->size ?? 0), 'newThisMonth' => (int) ($row->new_count ?? 0), 'active' => (int) ($row->active ?? 0), 'volumeCents' => $books + $clothing];
    }

    /**
     * Members on one level of the downline (list view), optionally filtered.
     *
     * @param  list<string>|null  $statuses
     * @return LengthAwarePaginator<int, Member>
     */
    public function level(int $memberId, int $level, ?array $statuses = null, ?string $search = null, int $perPage = 50): LengthAwarePaginator
    {
        return $this->downlineQuery($memberId, $search, $level, $level)
            ->when($statuses !== null, fn ($q) => $q->whereIn('status', $statuses))
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * Search the whole downline (up to $maxDepth) by ID, name, username or email.
     *
     * @return Collection<int, Member>
     */
    public function search(int $memberId, string $search, int $maxDepth = 5, int $limit = 20): Collection
    {
        return $this->downlineQuery($memberId, $search, 1, $maxDepth)
            ->orderBy('depth')
            ->limit($limit)
            ->get();
    }

    /**
     * The downline down to $maxDepth as a query (with `depth`), for lists that filter further.
     *
     * @return Builder<Member>
     */
    public function downline(int $memberId, int $maxDepth = 5): Builder
    {
        return $this->downlineQuery($memberId, null, 1, $maxDepth);
    }

    /**
     * @return Builder<Member>
     */
    private function downlineQuery(int $memberId, ?string $search, int $minDepth, int $maxDepth): Builder
    {
        $inRange = DB::table('genealogy_closure')
            ->select('descendant_id')
            ->where('ancestor_id', $memberId)
            ->whereBetween('depth', [$minDepth, $maxDepth]);

        return Member::query()
            ->with('user:id,name')
            ->whereIn('id', $inRange)
            ->select('members.*')
            ->tap(fn (Builder $q) => self::withCard($q))
            ->selectSub(
                DB::table('genealogy_closure')->select('depth')->where('ancestor_id', $memberId)->whereColumn('descendant_id', 'members.id'),
                'depth',
            )
            ->when($search !== null && trim($search) !== '', function (Builder $q) use ($search): void {
                $term = trim((string) $search);
                $q->where(function (Builder $q) use ($term): void {
                    if (ctype_digit($term)) {
                        $q->orWhere('id', (int) $term);
                    }
                    $q->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
                        ->orWhere('username', 'like', addcslashes(strtolower($term), '%_\\').'%');
                });
            });
    }
}
