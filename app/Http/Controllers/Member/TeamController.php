<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Genealogy\GenealogyRepository;
use App\Domain\Members\Member;
use App\Http\Presenters\MemberPresenter;
use App\Support\Clock\PlatformClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D5 · My team. A member sees their own downline five levels deep: a tree that
 * loads one level at a time, and a list per level with a "needs help" filter.
 * Members never see anyone outside their downline, and never contact details.
 */
final class TeamController
{
    private const LEVELS = 5;

    public function __construct(private readonly GenealogyRepository $genealogy) {}

    public function index(Request $request): Response
    {
        $me = $this->me($request);
        $filters = $request->validate([
            'level' => ['nullable', 'integer', 'between:1,5'],
            'needs_help' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:60'],
        ]);
        $level = (int) ($filters['level'] ?? 1);
        $needsHelp = (bool) ($filters['needs_help'] ?? false);

        $list = $this->genealogy->level($me->id, $level, $needsHelp ? [Member::STATUS_DORMANT] : null, $filters['q'] ?? null);

        return Inertia::render('team', [
            'me' => MemberPresenter::node(GenealogyRepository::withCard(Member::query()->select('members.*'))->with('user:id,name')->findOrFail($me->id)),
            'summary' => $this->genealogy->summary($me->id, app(PlatformClock::class)->today()->startOfMonth(), self::LEVELS),
            'levels' => $this->genealogy->levelStatusCounts($me->id, self::LEVELS),
            'children' => $this->genealogy->children($me->id)->map(fn (Member $m) => MemberPresenter::node($m))->all(),
            'list' => [
                'level' => $level,
                'needsHelp' => $needsHelp,
                'q' => $filters['q'] ?? '',
                'items' => collect($list->items())->map(fn (Member $m) => MemberPresenter::node($m))->all(),
                'page' => $list->currentPage(),
                'lastPage' => $list->lastPage(),
                'total' => $list->total(),
            ],
        ]);
    }

    /** Children of a downline member, for expanding the tree (max 5 levels below me). */
    public function children(Request $request, int $member): JsonResponse
    {
        $me = $this->me($request);
        $depth = $this->genealogy->depthBetween($me->id, $member);

        abort_if($depth === null || $depth >= self::LEVELS, 404);

        return response()->json([
            'children' => $this->genealogy->children($member)->map(fn (Member $m) => array_merge(MemberPresenter::node($m), ['depth' => $depth + 1]))->all(),
        ]);
    }

    /** Details for the selected member panel. */
    public function show(Request $request, int $member): JsonResponse
    {
        $me = $this->me($request);
        $depth = $this->genealogy->depthBetween($me->id, $member);

        abort_if($depth === null || $depth === 0 || $depth > self::LEVELS, 404);

        $selected = GenealogyRepository::withCard(Member::query()->select('members.*'))->with('user:id,name')->findOrFail($member);

        return response()->json([
            'member' => array_merge(MemberPresenter::node($selected), ['depth' => $depth, 'directs' => Member::query()->where('sponsor_id', $member)->count()]),
            'teamSize' => $this->genealogy->downlineSize($member),
            // Sprint 28b · sponsor chain from you down to this member, to open and highlight it in the tree.
            'path' => $this->genealogy->uplines($member, $depth)->load('user:id,name')->sortByDesc('depth')->values()
                ->map(fn (Member $m): array => ['id' => $m->id, 'name' => $m->user->name])->all(),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $me = $this->me($request);
        $q = (string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']])['q'];

        return response()->json([
            'results' => $this->genealogy->search($me->id, $q, self::LEVELS)->map(fn (Member $m) => MemberPresenter::node($m))->all(),
        ]);
    }

    private function me(Request $request): Member
    {
        return $request->user()->member ?? abort(403);
    }
}
