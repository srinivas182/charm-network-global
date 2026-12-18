<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Sites\ClaimChecker;
use App\Domain\Sites\MemberSite;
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

/** A19 · Member websites: the review queue and live sites. */
final class SiteReviewController
{
    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), ['in_review', 'published', 'changes_requested', 'unpublished', 'all'], true) ? (string) $request->query('status') : 'in_review';
        $sites = MemberSite::query()->with('member.user:id,name')->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByRaw('submitted_at IS NULL')->orderBy('submitted_at')->latest('updated_at')->paginate(25)->withQueryString();

        return Inertia::render('admin/sites', [
            'status' => $status,
            'counts' => MemberSite::query()->groupBy('status')->pluck(DB::raw('COUNT(*)'), 'status')->map(fn ($n): int => (int) $n)->all()
                + ['all' => MemberSite::query()->count()],
            'sites' => $sites->through(fn (MemberSite $s): array => [
                'id' => $s->id, 'memberId' => $s->member_id, 'name' => $s->member->user->name, 'status' => $s->status, 'flags' => count($s->flags ?? []),
                'firstTime' => ! $s->approved_once, 'submittedAt' => $s->submitted_at?->toIso8601String(), 'publishedAt' => $s->published_at?->toIso8601String(),
                'reviewedAt' => $s->reviewed_at?->toIso8601String(), 'savedAt' => $s->updated_at?->toIso8601String(), 'reviewNote' => $s->review_note,
                // Live sites open at the member's link; any other site opens a staff-only preview of what the member
                // made (test observation: the link showed the company page because the site is not live).
                'link' => $s->isLive() ? url('/'.$s->member->linkSlug()) : route('admin.sites.preview', $s),
                'live' => $s->isLive(),
            ]),
        ]);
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

        $from = in_array($request->input('from'), ['in_review', 'published', 'changes_requested', 'unpublished', 'all'], true) ? (string) $request->input('from') : null;

        return redirect()->route('admin.sites', $from === null ? [] : ['status' => $from])->with('status', match ($data['action']) {
            'approve' => 'Approved. The website is live and the member has been told.',
            'changes' => 'Sent back to the member with your note.',
            default => 'Unpublished. The member\'s link shows the company page again.',
        });
    }
}
