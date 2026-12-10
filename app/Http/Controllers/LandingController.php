<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Growth\LinkVisits;
use App\Domain\Members\Member;
use App\Domain\Members\SponsorResolver;
use App\Domain\Sites\MemberSite;
use App\Http\Presenters\SitePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D0 · Public landing page and personal sponsor links
 * (charmnetworkglobal.com/3417 or /jane). The first link a visitor opens is
 * remembered for 30 days (first click wins); without one, visitors join under root 3333.
 */
final class LandingController
{
    public const COOKIE = 'cng_sponsor';

    public function __construct(private readonly SponsorResolver $sponsors, private readonly CompPlanRepository $plans) {}

    public function home(Request $request): Response
    {
        return $this->render($this->sponsorFromCookie($request) ?? $this->sponsors->root(), hasLink: $this->sponsorFromCookie($request) !== null);
    }

    public function sponsor(Request $request, string $ref): Response|RedirectResponse
    {
        $sponsor = $this->sponsors->find($ref);

        if ($sponsor === null) {
            return redirect()->route('home');
        }

        $remembered = $this->sponsorFromCookie($request);

        if ($remembered === null || $remembered->id !== $sponsor->id) {
            app(LinkVisits::class)->record($sponsor->id); // a new visitor for this link
        }

        if ($remembered === null) {
            Cookie::queue(Cookie::make(self::COOKIE, (string) $sponsor->id, 60 * 24 * (int) config('cng.sponsor_cookie_days'), httpOnly: true, sameSite: 'lax'));
            $remembered = $sponsor;
        }

        return $this->render($remembered, hasLink: true);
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

        return Inertia::render('welcome', [
            'sponsor' => [
                'id' => $sponsor->id,
                'name' => $sponsor->user->name,
                'isRoot' => $sponsor->isRoot(),
                'viaLink' => $hasLink,
            ],
            'shopUrl' => rtrim((string) config('cng.shop_url'), '/').'/?ref='.$sponsor->linkSlug(),
            'prices' => $this->plans->current()->publicPrices(),
        ]);
    }
}
