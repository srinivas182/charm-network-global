<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Members\SponsorResolver;
use App\Domain\Website\Blocks;
use App\Domain\Website\BlogPost;
use App\Domain\Website\MediaLibrary;
use App\Domain\Website\SiteMedia;
use App\Domain\Website\SitePage;
use App\Domain\Website\Slugs;
use App\Domain\Website\WebsiteEditor;
use App\Http\Presenters\WebsitePresenter;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A26 · Website builder: pages (drag-and-drop blocks), blog posts and the picture library. */
final class WebsiteController
{
    public function __construct(private readonly WebsiteEditor $editor, private readonly MediaLibrary $media) {}

    public function index(Request $request): Response
    {
        return Inertia::render('admin/website', [
            'tab' => in_array($request->query('tab'), ['pages', 'blog', 'media'], true) ? $request->query('tab') : 'pages',
            'pages' => SitePage::query()->orderByRaw("case kind when 'home' then 0 when 'page' then 1 else 2 end")->orderBy('nav_order')->get()
                ->map(fn (SitePage $p): array => [
                    'id' => $p->id, 'slug' => $p->slug, 'kind' => $p->kind, 'title' => $p->title(), 'url' => $p->url(),
                    'published' => $p->isPublished(), 'changes' => $p->hasUnpublishedChanges(), 'nav' => $p->nav,
                    'needsReview' => $p->needs_review, 'spanish' => is_array($p->draft['es'] ?? null), 'updated' => $p->updated_at->toIso8601String(),
                ])->all(),
            'posts' => BlogPost::query()->orderByDesc('updated_at')->get()->map(fn (BlogPost $p): array => [
                'id' => $p->id, 'slug' => $p->slug, 'title' => $p->title(), 'category' => $p->category, 'author' => $p->author_name,
                'published' => $p->isPublished(), 'changes' => $p->hasUnpublishedChanges(), 'date' => $p->published_at?->toDateString(),
                'cover' => $p->cover, 'updated' => $p->updated_at->toIso8601String(),
            ])->all(),
            'media' => $this->library(),
        ]);
    }

    // ---- pages ----------------------------------------------------------------------------

    public function storePage(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:120']]);

        $page = $this->attempt(fn (): SitePage => $this->editor->createPage($this->staff($request), $data['title']), 'title');

        return redirect()->route('admin.website.page', $page)->with('status', 'Page created. Add blocks, then publish.');
    }

    public function page(Request $request, SitePage $page): Response
    {
        return Inertia::render('admin/website-page', [
            'page' => [
                'id' => $page->id, 'slug' => $page->slug, 'kind' => $page->kind, 'url' => $page->url(),
                'draft' => $page->draft, 'published' => $page->isPublished(), 'changes' => $page->hasUnpublishedChanges(),
                'nav' => $page->nav, 'navOrder' => $page->nav_order, 'needsReview' => $page->needs_review,
                'publishedAt' => $page->published_at?->toIso8601String(), 'updated' => $page->updated_at->toIso8601String(),
            ],
            'blockTypes' => collect(Blocks::TYPES)->map(fn (array $t, string $key): array => ['type' => $key, 'label' => $t['label']])->values()->all(),
            'icons' => Blocks::ICONS,
            'media' => $this->library(),
            'claims' => $request->session()->get('website_claims', []),
            'preview' => app(WebsitePresenter::class)->chrome(app(SponsorResolver::class)->root(), false),
        ]);
    }

    public function updatePage(Request $request, SitePage $page): RedirectResponse
    {
        $data = $request->validate([
            'content' => ['required', 'array'],
            'slug' => ['nullable', 'string', 'max:60'],
            'nav' => ['nullable', 'in:none,header,footer'],
            'nav_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'reason' => ['nullable', 'string', 'max:300'],
            'publish' => ['nullable', 'boolean'],
        ]);

        $input = [
            'content' => $data['content'],
            'slug' => isset($data['slug']) ? (string) $data['slug'] : null,
            'nav' => isset($data['nav']) ? (string) $data['nav'] : null,
            'nav_order' => isset($data['nav_order']) ? (int) $data['nav_order'] : null,
        ];
        $claims = $this->attempt(fn (): array => $this->editor->savePage($this->staff($request), $page, $input, $this->reason($request)), 'content');
        if ($request->boolean('publish')) {
            $this->editor->publishPage($this->staff($request), $page->refresh(), $this->reason($request));
        }

        return back()
            ->with('status', $request->boolean('publish') ? 'Published. The page is live.' : 'Draft saved. Visitors still see the published version.')
            ->with('website_claims', $claims);
    }

    public function publishPage(Request $request, SitePage $page): RedirectResponse
    {
        $this->editor->publishPage($this->staff($request), $page, $this->reason($request));

        return back()->with('status', 'Published. The page is live.');
    }

    public function unpublishPage(Request $request, SitePage $page): RedirectResponse
    {
        $this->attempt(fn () => $this->editor->unpublishPage($this->staff($request), $page, $this->reason($request)), 'page');

        return back()->with('status', 'The page is offline. Visitors now get "page not found".');
    }

    public function discardPage(Request $request, SitePage $page): RedirectResponse
    {
        $this->attempt(fn () => $this->editor->discardPageChanges($this->staff($request), $page), 'page');

        return back()->with('status', 'Changes discarded. The draft matches the live page again.');
    }

