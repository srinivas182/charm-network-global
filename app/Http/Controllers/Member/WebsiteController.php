<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Academy\Academy;
use App\Domain\Academy\Course;
use App\Domain\Growth\LinkVisits;
use App\Domain\Sites\ClaimChecker;
use App\Domain\Sites\MemberSite;
use App\Domain\Sites\MemberSiteSettings;
use App\Domain\Sites\SiteBanners;
use App\Domain\Sites\SiteContent;
use App\Domain\Sites\SiteEditor;
use App\Domain\Sites\SiteLeads;
use App\Domain\Sites\SiteLibrary;
use App\Domain\Sites\SiteMessages;
use App\Http\Presenters\SitePresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** D17 · My website: the builder, questions from visitors, and results. */
final class WebsiteController
{
    use CurrentMember;

    public function __construct(private readonly SiteEditor $editor, private readonly SitePresenter $presenter) {}

    public function show(Request $request, LinkVisits $visits): Response
    {
        $member = $this->member($request);
        $site = $this->editor->for($member);
        $tab = in_array($request->query('tab'), ['builder', 'questions', 'results'], true) ? (string) $request->query('tab') : 'builder';

        return Inertia::render('website', [
            'tab' => $tab,
            'link' => url('/'.$member->linkSlug()),
            'canPublish' => $member->canSponsor(),
            'academyGate' => ($gate = app(Academy::class)->websiteGate($member)) === null ? null : ['slug' => $gate->slug, 'title' => Course::pick($gate->title, app()->getLocale())],
            'site' => $site === null ? null : $this->siteProps($site),
            'preview' => $site === null ? null : $this->presenter->props($member, $site->draft, $this->photoUrl($member->id, $site->draft_photo), 'preview'),
            'library' => ['templates' => SiteLibrary::TEMPLATES, 'accents' => SiteLibrary::ACCENTS, 'fonts' => SiteLibrary::FONTS,
                'faq' => array_map(fn (array $f): string => __($f['q']), SiteLibrary::FAQ), 'ctas' => SiteLibrary::CTAS, 'layouts' => SiteLibrary::LAYOUTS,
                'banners' => array_values(app(SiteBanners::class)->showing($site === null ? app()->getLocale() : (string) ($site->draft['language'] ?? 'en'))),
                // Sprint 29b · approved wording to choose from, in the site's language, with the member's first name.
                'messages' => app(SiteMessages::class)->forMember($site === null ? app()->getLocale() : (string) ($site->draft['language'] ?? 'en'), $site === null ? '' : SiteEditor::firstName($site))],
            'questions' => $tab === 'questions' ? DB::table('site_leads')->where('member_id', $member->id)->latest('id')->limit(100)
                ->get(['id', 'name', 'email', 'phone', 'message', 'consent_email', 'consent_sms', 'status', 'created_at'])
                ->map(fn ($l): array => (array) $l + ['at' => CarbonImmutable::parse((string) $l->created_at, 'UTC')->toIso8601String()])->all() : [],
            'newQuestions' => DB::table('site_leads')->where('member_id', $member->id)->where('status', 'new')->count(),
            'results' => $tab === 'results' ? $visits->totals($member->id) + [
                'questions' => DB::table('site_leads')->where('member_id', $member->id)->where('created_at', '>=', now()->subDays(30))->count(),
                'weekly' => $visits->weekly($member->id),
            ] : null,
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $data = $request->validate(['template' => ['required', Rule::in(SiteLibrary::TEMPLATES)], 'language' => ['required', Rule::in(SiteLibrary::LANGUAGES)]]);
        $this->editor->start($this->member($request), (string) $data['template'], (string) $data['language']);

        return redirect()->route('member.website');
    }

    /** Autosave from the builder. Returns the cleaned draft and any wording that needs a closer look. */
    public function save(Request $request): JsonResponse
    {
        $site = $this->site($request);
        $request->validate(['draft' => ['required', 'array']]);

        try {
            $site = $this->editor->save($site, (array) $request->input('draft'));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['site' => $this->siteProps($site)]);
    }

    public function photo(Request $request): RedirectResponse
    {
        $site = $this->site($request);
        $request->validate(['photo' => ['required', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp']]);

        try {
            $this->editor->setPhoto($site, $request->file('photo'));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['photo' => __($e->getMessage())]);
        }

        return back()->with('status', __('Photo added. It will be checked before it goes live.'));
    }

    public function removePhoto(Request $request): RedirectResponse
    {
        $this->editor->removePhoto($this->site($request));

        return back();
    }

    public function publish(Request $request): RedirectResponse
    {
        $member = $this->member($request);
        abort_unless($member->canSponsor(), 403);
        $gate = app(Academy::class)->websiteGate($member);
        if ($gate !== null) {
            throw ValidationException::withMessages(['publish' => __('Finish the “:course” course in the Academy before publishing your website.', ['course' => Course::pick($gate->title, app()->getLocale())])]);
        }
        $site = $this->site($request);
        $result = $this->editor->publish($site);

        if ($result === 'blocked') {
            throw ValidationException::withMessages(['publish' => implode(' ', array_merge(
                [__('Not published yet. Change this wording, then publish again.')],
                ClaimChecker::explain($site->flags ?? []),
            ))]);
        }

        return back()->with('status', $result === 'published'
            ? __('Published! Your changes are live.')
            : __('Sent for a quick review. You will get a message when it is live, usually within one business day.'));
    }

    /** The member takes their own live website offline; publishing again puts it back (no new review needed). */
    public function offline(Request $request): RedirectResponse
    {
        $this->editor->takeOffline($this->site($request));

        return back()->with('status', __('Your website is offline. Your link shows the Charm Network Global page until you publish again.'));
    }

    public function question(Request $request, int $lead, SiteLeads $leads): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['new', 'contacted', 'closed'])]]);
        $leads->setStatus($this->member($request), $lead, (string) $data['status']);

        return back();
    }

    /** The draft as visitors will see it, full screen. */
    public function preview(Request $request): Response
    {
        $member = $this->member($request);
        $site = $this->site($request);

        return Inertia::render('member-site', $this->presenter->props($member, $site->draft, $this->photoUrl($member->id, $site->draft_photo), 'preview'));
    }

    /** @return array<string, mixed> */
    private function siteProps(MemberSite $site): array
    {
        return [
            'status' => $site->status, 'draft' => SiteContent::complete($site->draft), 'photo' => $this->photoUrl($site->member_id, $site->draft_photo),
            'flags' => array_map(fn (array $f): array => $f + ['label' => __(ClaimChecker::LABELS[$f['category']] ?? $f['category']), 'explain' => ClaimChecker::explain([$f])[0] ?? ''], $site->flags ?? []),
            'reviewFirst' => ! $site->approved_once && app(MemberSiteSettings::class)->reviewFirstSite(),
            'heldByStaff' => $site->held_by_staff,
            'isLive' => $site->isLive(), 'hasChanges' => $site->hasUnpublishedChanges(), 'approvedOnce' => $site->approved_once,
            'customTexts' => array_keys(is_array($site->custom_texts) ? $site->custom_texts : []),
            'reviewNote' => $site->review_note, 'publishedAt' => $site->published_at?->toIso8601String(), 'savedAt' => $site->updated_at?->toIso8601String(),
        ];
    }

    private function photoUrl(int $memberId, ?string $path): ?string
    {
        return $path === null ? null : route('site.photo', [$memberId, basename($path)]);
    }

    private function site(Request $request): MemberSite
    {
        $site = $this->editor->for($this->member($request));
        abort_if($site === null, 404);

        return $site;
    }
}
