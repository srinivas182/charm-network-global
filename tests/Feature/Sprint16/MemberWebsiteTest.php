<?php

use App\Domain\Members\Member;
use App\Domain\Members\UsernamePolicy;
use App\Domain\Sites\ClaimChecker;
use App\Domain\Sites\MemberSite;
use App\Domain\Sites\MemberSiteSettings;
use App\Domain\Sites\SiteContent;
use App\Domain\Sites\SiteLibrary;
use App\Domain\Sites\SiteMessage;
use App\Domain\Sites\SitePhoto;
use App\Notifications\SiteLeadAutoReply;
use App\Notifications\SiteLeadReceived;
use App\Notifications\SiteReviewed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
    Storage::fake(SitePhoto::DISK);
});

/** Starts a website for a member and returns it. */
function startSite(Member $m, string $template = 'modern'): MemberSite
{
    test()->actingAs($m->user)->post('/website/start', ['template' => $template, 'language' => 'en'])->assertRedirect('/website');

    return MemberSite::query()->where('member_id', $m->id)->sole();
}

function approveSite(MemberSite $site): void
{
    test()->actingAs(staff('compliance'))->post("/admin/sites/{$site->id}/decide", ['action' => 'approve', 'reason' => 'Looks good'])->assertRedirect();
}

it('creates a complete, publishable website from each design in one click', function (string $template) {
    $m = activeMember(null, true, 'fake-ok', ['name' => 'Jane Rivera']);
    $site = startSite($m, $template);

    expect($site->draft['template'])->toBe($template)
        ->and($site->draft['sections'][0]['type'])->toBe('hero')
        ->and($site->draft['sections'][0]['data']['headline'])->toBe("Hi, I'm Jane")
        ->and($site->flags)->toBe([]) // the starter wording passes the claim checker
        ->and(count($site->draft['sections']))->toBe(count(SiteLibrary::SECTIONS));

    $this->actingAs($m->user)->get('/website')->assertOk()
        ->assertInertia(fn ($p) => $p->component('website')->where('site.status', 'draft')->where('preview.member.firstName', 'Jane'));
})->with(['modern', 'classic', 'bold', 'minimal']);

it('cleans what the builder sends', function () {
    $draft = SiteLibrary::starter('modern', 'Ana');
    $draft['template'] = 'hacker';
    $draft['theme'] = ['accent' => 'url(javascript:alert(1))', 'font' => 'comic'];
    $draft['sections'][0]['data']['headline'] = str_repeat('x', 500)."\u{0007}";
    $draft['sections'][] = ['type' => 'script', 'data' => ['html' => '<script>']];
    foreach ($draft['sections'] as &$s) {
        if ($s['type'] === 'video') {
            $s['data']['url'] = 'https://youtu.be/dQw4w9WgXcQ';
        }
        if ($s['type'] === 'social') {
            $s['data'] = ['instagram' => '@jane.rivera', 'facebook' => 'https://www.facebook.com/jane.r', 'tiktok' => '', 'youtube' => '', 'whatsapp' => '+1 (555) 010-2030'];
        }
    }
    unset($s);

    $clean = SiteContent::normalise($draft);
    $types = array_column($clean['sections'], 'type');
    $video = collect($clean['sections'])->firstWhere('type', 'video');
    $social = collect($clean['sections'])->firstWhere('type', 'social');

    expect($clean['template'])->toBe('modern')->and($clean['theme'])->toBe(['accent' => 'crimson', 'font' => 'sans'])
        ->and(mb_strlen($clean['sections'][0]['data']['headline']))->toBe(80)
        ->and($types)->not->toContain('script')
        ->and($video['data']['url'])->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
        ->and($social['data']['instagram'])->toBe('https://www.instagram.com/jane.rivera')
        ->and($social['data']['facebook'])->toBe('https://www.facebook.com/jane.r')
        ->and($social['data']['whatsapp'])->toBe('15550102030');

    $bad = SiteLibrary::starter('modern', 'Ana');
    foreach ($bad['sections'] as &$s) {
        if ($s['type'] === 'video') {
            $s['data']['url'] = 'https://evil.example/video';
        }
    }
    unset($s);
    expect(fn () => SiteContent::normalise($bad))->toThrow(InvalidArgumentException::class, 'YouTube or Vimeo');
});

it('flags income, lifestyle, health and guarantee claims in English and Spanish', function () {
    $flags = app(ClaimChecker::class)->check([
        'story.body' => 'I made $5,000 a month and reached financial freedom so I could quit my job. Now I drive my dream car.',
        'hero.subheadline' => 'These books cure anxiety. Guaranteed results!',
        'join.text' => 'Gana dinero con ingresos pasivos.',
        'books.note' => 'One book each month, delivered to your door.',
    ]);
    $categories = array_unique(array_column($flags, 'category'));
    sort($categories);

    expect($categories)->toBe(['guarantee', 'health', 'income', 'lifestyle'])
        ->and(collect($flags)->pluck('field')->unique()->values()->all())->toBe(['story.body', 'hero.subheadline', 'join.text']);
});

