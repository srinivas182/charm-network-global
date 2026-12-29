<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use App\Domain\Members\Member;
use App\Jobs\EvaluateBadges;
use Illuminate\Http\UploadedFile;

/** What a member does in the builder: start from a design, save drafts, add a photo, publish instantly (24a). */
final class SiteEditor
{
    public function __construct(private readonly ClaimChecker $checker, private readonly SitePhoto $photos, private readonly MemberSiteSettings $settings, private readonly SiteMessages $messages) {}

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
     * Sprint 24a · Publishes the draft straight away. Wording the claim checker flags blocks the
     * publish (the attempt is kept for A19's "Blocked at publish" list) and the member is told what
     * to change. A site staff took offline, or a first site while CNG has first-site review on,
     * goes to staff review instead. Sprint 29b: so does any text the member wrote themselves instead
     * of choosing an approved message.
     *
     * @return 'published'|'in_review'|'blocked'
     */
    public function publish(MemberSite $site): string
    {
        $flags = $this->checker->check(SiteContent::texts($site->draft));

        if ($flags !== []) {
            $site->forceFill(['flags' => $flags, 'blocked_at' => now(), 'blocked_flags' => $flags])->save();

            return 'blocked';
        }

        $custom = $this->messages->custom($site, self::firstName($site));

        if ($custom !== [] || $site->held_by_staff || (! $site->approved_once && $this->settings->reviewFirstSite())) {
            $site->forceFill(['flags' => [], 'status' => MemberSite::IN_REVIEW, 'submitted_at' => now(), 'review_note' => null, 'custom_texts' => $custom === [] ? null : $custom])->save();

            return 'in_review';
        }

        $site->forceFill(['live' => $site->draft, 'live_photo' => $site->draft_photo, 'flags' => [], 'status' => MemberSite::PUBLISHED, 'custom_texts' => null,
            'published_at' => now(), 'submitted_at' => null, 'review_note' => null, 'blocked_at' => null, 'blocked_flags' => null])->save();
        EvaluateBadges::dispatch($site->member_id)->afterCommit();

        return 'published';
    }

    /** The member's first name, as approved messages use it ({first_name}). */
    public static function firstName(MemberSite $site): string
    {
        $name = trim((string) $site->member()->with('user:id,name')->first()?->user->name);

        return explode(' ', $name)[0] ?: $name;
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
