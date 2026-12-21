<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Sites\ClaimChecker;
use App\Domain\Sites\MemberSite;
use App\Domain\Sites\MemberSiteSettings;
use App\Domain\Sites\SiteReviews;
use App\Http\Presenters\SitePresenter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A19 · Member websites: what went live, what the checker blocked, the (now small) review queue, and take-offline. */
final class SiteReviewController
{
    /** Tabs: since Sprint 24a members publish instantly, so A19 opens on what went live recently. */
    private const TABS = ['recent', 'blocked', 'in_review', 'published', 'changes_requested', 'unpublished', 'all'];

    public function index(Request $request, MemberSiteSettings $settings): Response
    {
        $status = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : 'recent';
        $recentSince = now()->subDays(7);
        $blockedSince = now()->subDays(30);
        $query = MemberSite::query()->with('member.user:id,name');
        $query = match ($status) {
            'recent' => $query->where('status', MemberSite::PUBLISHED)->where('published_at', '>=', $recentSince)->latest('published_at'),
            'blocked' => $query->where('blocked_at', '>=', $blockedSince)->latest('blocked_at'),
            'all' => $query->latest('updated_at'),
            default => $query->where('status', $status)->orderByRaw('submitted_at IS NULL')->orderBy('submitted_at')->latest('updated_at'),
        };
        $sites = $query->paginate(25)->withQueryString();

        return Inertia::render('admin/sites', [
            'status' => $status,
            'reviewFirstSite' => $settings->reviewFirstSite(),
            'counts' => MemberSite::query()->groupBy('status')->pluck(DB::raw('COUNT(*)'), 'status')->map(fn ($n): int => (int) $n)->all()
                + [
                    'all' => MemberSite::query()->count(),
                    'recent' => MemberSite::query()->where('status', MemberSite::PUBLISHED)->where('published_at', '>=', $recentSince)->count(),
                    'blocked' => MemberSite::query()->where('blocked_at', '>=', $blockedSince)->count(),
                ],
            'sites' => $sites->through(fn (MemberSite $s): array => [
                'id' => $s->id, 'memberId' => $s->member_id, 'name' => $s->member->user->name, 'status' => $s->status, 'flags' => count($s->flags ?? []),
                'firstTime' => ! $s->approved_once, 'submittedAt' => $s->submitted_at?->toIso8601String(), 'publishedAt' => $s->published_at?->toIso8601String(),
                'reviewedAt' => $s->reviewed_at?->toIso8601String(), 'savedAt' => $s->updated_at?->toIso8601String(), 'reviewNote' => $s->review_note,
                'blockedAt' => $s->blocked_at?->toIso8601String(),
                'blocked' => array_map(fn (array $f): string => '“'.$f['phrase'].'” · '.(ClaimChecker::LABELS[$f['category']] ?? $f['category']), $s->blocked_flags ?? []),
                // Live sites open at the member's link; any other site opens a staff-only preview of what the member
                // made (test observation: the link showed the company page because the site is not live).
                'link' => $s->isLive() ? url('/'.$s->member->linkSlug()) : route('admin.sites.preview', $s),
                'live' => $s->isLive(),
            ]),
        ]);
    }

    /** 24a · "Review a member's first website before it goes live" (default off). */
    public function settings(Request $request, MemberSiteSettings $settings): RedirectResponse
    {
        $data = $request->validate(['review_first_site' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:5', 'max:300']]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $settings->setReviewFirstSite((bool) $data['review_first_site'], (string) $data['reason'], $user);

        return back()->with('status', $data['review_first_site'] ? 'First websites now wait for review.' : 'Members now publish straight away.');
    }

    public function show(MemberSite $site, SitePresenter $presenter): Response
    {
        $site->load('member.user:id,name', 'reviewer:id,name');
        $photo = fn (?string $p): ?string => $p === null ? null : route('site.photo', [$site->member_id, basename($p)]);

        return Inertia::render('admin/site-review', [
            'site' => ['id' => $site->id, 'memberId' => $site->member_id, 'name' => $site->member->user->name, 'status' => $site->status,
                'firstTime' => ! $site->approved_once, 'newPhoto' => $site->draft_photo !== null && $site->draft_photo !== $site->live_photo,
                'flags' => array_map(fn (array $f): array => $f + ['label' => ClaimChecker::LABELS[$f['category']] ?? $f['category']], $site->flags ?? []),
                'reviewNote' => $site->review_note, 'reviewer' => $site->reviewer?->name, 'link' => url('/'.$site->member->linkSlug())],
            'draft' => $presenter->props($site->member, $site->draft, $photo($site->draft_photo), 'review'),
            'hasLive' => $site->live !== null,
        ]);
    }

    /** Staff-only preview of a member's website as they last saved it, live or not. */
    public function preview(MemberSite $site, SitePresenter $presenter): Response
    {
        $site->load('member.user:id,name');
        $photo = $site->draft_photo === null ? null : route('site.photo', [$site->member_id, basename($site->draft_photo)]);

        return Inertia::render('member-site', $presenter->props($site->member, $site->draft, $photo, 'review'));
    }

    public function decide(Request $request, MemberSite $site, SiteReviews $reviews): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['approve', 'changes', 'unpublish'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            match ($data['action']) {
                'approve' => $reviews->approve($site, (string) $data['reason'], $user),
                'changes' => $reviews->requestChanges($site, (string) $data['reason'], $user),
                default => $reviews->unpublish($site, (string) $data['reason'], $user),
            };
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        $from = in_array($request->input('from'), self::TABS, true) ? (string) $request->input('from') : null;

        return redirect()->route('admin.sites', $from === null ? [] : ['status' => $from])->with('status', match ($data['action']) {
            'approve' => 'Approved. The website is live and the member has been told.',
            'changes' => 'Sent back to the member with your note.',
            default => 'Unpublished. The member\'s link shows the company page again.',
        });
    }
}