it('with first-site review switched on, sends a first website to review, publishes it when approved, then publishes clean edits straight away', function () {
    app(MemberSiteSettings::class)->setReviewFirstSite(true, 'CNG wants to see first sites', owner());
    $m = activeMember();
    $site = startSite($m);

    $this->actingAs($m->user)->post('/website/publish')->assertRedirect();
    expect($site->fresh()->status)->toBe(MemberSite::IN_REVIEW);
    $this->get('/'.$m->linkSlug())->assertInertia(fn ($p) => $p->component('site/page')); // nothing live yet

    approveSite($site);
    expect($site->fresh()->status)->toBe(MemberSite::PUBLISHED)
        ->and(DB::table('audit_logs')->where('action', 'site.approved')->value('reason'))->toBe('Looks good');
    Notification::assertSentTo($m->user, SiteReviewed::class, fn ($n) => $n->approved);

    $this->flushSession();
    $this->get('/'.$m->linkSlug())->assertOk()->assertInertia(fn ($p) => $p->component('member-site')->where('member.id', $m->id)->where('mode', 'live'))
        ->assertSee('og:title', false);

    // A clean edit goes live immediately; the live copy changes only on publish.
    $draft = $site->fresh()->draft;
    // Sprint 29b · wording chosen from CNG's approved messages publishes straight away.
    SiteMessage::query()->create(['slot' => 'hero.headline', 'language' => 'en', 'text' => 'Welcome to my book club']);
    $draft['sections'][0]['data']['headline'] = 'Welcome to my book club';
    $this->actingAs($m->user)->putJson('/website/draft', ['draft' => $draft])->assertOk()->assertJsonPath('site.flags', []);
    expect($site->fresh()->live['sections'][0]['data']['headline'])->not->toBe('Welcome to my book club');
    $this->actingAs($m->user)->post('/website/publish')->assertRedirect();
    expect($site->fresh()->status)->toBe(MemberSite::PUBLISHED)->and($site->fresh()->live['sections'][0]['data']['headline'])->toBe('Welcome to my book club');

    // Sprint 24a: a risky claim is blocked at publish with an explanation; the live version stays as it was.
    $draft['sections'][0]['data']['headline'] = 'Earn six figures from home';
    $this->actingAs($m->user)->putJson('/website/draft', ['draft' => $draft])->assertOk()->assertJsonPath('site.flags.0.category', 'income');
    $this->actingAs($m->user)->post('/website/publish')->assertSessionHasErrors(['publish' => 'Not published yet. Change this wording, then publish again. Remove “six figures”: income promises are not allowed.']);
    expect($site->fresh()->status)->toBe(MemberSite::PUBLISHED)->and($site->fresh()->live['sections'][0]['data']['headline'])->toBe('Welcome to my book club')
        ->and($site->fresh()->blocked_at)->not->toBeNull();

    $this->flushSession();
    $this->get('/'.$m->linkSlug())->assertInertia(fn ($p) => $p->component('member-site')->where('site.sections.0.data.headline', 'Welcome to my book club'));
});

it('lets staff take a website offline, and the link falls back to the company page', function () {
    $m = activeMember();
    $site = startSite($m);
    $this->actingAs($m->user)->post('/website/publish');
    approveSite($site);

    $this->actingAs(staff('support'))->post("/admin/sites/{$site->id}/decide", ['action' => 'unpublish', 'reason' => 'Complaint received'])->assertRedirect();
    expect($site->fresh()->status)->toBe(MemberSite::UNPUBLISHED)->and($site->fresh()->held_by_staff)->toBeTrue();
    $this->flushSession();
    $this->get('/'.$m->linkSlug())->assertInertia(fn ($p) => $p->component('site/page'));

    // Sprint 24a: after staff take a site offline, the member's next publish waits for review.
    $this->actingAs($m->user)->post('/website/publish');
    expect($site->fresh()->status)->toBe(MemberSite::IN_REVIEW);

    $this->actingAs(staff('finance'))->get('/admin/sites')->assertForbidden();
    $this->actingAs($m->user)->get('/admin/sites')->assertForbidden();
});

it('lets staff preview a site that is not live, counts every tab, and keeps the tab after a decision (round 3)', function () {
    app(MemberSiteSettings::class)->setReviewFirstSite(true, 'CNG wants to see first sites', owner());
    $m = activeMember();
    $site = startSite($m);
    $this->actingAs($m->user)->post('/website/publish');

    $this->actingAs(staff('compliance'))->get('/admin/sites?status=all')
        ->assertInertia(fn (Assert $p) => $p->where('counts.all', 1)->where('sites.data.0.live', false)
            ->where('sites.data.0.link', route('admin.sites.preview', $site)));
    $this->actingAs(staff('compliance'))->get("/admin/sites/{$site->id}/preview")->assertOk()->assertInertia(fn (Assert $p) => $p->component('member-site'));
    $this->actingAs(staff('compliance'))->post("/admin/sites/{$site->id}/decide", ['action' => 'changes', 'reason' => 'Please change the title', 'from' => 'all'])
        ->assertRedirect('/admin/sites?status=all');
    $this->actingAs(staff('compliance'))->get('/admin/sites?status=changes_requested')
        ->assertInertia(fn (Assert $p) => $p->where('sites.data.0.reviewNote', 'Please change the title')->whereNot('sites.data.0.reviewedAt', null));
});

