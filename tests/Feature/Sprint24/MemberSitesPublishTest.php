<?php

use App\Domain\Sites\ClaimChecker;
use App\Domain\Sites\MemberSite;
use App\Domain\Sites\MemberSiteSettings;
use App\Support\Audit\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function newSite($member, string $template = 'modern'): MemberSite
{
    test()->actingAs($member->user)->post('/website/start', ['template' => $template, 'language' => 'en'])->assertRedirect('/website');

    return MemberSite::query()->where('member_id', $member->id)->sole();
}

it('publishes a member\'s first website straight away, photo included, with no review', function () {
    $m = activeMember();
    $site = newSite($m, 'minimal');
    $this->actingAs($m->user)->post('/website/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 1200, 900)]);

    $this->post('/website/publish')->assertSessionHasNoErrors()->assertSessionHas('status', 'Published! Your changes are live.');

    $site->refresh();
    expect($site->status)->toBe(MemberSite::PUBLISHED)
        ->and($site->live['template'])->toBe('minimal')
        ->and($site->live_photo)->toBe($site->draft_photo);

    $this->flushSession();
    $this->get('/'.$m->linkSlug())->assertInertia(fn (Assert $p) => $p->component('member-site')->where('site.template', 'minimal'));
});

it('blocks risky wording at publish and says exactly what to change, in English and Spanish', function () {
    $m = activeMember();
    $site = newSite($m);
    $draft = $site->draft;
    $draft['sections'][0]['data']['headline'] = 'I quit my job and you can too';
    $this->actingAs($m->user)->putJson('/website/draft', ['draft' => $draft])->assertOk()
        ->assertJsonPath('site.flags.0.explain', 'Remove “quit my job”: income promises are not allowed.');

    $this->post('/website/publish')->assertSessionHasErrors(['publish' => 'Not published yet. Change this wording, then publish again. Remove “quit my job”: income promises are not allowed.']);
    expect($site->fresh()->status)->toBe(MemberSite::DRAFT)->and($site->fresh()->live)->toBeNull();

    app()->setLocale('es');
    expect(ClaimChecker::explain([['field' => 'x', 'category' => 'health', 'phrase' => 'cura']]))->toBe(['Quita “cura”: no se permiten afirmaciones de salud.']);
});

it('gives staff a monitor: recently published and blocked at publish, and lets them take a site offline', function () {
    $clean = activeMember();
    newSite($clean);
    $this->actingAs($clean->user)->post('/website/publish');

    $risky = activeMember();
    $site = newSite($risky);
    $draft = $site->draft;
    $draft['sections'][1]['data']['body'] = 'Our products cure anxiety.';
    $this->actingAs($risky->user)->putJson('/website/draft', ['draft' => $draft]);
    $this->post('/website/publish');

    $compliance = staff('compliance');
    $this->actingAs($compliance)->get('/admin/sites')->assertInertia(fn (Assert $p) => $p
        ->where('status', 'recent')->where('counts.recent', 1)->where('counts.blocked', 1)->where('reviewFirstSite', false)
        ->where('sites.data.0.memberId', $clean->id));
    $this->get('/admin/sites?status=blocked')->assertInertia(fn (Assert $p) => $p
        ->where('sites.data.0.memberId', $risky->id)->where('sites.data.0.blocked.0', '“cure” · Health claim'));

    $live = MemberSite::query()->where('member_id', $clean->id)->sole();
    $this->post("/admin/sites/{$live->id}/decide", ['action' => 'unpublish', 'reason' => 'Complaint received', 'from' => 'recent'])->assertRedirect('/admin/sites?status=recent');
    expect($live->fresh()->isLive())->toBeFalse();
});

it('lets CNG switch first-site review back on, with a reason in the audit log', function () {
    $owner = owner();
    $this->actingAs($owner)->post('/admin/sites/settings', ['review_first_site' => true, 'reason' => 'Review first sites during launch'])->assertSessionHasNoErrors();
    expect(app(MemberSiteSettings::class)->reviewFirstSite())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'site.settings_changed')->value('reason'))->toBe('Review first sites during launch');

    $m = activeMember();
    $site = newSite($m);
    $this->actingAs($m->user)->get('/website')->assertInertia(fn (Assert $p) => $p->where('site.reviewFirst', true));
    $this->post('/website/publish');
    expect($site->fresh()->status)->toBe(MemberSite::IN_REVIEW);

    $this->actingAs(staff('finance'))->post('/admin/sites/settings', ['review_first_site' => false, 'reason' => 'Not my call'])->assertForbidden();
});

it('uses CNG\'s decision on first-site review (default off)')->todo();
