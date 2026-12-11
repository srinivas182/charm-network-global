<?php

declare(strict_types=1);

namespace App\Domain\Website;

use App\Domain\Sites\ClaimChecker;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * A26 · Everything staff do in the website builder. Each change is audited with a reason;
 * visitors only ever see what has been published.
 */
final class WebsiteEditor
{
    public const NAV = ['none', 'header', 'footer'];

    public function __construct(
        private readonly Content $content,
        private readonly AuditLogger $audit,
        private readonly ClaimChecker $claims,
    ) {}

    // ---- pages ----------------------------------------------------------------------------

    public function createPage(User $by, string $title, ?string $slug = null): SitePage
    {
        $title = Blocks::text($title, 120);
        if ($title === '') {
            throw new InvalidArgumentException('Give the page a title.');
        }
        $slug ??= Slugs::suggest($title);
        if (($problem = Slugs::pageProblem($slug)) !== null) {
            throw new InvalidArgumentException($problem);
        }

        $page = SitePage::query()->create([
            'slug' => $slug,
            'kind' => 'page',
            'draft' => ['en' => ['title' => $title, 'seo_title' => '', 'seo_description' => '', 'blocks' => []], 'es' => null],
            'updated_by' => $by->id,
        ]);
        $this->audit->record('website.page_created', $page, 'New page in the website builder', ['slug' => $slug], $by);

        return $page;
    }

    /**
     * Save the draft and page settings. Returns income/lifestyle claim warnings to show the editor.
     *
     * @param  array{content: mixed, slug?: string|null, nav?: string|null, nav_order?: int|null}  $input
     * @return list<array{field: string, category: string, phrase: string}>
     */
    public function savePage(User $by, SitePage $page, array $input, ?string $reason = null): array
    {
        $draft = $this->content->page($input['content']);

        $slug = $page->slug;
        if ($page->kind !== 'home' && isset($input['slug']) && $input['slug'] !== $page->slug) {
            if (($problem = Slugs::pageProblem((string) $input['slug'], $page->id)) !== null) {
                throw new InvalidArgumentException($problem);
            }
            $slug = (string) $input['slug'];
        }

        $nav = in_array($input['nav'] ?? null, self::NAV, true) ? (string) $input['nav'] : $page->nav;
        $order = max(0, min(999, (int) ($input['nav_order'] ?? $page->nav_order)));

        $page->forceFill(['draft' => $draft, 'slug' => $slug, 'nav' => $page->kind === 'home' ? 'none' : $nav, 'nav_order' => $order, 'updated_by' => $by->id])->save();
        $this->audit->record('website.page_saved', $page, $reason ?: 'Edited in the website builder', ['slug' => $slug], $by);

        return $this->claimsIn($draft);
    }

    public function publishPage(User $by, SitePage $page, ?string $reason = null): void
    {
        DB::transaction(function () use ($by, $page, $reason): void {
            $page->forceFill(['published' => $page->draft, 'published_at' => now(), 'updated_by' => $by->id])->save();
            $this->audit->record('website.page_published', $page, $reason ?: 'Published from the website builder', ['slug' => $page->slug], $by);
        });
    }

    public function unpublishPage(User $by, SitePage $page, ?string $reason = null): void
    {
        if ($page->kind === 'home') {
            throw new InvalidArgumentException('The home page is always online. Edit it instead.');
        }
        $page->forceFill(['published' => null, 'published_at' => null, 'updated_by' => $by->id])->save();
        $this->audit->record('website.page_unpublished', $page, $reason ?: 'Taken offline in the website builder', ['slug' => $page->slug], $by);
    }

    public function discardPageChanges(User $by, SitePage $page): void
    {
        if ($page->published === null) {
            throw new InvalidArgumentException('This page has never been published, so there is nothing to go back to.');
        }
        $page->forceFill(['draft' => $page->published, 'updated_by' => $by->id])->save();
        $this->audit->record('website.page_changes_discarded', $page, 'Went back to the published version', ['slug' => $page->slug], $by);
    }

    public function markReviewed(User $by, SitePage $page, string $reason): void
    {
        $page->forceFill(['needs_review' => false])->save();
        $this->audit->record('website.page_reviewed', $page, $reason, ['slug' => $page->slug], $by);
    }