it('lets a member take their own live website offline and publish it again without a new review (round 3)', function () {
    $m = activeMember();
    $site = startSite($m);
    $this->actingAs($m->user)->post('/website/publish');
    approveSite($site);

    $this->actingAs($m->user)->post('/website/offline')->assertRedirect();
    expect($site->fresh()->isLive())->toBeFalse();
    $this->actingAs($m->user)->post('/website/publish');
    expect($site->fresh()->isLive())->toBeTrue();
});

it('shows a cancelled member\'s visitors the company page instead of their website', function () {
    $m = activeMember();
    $site = startSite($m);
    $this->actingAs($m->user)->post('/website/publish');
    approveSite($site);
    $m->forceFill(['status' => 'cancelled'])->save();

    $this->flushSession();
    $this->get('/'.$m->linkSlug())->assertRedirect(route('home'));
    $this->get('/')->assertInertia(fn ($p) => $p->component('site/page'));
});

it('crops photos square, strips hidden data, and keeps new photos private until published', function () {
    $m = activeMember();
    $site = startSite($m);

    $this->actingAs($m->user)->post('/website/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 1200, 900)])->assertRedirect();
    $path = $site->fresh()->draft_photo;
    [$w, $h] = getimagesizefromstring(Storage::disk(SitePhoto::DISK)->get($path));
    expect($w)->toBe(800)->and($h)->toBe(800);

    $url = '/site-photo/'.$m->id.'/'.basename($path);
    $this->actingAs($m->user)->get($url)->assertOk()->assertHeader('content-type', 'image/jpeg');
    $this->flushSession();
    auth()->logout();
    $this->get($url)->assertNotFound(); // not public before it is published

    $this->actingAs($m->user)->post('/website/publish');
    expect($site->fresh()->status)->toBe(MemberSite::PUBLISHED); // Sprint 24a: photos no longer wait for review
    auth()->logout();
    $this->get($url)->assertOk();

    $this->actingAs($m->user)->post('/website/photo', ['photo' => UploadedFile::fake()->image('tiny.jpg', 100, 100)])->assertSessionHasErrors('photo');
    $this->actingAs($m->user)->post('/website/photo', ['photo' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
});

it('takes questions from visitors, alerts the member and thanks the visitor', function () {
    $m = activeMember();
    $site = startSite($m);
    $this->actingAs($m->user)->post('/website/publish');
    approveSite($site);
    auth()->logout();

    $this->post("/site/{$m->id}/ask", ['name' => 'Carla', 'email' => 'carla@example.com', 'message' => 'How do the books work?', 'consent_email' => true])
        ->assertRedirect()->assertSessionHas('asked', true);
    $lead = DB::table('site_leads')->sole();
    expect($lead->name)->toBe('Carla')->and((bool) $lead->consent_email)->toBeTrue()->and((bool) $lead->consent_sms)->toBeFalse();
    Notification::assertSentTo($m->user, SiteLeadReceived::class);
    Notification::assertSentOnDemand(SiteLeadAutoReply::class);

    $this->post("/site/{$m->id}/ask", ['name' => 'Bot', 'email' => 'x@example.com', 'message' => 'spam spam', 'website' => 'http://spam'])->assertRedirect();
    $this->post("/site/{$m->id}/ask", ['name' => 'No contact', 'message' => 'Hello there'])->assertSessionHasErrors('email');
    expect(DB::table('site_leads')->count())->toBe(1);

    $this->actingAs($m->user)->get('/website?tab=questions')->assertInertia(fn ($p) => $p->where('newQuestions', 1)->has('questions', 1));
    $this->actingAs($m->user)->put("/website/questions/{$lead->id}", ['status' => 'contacted'])->assertRedirect();
    expect(DB::table('site_leads')->value('status'))->toBe('contacted');

    $other = activeMember();
    $this->actingAs($other->user)->put("/website/questions/{$lead->id}", ['status' => 'closed']);
    expect(DB::table('site_leads')->value('status'))->toBe('contacted'); // only the owner can change it

    $this->post('/site/'.$other->id.'/ask', ['name' => 'X', 'email' => 'x@example.com', 'message' => 'Hello there'])->assertNotFound(); // no live website
});

it('shows the member results for their website', function () {
    $m = activeMember();
    startSite($m);
    $this->actingAs($m->user)->get('/website?tab=results')->assertOk()
        ->assertInertia(fn ($p) => $p->where('results.questions', 0)->has('results.weekly', 8));
});

it('uses the FAQ answers approved by CNG')->todo();

it('keeps website paths out of usernames', function (string $name) {
    expect(UsernamePolicy::problem($name))->not->toBeNull();
})->with(['website', 'site', 'share', 'storage']);
