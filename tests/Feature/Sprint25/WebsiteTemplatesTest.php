<?php

use App\Domain\Members\Member;
use App\Domain\Sites\MemberSite;
use App\Domain\Sites\SiteBanner;
use App\Domain\Sites\SiteContent;
use App\Domain\Sites\SiteLibrary;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function siteFor(Member $m, string $template): MemberSite
{
    test()->actingAs($m->user)->post('/website/start', ['template' => $template, 'language' => 'en'])->assertRedirect('/website');

    return MemberSite::query()->where('member_id', $m->id)->sole();
}

it('offers eight designs and twelve colours, each starting complete (Sprint 25g)', function (string $template) {
    $site = siteFor(activeMember(), $template);

    expect($site->draft['template'])->toBe($template)
        ->and($site->draft['theme']['accent'])->toBe(SiteLibrary::TEMPLATE_THEME[$template][0])
        ->and(array_column($site->draft['sections'], 'type'))->toContain('banner')
        ->and($site->flags)->toBe([])
        ->and(SiteLibrary::ACCENTS)->toHaveCount(12);
})->with(['elegant', 'fresh', 'boutique', 'spotlight']);

it('keeps a layout per section from the allowed list only', function () {
    $content = SiteContent::normalise(['template' => 'modern', 'sections' => [
        ['type' => 'hero', 'layout' => 'photo-left', 'data' => ['headline' => 'Hi', 'subheadline' => 'x', 'cta' => 'books']],
        ['type' => 'books', 'layout' => 'stacked', 'data' => ['title' => 'Books']],
        ['type' => 'how', 'layout' => 'sideways', 'data' => ['title' => 'How']],
        ['type' => 'faq', 'layout' => 'list', 'data' => ['title' => 'FAQ']],
    ]]);
    $byType = collect($content['sections'])->keyBy('type');

    expect($byType['hero']['layout'])->toBe('photo-left')
        ->and($byType['books']['layout'])->toBe('stacked')
        ->and($byType['how']['layout'])->toBe('auto')
        ->and($byType['faq'])->not->toHaveKey('layout')
        ->and($byType['banner']['enabled'])->toBeFalse(); // missing sections are added, switched off
});

it('lets members place a CNG-approved banner but not invent or reword one', function () {
    $m = activeMember();
    $site = siteFor($m, 'modern');
    $banner = SiteBanner::query()->orderBy('id')->firstOrFail();

    $draft = $site->draft;
    foreach ($draft['sections'] as &$s) {
        if ($s['type'] === 'banner') {
            $s['enabled'] = true;
            $s['data'] = ['banner' => (string) $banner->id, 'title' => 'Earn $10,000 a month'];
        }
    }
    unset($s);

    $this->putJson('/website/draft', ['draft' => $draft])->assertOk()->assertJsonPath('site.flags', []);
    $saved = collect(MemberSite::query()->findOrFail($site->id)->draft['sections'])->firstWhere('type', 'banner');
    expect($saved['data'])->toBe(['banner' => (string) $banner->id]);

    $this->get('/website')->assertInertia(fn (Assert $p) => $p->where("preview.banners.{$banner->id}.title", 'New from Billy Isaac')
        ->has('library.banners', 4)->has('library.layouts.hero'));

    // A banner that does not exist is dropped.
    $draft2 = $draft;
    foreach ($draft2['sections'] as &$s) {
        if ($s['type'] === 'banner') {
            $s['data'] = ['banner' => '9999'];
        }
    }
    unset($s);
    $this->putJson('/website/draft', ['draft' => $draft2])->assertOk();
    expect(collect(MemberSite::query()->findOrFail($site->id)->draft['sections'])->firstWhere('type', 'banner')['data']['banner'])->toBe('');
});

it('hides a banner from websites when staff switch it off or its dates pass', function () {
    $banner = SiteBanner::query()->orderBy('id')->firstOrFail();
    $this->actingAs(activeMember()->user);

    $banner->forceFill(['ends_on' => now()->subDay()->toDateString()])->save();
    $this->get('/website')->assertInertia(fn (Assert $p) => $p->has('library.banners', 3));
});

it('lets website staff manage the banner library, checks the wording, and audits each change', function () {
    $this->actingAs(staff('compliance'));

    $this->post('/admin/sites/banners', ['title_en' => 'Spring sale', 'text_en' => 'Fresh styles for spring.', 'tone' => 'celebrate', 'cta' => 'shop',
        'active' => true, 'reason' => 'Spring campaign'])->assertSessionHasNoErrors();
    $banner = SiteBanner::query()->latest('id')->firstOrFail();
    expect($banner->title['en'])->toBe('Spring sale')
        ->and(AuditLog::query()->where('action', 'site_banner.created')->exists())->toBeTrue();

    $this->put("/admin/sites/banners/{$banner->id}", ['title_en' => 'Make six figures', 'text_en' => 'Join now.', 'tone' => 'accent',
        'active' => true, 'reason' => 'Trying a claim'])->assertSessionHasErrors('banner');
    expect($banner->fresh()?->title['en'])->toBe('Spring sale');

    $this->get('/admin/sites')->assertInertia(fn (Assert $p) => $p->has('banners', 5));

    $this->actingAs(activeMember()->user)->post('/admin/sites/banners', ['title_en' => 'x'])->assertForbidden();
});
