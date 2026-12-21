<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use App\Jobs\EvaluateBadges;
use App\Models\User;
use App\Notifications\SiteReviewed;
use App\Support\Audit\AuditLogger;
use InvalidArgumentException;

/** Staff decisions on member websites. Every one has a reason and is audited; the member is told. */
final class SiteReviews
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function approve(MemberSite $site, string $reason, User $actor): void
    {
        if ($site->status !== MemberSite::IN_REVIEW) {
            throw new InvalidArgumentException('Only websites waiting for review can be approved.');
        }

        $site->forceFill(['live' => $site->draft, 'live_photo' => $site->draft_photo, 'status' => MemberSite::PUBLISHED, 'approved_once' => true, 'held_by_staff' => false,
            'published_at' => now(), 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $reason, 'submitted_at' => null])->save();
        $this->audit->record('site.approved', $site, $reason, ['member_id' => $site->member_id, 'flags' => count($site->flags ?? [])], $actor);
        $site->member->user->notify(new SiteReviewed(true, $reason));
        EvaluateBadges::dispatch($site->member_id)->afterCommit();
    }

    public function requestChanges(MemberSite $site, string $reason, User $actor): void
    {
        if ($site->status !== MemberSite::IN_REVIEW) {
            throw new InvalidArgumentException('Only websites waiting for review can be sent back.');
        }

        $site->forceFill(['status' => MemberSite::CHANGES_REQUESTED, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $reason, 'submitted_at' => null])->save();
        $this->audit->record('site.changes_requested', $site, $reason, ['member_id' => $site->member_id], $actor);
        $site->member->user->notify(new SiteReviewed(false, $reason));
    }

    /** Takes a live website down; the member's link shows the company page, and the next publish is reviewed. */
    public function unpublish(MemberSite $site, string $reason, User $actor): void
    {
        $site->forceFill(['status' => MemberSite::UNPUBLISHED, 'held_by_staff' => true, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $reason])->save();
        $this->audit->record('site.unpublished', $site, $reason, ['member_id' => $site->member_id], $actor);
        $site->member->user->notify(new SiteReviewed(false, $reason, unpublished: true));
    }
}
