<?php

use App\Domain\Members\UsernamePolicy;
use App\Domain\Website\BlogPost;
use App\Domain\Website\SiteMedia;
use App\Domain\Website\SitePage;
use App\Support\Audit\AuditLog;
use App\Support\Locale\Locales;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
});

function pageInput(SitePage $page, array $blocks, array $extra = []): array
{
    $draft = $page->draft;
    $draft['en']['blocks'] = $blocks;

    return ['content' => $draft] + $extra;
}

it('installs a professional default website: home, main pages and legal pages awaiting counsel', function () {
    expect(SitePage::query()->pluck('slug')->sort()->values()->all())
        ->toBe(['about', 'contact', 'cookies', 'home', 'opportunity', 'policies', 'privacy', 'refunds', 'shipping', 'sms-terms', 'terms', 'the-books']);
    expect(SitePage::query()->where('kind', 'legal')->where('needs_review', true)->count())->toBe(7);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->component('site/page')
        ->where('page.kind', 'home')
        ->has('page.blocks', 7)
        ->where('page.blocks.0.type', 'hero')
        ->has('menus.header', 4)
        ->has('menus.legal', 7)
        ->where('sponsor.isRoot', true));

    $this->get('/privacy')->assertOk()->assertInertia(fn (Assert $p) => $p->component('site/page')->where('page.title', 'Privacy Policy'));
    $this->get('/sitemap.xml')->assertOk()->assertSee('/the-books', false);
});

it('serves the Spanish version when written, and English otherwise', function () {
    $this->withCookie(Locales::COOKIE, 'es')->get('/')->assertInertia(fn (Assert $p) => $p->where('page.blocks.0.data.primary_label', 'Hazte miembro'));
    $this->withCookie(Locales::COOKIE, 'es')->get('/about')->assertInertia(fn (Assert $p) => $p->where('page.title', 'About us'));
});

it('lets staff with the website permission build a page from blocks, preview it and publish it', function () {
    Storage::fake('public');
    $owner = owner();

    $this->actingAs($owner)->post('/admin/website/pages', ['title' => 'Our events'])->assertRedirect();
    $page = SitePage::query()->where('slug', 'our-events')->firstOrFail();
    expect($page->isPublished())->toBeFalse();
    $this->get('/our-events')->assertRedirect('/'); // not online yet (no member called that either)

    $this->actingAs($owner)->put("/admin/website/pages/{$page->id}", pageInput($page, [
        ['id' => 'aaaaaaaa-1', 'type' => 'hero', 'data' => ['heading' => 'Meet us in Miami', 'primary_label' => 'Join', 'primary_url' => '/join', 'style' => 'dark']],
        ['id' => 'aaaaaaaa-2', 'type' => 'rich_text', 'data' => ['html' => '<p>Hello <strong>world</strong></p>']],
    ], ['nav' => 'header', 'nav_order' => 50]))->assertSessionHasNoErrors();

    $this->actingAs($owner)->get("/admin/website/pages/{$page->id}/preview")->assertInertia(fn (Assert $p) => $p->where('preview', true)->where('page.blocks.0.data.heading', 'Meet us in Miami'));
    $this->get('/our-events')->assertRedirect('/'); // a saved draft is still not public

    $this->actingAs($owner)->post("/admin/website/pages/{$page->id}/publish")->assertSessionHasNoErrors();
    $this->get('/our-events')->assertOk()->assertInertia(fn (Assert $p) => $p->where('page.blocks.1.data.html', '<p>Hello <strong>world</strong></p>'));
    $this->get('/')->assertInertia(fn (Assert $p) => $p->where('menus.header.4.url', '/our-events'));

    expect(AuditLog::query()->whereIn('action', ['website.page_created', 'website.page_saved', 'website.page_published'])->count())->toBe(3);
});

it('cleans everything staff save: scripts, event handlers, unsafe links and foreign pictures are removed', function () {
    $page = SitePage::query()->where('slug', 'about')->firstOrFail();

    $this->actingAs(owner())->put("/admin/website/pages/{$page->id}", pageInput($page, [
        ['id' => 'bbbbbbbb-1', 'type' => 'rich_text', 'data' => ['html' => '<p onclick="steal()">Hi<script>alert(1)</script> <a href="javascript:alert(1)">x</a> <a href="/join">join</a></p><img src="x" onerror="y">']],
        ['id' => 'bbbbbbbb-2', 'type' => 'hero', 'data' => ['heading' => '<b>Big</b> news', 'image' => 'https://evil.example/x.jpg', 'primary_url' => 'javascript:alert(1)']],
        ['id' => 'bbbbbbbb-3', 'type' => 'unknown', 'data' => []],
    ]))->assertSessionHasNoErrors();

    $blocks = $page->fresh()->draft['en']['blocks'];
    expect($blocks)->toHaveCount(2)
        ->and($blocks[0]['data']['html'])->not->toContain('script')->not->toContain('onclick')->not->toContain('javascript')->not->toContain('<img')
        ->and($blocks[0]['data']['html'])->toContain('href="/join"')
        ->and($blocks[1]['data']['heading'])->toBe('Big news')
        ->and($blocks[1]['data']['image'])->toBe('')
        ->and($blocks[1]['data']['primary_url'])->toBe('');
});

