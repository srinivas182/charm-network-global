<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Growth\LinkVisits;
use App\Domain\Members\Member;
use App\Domain\Members\SponsorResolver;
use App\Domain\Sites\MemberSite;
use App\Domain\Website\SitePage;
use App\Http\Presenters\SitePresenter;
use App\Http\Presenters\WebsitePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D0 · Public landing page and personal sponsor links
 * (charmnetworkglobal.com/3417 or /jane). The latest link a visitor opens is
 * remembered for 30 days (last click wins, confirmed by CNG 15 Dec 2026, Sprint 25a);
 * without one, visitors join under root 3333.
 */
final class LandingController
{
    public const COOKIE = 'cng_sponsor';

    public function __construct(private readonly SponsorResolver $sponsors, private readonly WebsitePresenter $website) {}

    public function home(Request $request): Response
    {
        return $this->render($this->sponsorFromCookie($request) ?? $this->sponsors->root(), hasLink: $this->sponsorFromCookie($request) !== null);
    }

    public function sponsor(Request $request, string $ref): Response|RedirectResponse
    {
        // A page of the corporate website (A26) wins over a member link with the same name.
        $page = SitePage::query()->where('slug', $ref)->whereNotNull('published')->where('kind', '!=', 'home')->first();
        if ($page !== null) {
            return $this->website($request, $page);
        }

        $sponsor = $this->sponsors->find($ref);

        if ($sponsor === null) {
            return redirect()->route('home');
        }

        $remembered = $this->sponsorFromCookie($request);

        if ($remembered === null || $remembered->id !== $sponsor->id) {
            app(LinkVisits::class)->record($sponsor->id); // a new visitor for this link
        }

        // Someone signed in (staff checking A19, a member looking at a site) is not a prospect: show the
        // website of the link they opened (test observation) and remember nothing.
        if ($request->user() !== null) {
            return $this->render($sponsor, hasLink: true);
        }

        // Last click wins: the link just opened replaces any earlier one and starts a fresh 30 days.
        if ($remembered?->id !== $sponsor->id) {
            Cookie::queue(Cookie::make(self::COOKIE, (string) $sponsor->id, 60 * 24 * (int) config('cng.sponsor_cookie_days'), httpOnly: true, sameSite: 'lax'));
        }

        return $this->render($sponsor, hasLink: true);
    }

    public static function rememberedSponsorId(Request $request): ?string
    {
        $value = $request->cookie(self::COOKIE);

        return is_string($value) && ctype_digit($value) ? $value : null;
    }

    private function sponsorFromCookie(Request $request): ?Member
    {
        return $this->sponsors->find(self::rememberedSponsorId($request));
    }

    private function render(Member $sponsor, bool $hasLink): Response
    {
        $sponsor->loadMissing('user:id,name');

        // A member's own published website, when they have one (Sprint 16).
        $site = $sponsor->isRoot() || ! $sponsor->canSponsor() ? null : MemberSite::query()->where('member_id', $sponsor->id)->first();
        if ($site !== null && $site->isLive() && $site->live !== null) {
            $photo = $site->live_photo === null ? null : route('site.photo', [$sponsor, basename($site->live_photo)]);

            return Inertia::render('member-site', app(SitePresenter::class)->props($sponsor, $site->live, $photo))
                ->withViewData(['meta' => [
                    'title' => $sponsor->user->name.' · Charm Network Global',
                    'description' => (string) ($site->live['description'] ?? ''),
                    'image' => $photo ?? asset('brand/og-default.jpg'),
                    'url' => url('/'.$sponsor->linkSlug()),
                    'lang' => (string) ($site->live['language'] ?? 'en'),
                ]]);
        }

        $home = SitePage::query()->where('kind', 'home')->first();
        abort_if($home === null || $home->published === null, 404);

        return Inertia::render('site/page', $this->website->page($home, $home->published, $sponsor, $hasLink))
            ->withViewData(['meta' => $this->website->meta($home, $home->published, url('/'))]);
    }

    private function website(Request $request, SitePage $page): Response
    {
        $sponsor = $this->sponsorFromCookie($request) ?? $this->sponsors->root();
        $content = $page->published ?? [];

        return Inertia::render('site/page', $this->website->page($page, $content, $sponsor, $this->sponsorFromCookie($request) !== null))
            ->withViewData(['meta' => $this->website->meta($page, $content, $page->url())]);
    }
}
