<?php

use App\Domain\Sites\MemberSite;
use App\Domain\Sites\SiteMessage;
use App\Notifications\SiteReviewed;
use App\Support\Audit\AuditLog;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 29b · Members choose website wording from CNG's approved messages; their own wording is reviewed first.
 */

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function msgSite($member): MemberSite
{
    test()->actingAs($member->user)->post('/website/start', ['template' => 'modern', 'language' => 'en'])->assertRedirect('/website');

    return MemberSite::query()->where('member_id', $member->id)->sole();
}

function saveDraft(MemberSite $site, callable $change): void
{
    $draft = $site->fresh()->draft;
    $change($draft);
    test()->putJson('/website/draft', ['draft' => $draft])->assertOk();
}

it('offers the approved messages with the member\'s first name, and publishes chosen wording straight away', function () {
    $member = activeMember(user: ['name' => 'Rosa Diaz']);
    $site = msgSite($member);

    $this->get('/website')->assertInertia(fn (Assert $p) => $p
        ->where('library.messages', fn ($m) => collect($m['hero.headline'])->contains("Hi, I'm Rosa") && collect($m['hero.headline'])->contains('Welcome! I\'m Rosa'))
        ->etc());

    saveDraft($site, function (array &$d) {
        $d['sections'][0]['data']['headline'] = "Welcome! I'm Rosa";
    });
    $this->post('/website/publish')->assertSessionHasNoErrors();

    expect($site->fresh()->status)->toBe(MemberSite::PUBLISHED)->and($site->fresh()->custom_texts)->toBeNull();
});

it('sends the member\'s own wording to staff review, and keeps it approved after staff approve it', function () {
    $member = activeMember(user: ['name' => 'Rosa Diaz']);
    $site = msgSite($member);
    saveDraft($site, function (array &$d) {
        $d['sections'][0]['data']['headline'] = 'Rosa’s favorite reads and outfits';
    });

    $this->post('/website/publish')->assertSessionHasNoErrors();
    $site->refresh();
    expect($site->status)->toBe(MemberSite::IN_REVIEW)
        ->and($site->custom_texts)->toBe(['hero.headline' => 'Rosa’s favorite reads and outfits'])
        ->and($site->live)->toBeNull();

    $this->actingAs(staff('compliance'))->get("/admin/sites/{$site->id}")->assertInertia(fn (Assert $p) => $p
        ->where('site.customTexts.0.place', 'Top: headline')->where('site.customTexts.0.text', 'Rosa’s favorite reads and outfits')->etc());
    $this->post("/admin/sites/{$site->id}/decide", ['action' => 'approve', 'reason' => 'Wording is fine'])->assertSessionHasNoErrors();
    Notification::assertSentTo($member->user, SiteReviewed::class);

    // Publishing again with the same approved wording goes straight live.
    $this->actingAs($member->user);
    saveDraft($site, function (array &$d) {
        $d['sections'][1]['data']['title'] = 'About me';
    });
    $this->post('/website/publish')->assertSessionHasNoErrors();
    expect($site->fresh()->status)->toBe(MemberSite::PUBLISHED)->and($site->fresh()->live['sections'][0]['data']['headline'])->toBe('Rosa’s favorite reads and outfits');
});

it('lets staff add, change and switch off messages, with the claim checker and the audit log', function () {
    $this->actingAs(staff('compliance'));

    $this->post('/admin/sites/messages', ['slot' => 'hero.headline', 'language' => 'en', 'text' => 'Earn $10,000 a month with {first_name}', 'active' => true, 'reason' => 'New option'])
        ->assertSessionHasErrors('text');

    $this->post('/admin/sites/messages', ['slot' => 'hero.headline', 'language' => 'en', 'text' => 'Good books, great style: {first_name}', 'active' => true, 'reason' => 'New option'])
        ->assertSessionHasNoErrors();
    $message = SiteMessage::query()->where('text', 'Good books, great style: {first_name}')->sole();

    $this->put("/admin/sites/messages/{$message->id}", ['slot' => 'hero.headline', 'language' => 'en', 'text' => $message->text, 'active' => false, 'reason' => 'Retired'])
        ->assertSessionHasNoErrors();

    expect($message->fresh()->active)->toBeFalse()
        ->and(AuditLog::query()->whereIn('action', ['site.message_added', 'site.message_changed'])->count())->toBe(2);

    $this->get('/admin/sites')->assertInertia(fn (Assert $p) => $p->has('messages')->where('slots', fn ($s) => $s['hero.headline'] === 'Top: headline')->etc());
});

it('keeps websites that are already live as they are', function () {
    $member = activeMember();
    $site = msgSite($member);
    $site->forceFill(['live' => $site->draft, 'status' => MemberSite::PUBLISHED, 'approved_texts' => ['hero.headline' => 'My old headline']])->save();
    saveDraft($site, function (array &$d) {
        $d['sections'][0]['data']['headline'] = 'My old headline';
    });

    $this->post('/website/publish')->assertSessionHasNoErrors();
    expect($site->fresh()->status)->toBe(MemberSite::PUBLISHED);
});
