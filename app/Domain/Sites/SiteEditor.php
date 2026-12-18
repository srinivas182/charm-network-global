<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use App\Domain\Members\Member;
use App\Jobs\EvaluateBadges;
use Illuminate\Http\UploadedFile;

/** What a member does in the builder: start from a design, save drafts, add a photo, publish. */
final class SiteEditor
{
    public function __construct(private readonly ClaimChecker $checker, private readonly SitePhoto $photos) {}

    public function for(Member $member): ?MemberSite
    {
        return MemberSite::query()->where('member_id', $member->id)->first();
    }

    public function start(Member $member, string $template, string $language): MemberSite
    {
        $member->loadMissing('user:id,name');
        $first = explode(' ', trim($member->user->name))[0] ?: $member->user->name;
        $draft = SiteContent::normalise(SiteLibrary::starter($template, $first, $language));

        return MemberSite::query()->updateOrCreate(['member_id' => $member->id], [
            'draft' => $draft, 'flags' => $this->checker->check(SiteContent::texts($draft)),
            'status' => MemberSite::query()->where('member_id', $member->id)->value('status') ?? MemberSite::DRAFT,
        ]);
    }

    /** @param  array<mixed>  $input */
    public function save(MemberSite $site, array $input): MemberSite
    {
        $draft = SiteContent::normalise($input);
        $site->forceFill(['draft' => $draft, 'flags' => $this->checker->check(SiteContent::texts($draft))]);
        if ($site->status === MemberSite::CHANGES_REQUESTED || $site->status === MemberSite::IN_REVIEW) {
            $site->status = $site->live === null ? MemberSite::DRAFT : MemberSite::PUBLISHED; // editing takes it out of the queue
            $site->submitted_at = null;
        }
        $site->save();

        return $site;
    }

    public function setPhoto(MemberSite $site, UploadedFile $file): void
    {
        $site->forceFill(['draft_photo' => $this->photos->store($site->member_id, $file)])->save();
    }

    public function removePhoto(MemberSite $site): void
    {
        $site->forceFill(['draft_photo' => null])->save();
    }

    /**
     * Publishes the draft, or sends it to staff review when it is the first site, has a new photo,
     * or the claim checker found something.
     *
     * @return 'published'|'in_review'
     */
    public function publish(MemberSite $site): string
    {
        $needsReview = ! $site->approved_once || ! empty($site->flags) || ($site->draft_photo !== null && $site->draft_photo !== $site->live_photo);

        if ($needsReview) {
            $site->forceFill(['status' => MemberSite::IN_REVIEW, 'submitted_at' => now(), 'review_note' => null])->save();

            return 'in_review';
        }

        $site->forceFill(['live' => $site->draft, 'live_photo' => $site->draft_photo, 'status' => MemberSite::PUBLISHED, 'published_at' => now(), 'submitted_at' => null])->save();
        EvaluateBadges::dispatch($site->member_id)->afterCommit();

        return 'published';
    }

    /** The member's own choice: the link shows the company page. Approval is kept, so publishing again goes straight live. */
    public function takeOffline(MemberSite $site): void
    {
        if (! $site->isLive()) {
            return;
        }
        $site->forceFill(['status' => MemberSite::UNPUBLISHED, 'review_note' => __('Taken offline by the member.'), 'reviewed_at' => now()])->save();
    }
}
