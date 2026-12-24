<?php

use App\Domain\Admin\Capability;
use App\Domain\Members\ProfilePhotos;
use App\Domain\Support\SupportTicket;
use App\Domain\Team\TeamNotes;
use App\Models\User;
use App\Notifications\SupportReplied;
use App\Notifications\TeamNote;
use App\Support\Audit\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Tester round 24 Dec 2026 (Akshay and Muskan): admin support inbox, notes visible to members,
 * profile pictures, sign out everywhere, Congratulate disabled after a note, root link on Join.
 */

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function openTicket(User $user, string $subject = 'Where is my book?'): SupportTicket
{
    test()->actingAs($user)->post('/support', ['category' => 'orders', 'subject' => $subject, 'body' => 'I ordered last week and have no tracking yet.'])->assertRedirect();

    return SupportTicket::query()->latest('id')->firstOrFail();
}

it('lists member tickets for support staff on A27 and keeps them away from other roles', function () {
    $member = makeMember();
    $ticket = openTicket($member->user);

    $this->actingAs(staff('finance'))->get('/admin/support')->assertForbidden();
    $this->actingAs(staff('support'))->get('/admin/support?open='.$ticket->id)->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/support')
        ->where('counts.waiting', 1)
        ->where('tickets.0.reference', $ticket->reference())
        ->where('tickets.0.waiting', true)
        ->where('current.body', 'I ordered last week and have no tracking yet.')
        ->where('current.member.id', $member->id));
    $this->actingAs(owner())->get('/admin/support')->assertOk();
    expect(Capability::AnswerSupport->label())->toBe('Read and answer member support tickets');
});

it('sends a staff reply to the member by alert, shows it on D14 and audits it', function () {
    $member = makeMember();
    $ticket = openTicket($member->user);
    $staff = staff('support');

    $this->actingAs($staff)->post("/admin/support/{$ticket->id}/reply", ['body' => 'It shipped today. Tracking is on Books.', 'status' => 'pending'])->assertRedirect();

    $ticket->refresh();
    expect($ticket->status)->toBe('pending')->and($ticket->waiting_on_staff)->toBeFalse();
    Notification::assertSentTo($member->user, SupportReplied::class, fn (SupportReplied $n) => $n->reference === $ticket->reference());
    expect(AuditLog::query()->where('action', 'support.replied')->where('actor_id', $staff->id)->exists())->toBeTrue();

    $this->actingAs($member->user)->get('/support')->assertInertia(fn (Assert $p) => $p
        ->where('tickets.0.replies.0.staff', true)
        ->where('tickets.0.replies.0.body', 'It shipped today. Tracking is on Books.'));
});

it('lets the member answer their own ticket, which waits for staff again, but not someone else\'s', function () {
    $member = makeMember();
    $other = makeMember();
    $ticket = openTicket($member->user);
    $this->actingAs(staff('support'))->post("/admin/support/{$ticket->id}/reply", ['body' => 'Which order?', 'status' => 'pending']);

    $this->actingAs($other->user)->post("/support/{$ticket->id}/reply", ['body' => 'Not mine'])->assertNotFound();
    $this->actingAs($member->user)->post("/support/{$ticket->id}/reply", ['body' => 'The one from Monday.'])->assertRedirect();

    $ticket->refresh();
    expect($ticket->status)->toBe('open')->and($ticket->waiting_on_staff)->toBeTrue()->and($ticket->replies()->count())->toBe(2);
});

it('requires a reason to change a ticket status without replying', function () {
    $ticket = openTicket(makeMember()->user);
    $staff = staff('support');

    $this->actingAs($staff)->put("/admin/support/{$ticket->id}/status", ['status' => 'solved', 'reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($staff)->put("/admin/support/{$ticket->id}/status", ['status' => 'solved', 'reason' => 'Duplicate of T00001'])->assertRedirect();

    expect($ticket->refresh()->status)->toBe('solved');
    expect(AuditLog::query()->where('action', 'support.status_changed')->value('reason'))->toBe('Duplicate of T00001');
});

it('shows notes from the upline on the member Messages page and links the alert there', function () {
    $leader = makeMember();
    $member = makeMember($leader);
    app(TeamNotes::class)->send($leader->loadMissing('user'), $member->loadMissing('user'), 'congrats');

    Notification::assertSentTo($member->user, TeamNote::class, fn (TeamNote $n) => str_contains($n->url(), '/messages?tab=notes'));
    $this->actingAs($member->user)->get('/messages?tab=notes')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('tab', 'notes')
        ->where('notes.0.from', $leader->user->name)
        ->where('notes.0.congrats', true));
});

it('tells Celebrations who already got a note today so Congratulate shows Sent', function () {
    $leader = makeMember();
    $member = makeMember($leader);
    $this->actingAs($leader->user)->post("/celebrations/{$member->id}/congrats")->assertRedirect();

    $this->get('/celebrations')->assertInertia(fn (Assert $p) => $p->where('notedToday', [$member->id]));
    $this->get('/team/health')->assertInertia(fn (Assert $p) => $p->where('notedToday', [$member->id]));
});

it('saves a cleaned profile picture, shares it, shows it on the team tree and lets the owner remove it', function () {
    Storage::fake('local');
    $leader = makeMember();
    $member = makeMember($leader);

    $this->actingAs($member->user)->post('/settings/profile/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 600, 400)])->assertRedirect();
    $path = (string) $member->user->refresh()->avatar_path;
    expect($path)->toStartWith("avatars/{$member->user_id}/");
    Storage::disk('local')->assertExists($path);
    $url = ProfilePhotos::url($member->user_id, $path);

    $this->get('/settings/profile')->assertInertia(fn (Assert $p) => $p->where('auth.user.avatar', $url));
    $this->get((string) $url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->actingAs($leader->user)->get('/team')->assertInertia(fn (Assert $p) => $p->where('children.0.photo', $url));

    $this->actingAs($member->user)->delete('/settings/profile/photo')->assertRedirect();
    expect($member->user->refresh()->avatar_path)->toBeNull();
    Storage::disk('local')->assertMissing($path);
});

it('refuses profile pictures that are too small or not images, and hides pictures from guests', function () {
    Storage::fake('local');
    $member = makeMember();

    $this->actingAs($member->user)->post('/settings/profile/photo', ['photo' => UploadedFile::fake()->image('tiny.jpg', 100, 100)])->assertSessionHasErrors('photo');
    $this->post('/settings/profile/photo', ['photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');

    $this->post('/settings/profile/photo', ['photo' => UploadedFile::fake()->image('me.png', 300, 300)]);
    $url = (string) ProfilePhotos::url($member->user_id, $member->user->refresh()->avatar_path);
    auth()->logout();
    $this->get($url)->assertRedirect('/login');
});

it('signs out every device including this one when asked', function () {
    $member = makeMember();
    $this->actingAs($member->user);

    $this->post('/security/sessions', ['everywhere' => true])->assertRedirect('/login');
    $this->assertGuest();
    expect($member->user->refresh()->remember_token)->toBeNull();
});

it('marks the company link /3333 as a link visit so Join shows the sponsor card', function () {
    $this->get('/3333')->assertOk()->assertPlainCookie('cng_sponsor', '3333');
    $this->withUnencryptedCookie('cng_sponsor', '3333')->get('/join')->assertInertia(fn (Assert $p) => $p->where('sponsor.id', 3333)->where('sponsor.isRoot', true)->where('sponsor.viaLink', true));
});