    public function reviewedPage(Request $request, SitePage $page): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);
        $this->editor->markReviewed($this->staff($request), $page, $data['reason']);

        return back()->with('status', 'Marked as reviewed by counsel.');
    }

    public function destroyPage(Request $request, SitePage $page): RedirectResponse
    {
        $this->attempt(fn () => $this->editor->deletePage($this->staff($request), $page, $this->reason($request)), 'page');

        return redirect()->route('admin.website')->with('status', 'Page deleted.');
    }

    public function previewPage(Request $request, SitePage $page, WebsitePresenter $website, SponsorResolver $sponsors): Response
    {
        return Inertia::render('site/page', $website->page($page, $page->draft, $sponsors->root(), false, preview: true));
    }

    public function slugCheck(Request $request): JsonResponse
    {
        $slug = (string) $request->query('slug', '');
        $ignore = $request->integer('ignore') ?: null;

        return response()->json(['problem' => $request->query('kind') === 'post' ? Slugs::postProblem($slug, $ignore) : Slugs::pageProblem($slug, $ignore)]);
    }

    // ---- blog -----------------------------------------------------------------------------

    public function storePost(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:140']]);
        $post = $this->attempt(fn (): BlogPost => $this->editor->createPost($this->staff($request), $data['title']), 'title');

        return redirect()->route('admin.website.post', $post)->with('status', 'Post created. Write it, then publish.');
    }

    public function post(Request $request, BlogPost $post): Response
    {
        return Inertia::render('admin/website-post', [
            'post' => [
                'id' => $post->id, 'slug' => $post->slug, 'category' => $post->category, 'author' => $post->author_name, 'cover' => $post->cover,
                'draft' => $post->draft, 'published' => $post->isPublished(), 'changes' => $post->hasUnpublishedChanges(),
                'publishedAt' => $post->published_at?->toIso8601String(), 'url' => url('/blog/'.$post->slug),
            ],
            'categories' => BlogPost::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all(),
            'media' => $this->library(),
            'claims' => $request->session()->get('website_claims', []),
        ]);
    }

    public function updatePost(Request $request, BlogPost $post): RedirectResponse
    {
        $data = $request->validate([
            'content' => ['required', 'array'],
            'slug' => ['nullable', 'string', 'max:60'],
            'category' => ['nullable', 'string', 'max:60'],
            'author_name' => ['nullable', 'string', 'max:80'],
            'cover' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:300'],
            'publish' => ['nullable', 'boolean'],
        ]);

        $input = [
            'content' => $data['content'],
            'slug' => isset($data['slug']) ? (string) $data['slug'] : null,
            'category' => isset($data['category']) ? (string) $data['category'] : null,
            'author_name' => isset($data['author_name']) ? (string) $data['author_name'] : null,
            'cover' => isset($data['cover']) ? (string) $data['cover'] : null,
        ];
        $claims = $this->attempt(fn (): array => $this->editor->savePost($this->staff($request), $post, $input, $this->reason($request)), 'content');
        if ($request->boolean('publish')) {
            $this->editor->publishPost($this->staff($request), $post->refresh(), $this->reason($request));
        }

        return back()
            ->with('status', $request->boolean('publish') ? 'Published. The post is live.' : 'Draft saved. Visitors still see the published version.')
            ->with('website_claims', $claims);
    }

    public function unpublishPost(Request $request, BlogPost $post): RedirectResponse
    {
        $this->editor->unpublishPost($this->staff($request), $post, $this->reason($request));

        return back()->with('status', 'The post is offline.');
    }

    public function destroyPost(Request $request, BlogPost $post): RedirectResponse
    {
        $this->editor->deletePost($this->staff($request), $post, $this->reason($request));

        return redirect()->route('admin.website', ['tab' => 'blog'])->with('status', 'Post deleted.');
    }

    // ---- media ----------------------------------------------------------------------------

    public function upload(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:15360', 'mimes:jpg,jpeg,png,webp,gif'],
            'alt' => ['nullable', 'string', 'max:200'],
        ]);

        $media = $this->attempt(fn (): SiteMedia => $this->media->store($this->staff($request), $data['file'], (string) ($data['alt'] ?? '')), 'file');

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['media' => $this->mediaRow($media)]);
        }

        return back()->with('status', 'Picture added to the library.');
    }

    public function describe(Request $request, SiteMedia $media): RedirectResponse
    {
        $data = $request->validate(['alt' => ['required', 'string', 'max:200']]);
        $this->media->describe($this->staff($request), $media, $data['alt']);

        return back()->with('status', 'Description saved.');
    }

    public function destroyMedia(Request $request, SiteMedia $media): RedirectResponse
    {
        $this->attempt(fn () => $this->media->delete($this->staff($request), $media), 'media');

        return back()->with('status', 'Picture deleted.');
    }

    // ---- helpers --------------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function library(): array
    {
        return array_values(SiteMedia::query()->latest()->limit(300)->get()->map(fn (SiteMedia $m): array => $this->mediaRow($m))->all());
    }

    /** @return array<string, mixed> */
    private function mediaRow(SiteMedia $m): array
    {
        return ['id' => $m->id, 'url' => $m->url(), 'alt' => $m->alt, 'name' => $m->original_name, 'width' => $m->width, 'height' => $m->height, 'size' => $m->size];
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function reason(Request $request): ?string
    {
        $reason = $request->input('reason');

        return is_string($reason) && trim($reason) !== '' ? mb_substr(trim($reason), 0, 300) : null;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function attempt(callable $action, string $field): mixed
    {
        try {
            return $action();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
