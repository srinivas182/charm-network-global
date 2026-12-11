<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Members\SponsorResolver;
use App\Domain\Website\BlogPost;
use App\Domain\Website\Content;
use App\Domain\Website\RichText;
use App\Domain\Website\SitePage;
use App\Http\Presenters\WebsitePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\App;
use Inertia\Inertia;
use Inertia\Response;

/** Public blog (/blog, /blog/{slug}), RSS feed and the sitemap of the corporate website. */
final class BlogController
{
    public function __construct(private readonly WebsitePresenter $website, private readonly SponsorResolver $sponsors) {}

    public function index(Request $request): Response
    {
        $category = is_string($request->query('category')) ? mb_substr($request->query('category'), 0, 60) : null;
        $posts = BlogPost::query()->whereNotNull('published')->where('published_at', '<=', now())
            ->when($category, fn ($q) => $q->where('category', $category))
            ->orderByDesc('published_at')->paginate(12)->withQueryString();

        return Inertia::render('site/blog', $this->chrome($request) + [
            'posts' => $posts->through(fn (BlogPost $p): array => $this->card($p)),
            'categories' => BlogPost::query()->whereNotNull('published')->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all(),
            'category' => $category,
        ])->withViewData(['meta' => ['title' => 'Blog · Charm Network Global', 'description' => 'News, ideas and stories from Charm Network Global.', 'image' => asset('brand/og-default.jpg'), 'url' => url('/blog'), 'lang' => App::getLocale()]]);
    }

    public function show(Request $request, string $slug): Response
    {
        $post = BlogPost::query()->where('slug', $slug)->whereNotNull('published')->where('published_at', '<=', now())->firstOrFail();
        /** @var array<string, mixed> $content */
        $content = $post->published;
        $version = Content::forLocale($content, App::getLocale());

        return Inertia::render('site/post', $this->chrome($request) + [
            'post' => $this->card($post) + ['body' => (string) ($version['body'] ?? '')],
            'more' => BlogPost::query()->whereNotNull('published')->where('published_at', '<=', now())->whereKeyNot($post->id)
                ->orderByDesc('published_at')->limit(3)->get()->map(fn (BlogPost $p): array => $this->card($p))->all(),
        ])->withViewData(['meta' => [
            'title' => ((string) ($version['seo_title'] ?? '') ?: (string) $version['title']).' · Charm Network Global',
            'description' => (string) ($version['seo_description'] ?? '') ?: (string) ($version['excerpt'] ?? ''),
            'image' => $post->cover !== null ? url($post->cover) : asset('brand/og-default.jpg'),
            'url' => url('/blog/'.$post->slug),
            'lang' => App::getLocale(),
        ]]);
    }

    public function feed(): HttpResponse
    {
        $posts = BlogPost::query()->whereNotNull('published')->where('published_at', '<=', now())->orderByDesc('published_at')->limit(30)->get();
        $esc = fn (string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $items = $posts->map(function (BlogPost $p) use ($esc): string {
            $v = Content::forLocale($p->published ?? [], 'en');
            $link = url('/blog/'.$p->slug);

            return '<item><title>'.$esc((string) $v['title']).'</title><link>'.$esc($link).'</link><guid isPermaLink="true">'.$esc($link).'</guid>'
                .'<pubDate>'.$p->published_at?->toRssString().'</pubDate><description>'.$esc((string) ($v['excerpt'] ?? '') ?: mb_substr(RichText::plain((string) ($v['body'] ?? '')), 0, 300)).'</description></item>';
        })->implode('');

        $xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Charm Network Global</title><link>'.$esc(url('/blog')).'</link>'
            .'<description>News, ideas and stories from Charm Network Global.</description>'.$items.'</channel></rss>';

        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }

    public function sitemap(): HttpResponse
    {
        $urls = SitePage::query()->whereNotNull('published')->get()->map(fn (SitePage $p): array => [$p->url(), $p->published_at])
            ->concat(BlogPost::query()->whereNotNull('published')->where('published_at', '<=', now())->get()->map(fn (BlogPost $p): array => [url('/blog/'.$p->slug), $p->updated_at]))
            ->push([url('/blog'), null])->push([url('/join'), null])->push([url('/income-disclosure'), null]);

        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .$urls->map(fn (array $u): string => '<url><loc>'.htmlspecialchars((string) $u[0], ENT_XML1).'</loc>'.($u[1] !== null ? '<lastmod>'.$u[1]->toDateString().'</lastmod>' : '').'</url>')->implode('')
            .'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function chrome(Request $request): array
    {
        $remembered = $this->sponsors->find(LandingController::rememberedSponsorId($request));

        return $this->website->chrome($remembered ?? $this->sponsors->root(), $remembered !== null);
    }

    /** @return array<string, mixed> */
    private function card(BlogPost $post): array
    {
        $v = Content::forLocale($post->published ?? [], App::getLocale());

        return [
            'slug' => $post->slug,
            'title' => (string) ($v['title'] ?? ''),
            'excerpt' => (string) ($v['excerpt'] ?? '') ?: mb_substr(RichText::plain((string) ($v['body'] ?? '')), 0, 220),
            'category' => $post->category,
            'author' => $post->author_name,
            'cover' => $post->cover,
            'date' => $post->published_at?->toDateString(),
            'minutes' => max(1, (int) ceil(str_word_count(RichText::plain((string) ($v['body'] ?? ''))) / 220)),
        ];
    }
}