    public function deletePage(User $by, SitePage $page, ?string $reason = null): void
    {
        if ($page->isSystem()) {
            throw new InvalidArgumentException('The home page and legal pages can be edited or taken offline, but not deleted.');
        }
        $this->audit->record('website.page_deleted', 'site_page', $reason ?: 'Deleted in the website builder', ['slug' => $page->slug, 'title' => $page->title()], $by);
        $page->delete();
    }

    // ---- blog -----------------------------------------------------------------------------

    public function createPost(User $by, string $title): BlogPost
    {
        $title = Blocks::text($title, 140);
        if ($title === '') {
            throw new InvalidArgumentException('Give the post a title.');
        }
        $base = Slugs::suggest($title);
        $slug = $base;
        for ($i = 2; Slugs::postProblem($slug) !== null; $i++) {
            $slug = mb_substr($base, 0, 55).'-'.$i;
        }

        $post = BlogPost::query()->create([
            'slug' => $slug,
            'author_name' => $by->name,
            'draft' => ['en' => ['title' => $title, 'excerpt' => '', 'body' => '', 'seo_title' => '', 'seo_description' => ''], 'es' => null],
            'updated_by' => $by->id,
        ]);
        $this->audit->record('website.post_created', $post, 'New blog post', ['slug' => $slug], $by);

        return $post;
    }

    /**
     * @param  array{content: mixed, slug?: string|null, category?: string|null, author_name?: string|null, cover?: string|null}  $input
     * @return list<array{field: string, category: string, phrase: string}>
     */
    public function savePost(User $by, BlogPost $post, array $input, ?string $reason = null): array
    {
        $draft = $this->content->post($input['content']);
        $slug = (string) ($input['slug'] ?? $post->slug);
        if ($slug !== $post->slug && ($problem = Slugs::postProblem($slug, $post->id)) !== null) {
            throw new InvalidArgumentException($problem);
        }

        $post->forceFill([
            'draft' => $draft,
            'slug' => $slug,
            'category' => Blocks::text($input['category'] ?? '', 60) ?: null,
            'author_name' => Blocks::text($input['author_name'] ?? '', 80) ?: $post->author_name,
            'cover' => Blocks::image($input['cover'] ?? '') ?: null,
            'updated_by' => $by->id,
        ])->save();
        $this->audit->record('website.post_saved', $post, $reason ?: 'Edited in the website builder', ['slug' => $slug], $by);

        $texts = [];
        foreach (['en', 'es'] as $locale) {
            if (is_array($draft[$locale])) {
                $texts["Post ({$locale})"] = $draft[$locale]['title'].' '.$draft[$locale]['excerpt'].' '.RichText::plain($draft[$locale]['body']);
            }
        }

        return $this->claims->check($texts);
    }

    public function publishPost(User $by, BlogPost $post, ?string $reason = null): void
    {
        $post->forceFill(['published' => $post->draft, 'published_at' => $post->published_at ?? now(), 'updated_by' => $by->id])->save();
        $this->audit->record('website.post_published', $post, $reason ?: 'Published from the website builder', ['slug' => $post->slug], $by);
    }

    public function unpublishPost(User $by, BlogPost $post, ?string $reason = null): void
    {
        $post->forceFill(['published' => null, 'updated_by' => $by->id])->save();
        $this->audit->record('website.post_unpublished', $post, $reason ?: 'Taken offline in the website builder', ['slug' => $post->slug], $by);
    }

    public function deletePost(User $by, BlogPost $post, ?string $reason = null): void
    {
        $this->audit->record('website.post_deleted', 'blog_post', $reason ?: 'Deleted in the website builder', ['slug' => $post->slug, 'title' => $post->title()], $by);
        $post->delete();
    }

    /**
     * @param  array{en: array<string, mixed>, es: array<string, mixed>|null}  $draft
     * @return list<array{field: string, category: string, phrase: string}>
     */
    private function claimsIn(array $draft): array
    {
        $texts = [];
        foreach (['en', 'es'] as $locale) {
            if (is_array($draft[$locale])) {
                /** @var list<array{id: string, type: string, data: array<string, mixed>}> $blocks */
                $blocks = $draft[$locale]['blocks'];
                foreach (Blocks::texts($blocks) as $field => $text) {
                    $texts["{$field} · {$locale}"] = $text;
                }
            }
        }

        return $this->claims->check($texts);
    }
}