it('warns about income claims on save (FTC) without blocking the draft', function () {
    $page = SitePage::query()->where('slug', 'about')->firstOrFail();
    $this->actingAs(owner())->put("/admin/website/pages/{$page->id}", pageInput($page, [
        ['id' => 'cccccccc-1', 'type' => 'rich_text', 'data' => ['html' => '<p>You could make $5,000 a month and quit your job!</p>']],
    ]))->assertSessionHas('website_claims', fn (array $claims) => count($claims) > 0);
});

it('keeps page addresses apart from platform screens and member links, both ways', function () {
    $owner = owner();
    makeMember(username: 'jane');

    $this->actingAs($owner)->post('/admin/website/pages', ['title' => 'Join'])->assertSessionHasErrors('title');
    $this->actingAs($owner)->post('/admin/website/pages', ['title' => 'Jane'])->assertSessionHasErrors('title');
    $this->actingAs($owner)->post('/admin/website/pages', ['title' => 'Admin'])->assertSessionHasErrors('title');

    expect(UsernamePolicy::problem('opportunity'))->toBe('That name is used by a page of the website. Please choose another.');

    $this->get('/jane')->assertOk(); // the member link still works
});

it('refuses deleting the home page or legal pages, but allows taking a normal page offline and deleting it', function () {
    $owner = owner();
    $home = SitePage::query()->where('kind', 'home')->firstOrFail();
    $privacy = SitePage::query()->where('slug', 'privacy')->firstOrFail();
    $about = SitePage::query()->where('slug', 'about')->firstOrFail();

    $this->actingAs($owner)->delete("/admin/website/pages/{$home->id}")->assertSessionHasErrors('page');
    $this->actingAs($owner)->delete("/admin/website/pages/{$privacy->id}")->assertSessionHasErrors('page');
    $this->actingAs($owner)->post("/admin/website/pages/{$home->id}/unpublish")->assertSessionHasErrors('page');

    $this->actingAs($owner)->post("/admin/website/pages/{$about->id}/unpublish")->assertSessionHasNoErrors();
    $this->get('/about')->assertRedirect('/');
    $this->actingAs($owner)->delete("/admin/website/pages/{$about->id}")->assertRedirect('/admin/website');
    expect(SitePage::query()->whereKey($about->id)->exists())->toBeFalse();

    $this->actingAs($owner)->post("/admin/website/pages/{$privacy->id}/reviewed", ['reason' => 'Approved by counsel on 12 Dec'])->assertSessionHasNoErrors();
    expect($privacy->fresh()->needs_review)->toBeFalse();
});

it('only lets staff with the website permission in', function () {
    $finance = staff('finance');
    $member = makeMember();
    $this->actingAs($finance)->get('/admin/website')->assertForbidden();
    $this->actingAs($member->user)->get('/admin/website')->assertForbidden();
    $this->actingAs(staff('compliance'))->get('/admin/website')->assertOk();
});

it('runs a blog: drafts are private, published posts are listed, readable and in the RSS feed', function () {
    $owner = owner();
    $this->actingAs($owner)->post('/admin/website/posts', ['title' => 'Our first event'])->assertRedirect();
    $post = BlogPost::query()->firstOrFail();

    $this->get('/blog/'.$post->slug)->assertNotFound();

    $this->actingAs($owner)->put("/admin/website/posts/{$post->id}", [
        'content' => ['en' => ['title' => 'Our first event', 'excerpt' => 'What happened in Miami', 'body' => '<p>It was <em>great</em>.</p><script>x</script>'], 'es' => null],
        'category' => 'News',
        'publish' => true,
    ])->assertSessionHasNoErrors();

    $this->get('/blog')->assertInertia(fn (Assert $p) => $p->component('site/blog')->has('posts.data', 1)->where('categories', ['News']));
    $this->get('/blog/'.$post->slug)->assertOk()->assertInertia(fn (Assert $p) => $p->where('post.body', '<p>It was <em>great</em>.</p>'));
    $this->get('/blog/feed')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')->assertSee('Our first event');
    $this->get('/')->assertInertia(fn (Assert $p) => $p->where('menus.blog', true));
});

it('re-encodes uploaded pictures into the library and protects pictures that are in use', function () {
    Storage::fake('public');
    $owner = owner();

    $this->actingAs($owner)->postJson('/admin/website/media', ['file' => UploadedFile::fake()->image('team.jpg', 2600, 1300)])->assertOk();
    $media = SiteMedia::query()->firstOrFail();
    expect($media->width)->toBe(2000)->and($media->mime)->toBe('image/jpeg');
    Storage::disk('public')->assertExists($media->path);

    $this->actingAs($owner)->postJson('/admin/website/media', ['file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertStatus(422);

    $page = SitePage::query()->where('slug', 'about')->firstOrFail();
    $this->actingAs($owner)->put("/admin/website/pages/{$page->id}", pageInput($page, [
        ['id' => 'dddddddd-1', 'type' => 'image_text', 'data' => ['heading' => 'Team', 'image' => $media->url()]],
    ]))->assertSessionHasNoErrors();
    expect($page->fresh()->draft['en']['blocks'][0]['data']['image'])->toBe($media->url());

    $this->actingAs($owner)->delete("/admin/website/media/{$media->id}")->assertSessionHasErrors('media');
});

it('uses the counsel-approved legal wording')->todo();
