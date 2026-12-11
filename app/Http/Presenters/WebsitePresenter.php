<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Domain\Website\BlogPost;
use App\Domain\Website\Content;
use App\Domain\Website\SitePage;
use Illuminate\Support\Facades\App;

/** Props shared by every page of the corporate website: menus, sponsor, prices and the page itself. */
final class WebsitePresenter
{
    public function __construct(private readonly CompPlanRepository $plans) {}

    /**
     * @param  array<string, mixed>  $content  draft or published, both languages
     * @return array<string, mixed>
     */
    public function page(SitePage $page, array $content, Member $sponsor, bool $viaLink, bool $preview = false): array
    {
        $version = Content::forLocale($content, App::getLocale());

        return $this->chrome($sponsor, $viaLink) + [
            'page' => [
                'slug' => $page->slug,
                'kind' => $page->kind,
                'title' => (string) ($version['title'] ?? ''),
                'blocks' => $version['blocks'] ?? [],
                'updated' => $page->published_at?->toDateString(),
            ],
            'preview' => $preview,
        ];
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, string>
     */
    public function meta(SitePage $page, array $content, string $url): array
    {
        $version = Content::forLocale($content, App::getLocale());
        $title = (string) (($version['seo_title'] ?? '') ?: ($page->kind === 'home' ? 'Charm Network Global' : ($version['title'] ?? '').' · Charm Network Global'));

        return [
            'title' => $title,
            'description' => (string) ($version['seo_description'] ?? ''),
            'image' => $this->firstImage($version['blocks'] ?? []) ?? asset('brand/og-default.jpg'),
            'url' => $url,
            'lang' => App::getLocale(),
        ];
    }

    /** @return array<string, mixed> */
    public function chrome(Member $sponsor, bool $viaLink): array
    {
        $sponsor->loadMissing('user:id,name');
        $pages = SitePage::query()->whereNotNull('published')->where('kind', '!=', 'home')->orderBy('nav_order')->get(['slug', 'kind', 'nav', 'published']);
        $item = fn (SitePage $p): array => ['label' => (string) (Content::forLocale($p->published ?? [], App::getLocale())['title'] ?? $p->slug), 'url' => '/'.$p->slug];

        return [
            'menus' => [
                'header' => $pages->where('nav', 'header')->map($item)->values()->all(),
                'footer' => $pages->where('nav', 'footer')->where('kind', '!=', 'legal')->map($item)->values()->all(),
                'legal' => $pages->where('kind', 'legal')->map($item)->values()->all(),
                'blog' => BlogPost::query()->whereNotNull('published')->exists(),
            ],
            'sponsor' => [
                'id' => $sponsor->id,
                'name' => $sponsor->user->name,
                'isRoot' => $sponsor->isRoot(),
                'viaLink' => $viaLink,
            ],
            'shopUrl' => rtrim((string) config('cng.shop_url'), '/').'/?ref='.$sponsor->linkSlug(),
            'prices' => $this->plans->current()->publicPrices(),
        ];
    }

    /** @param mixed $blocks */
    private function firstImage($blocks): ?string
    {
        foreach (is_array($blocks) ? $blocks : [] as $block) {
            $image = is_array($block) ? ($block['data']['image'] ?? null) : null;
            if (is_string($image) && $image !== '') {
                return url($image);
            }
        }

        return null;
    }
}
