<?php

use App\Domain\Comms\Broadcast;
use App\Domain\Comms\CommsSettings;
use App\Domain\Comms\Event;
use App\Domain\Comms\Events;
use App\Notifications\BroadcastReceived;
use App\Notifications\EventReminder;
use App\Notifications\EventUpdate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function onlineEvent(array $overrides = []): array
{
    return array_replace(['title' => 'Book club night', 'description' => 'We talk about this month’s book and the new clothing.', 'kind' => 'online',
        'meeting_url' => 'https://zoom.us/j/123456', 'starts_at' => now()->addDays(2)->toIso8601String(), 'minutes' => 60, 'language' => 'en'], $overrides);
}

it('lets a leader message their team, respects mutes and the weekly limit, and tracks reads', function () {
    [$leader, $a, $b] = sponsorLine(3);
    $outsider = activeMember();
    $this->actingAs($a->user)->put("/messages/mute/{$leader->id}", ['mute' => true]); // $a mutes the leader

    $this->actingAs($leader->user)->post('/messages', ['scope' => 'team', 'segment' => 'any', 'subject' => 'Book club Thursday', 'body' => 'Bring your favourite quote from this month’s book.'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $msg = Broadcast::query()->sole();
    expect($msg->status)->toBe(Broadcast::SENT)->and($msg->recipients)->toBe(1); // $b only: $a muted, outsider not in the team
    Notification::assertSentTo($b->user, BroadcastReceived::class);
    Notification::assertNotSentTo($a->user, BroadcastReceived::class);
    Notification::assertNotSentTo($outsider->user, BroadcastReceived::class);

    $this->actingAs($b->user)->get('/messages')->assertInertia(fn ($p) => $p->component('messages')->has('inbox', 1)->where('inbox.0.read', false)->where('inbox.0.from', $leader->user->name));
    $this->actingAs($b->user)->get("/messages?open={$msg->id}");
    expect(DB::table('broadcast_recipients')->where('broadcast_id', $msg->id)->whereNotNull('read_at')->count())->toBe(1);

    $this->actingAs($leader->user)->post('/messages', ['scope' => 'directs', 'segment' => 'any', 'subject' => 'Second', 'body' => 'Second message this week.'])->assertSessionHasNoErrors();
    $this->actingAs($leader->user)->post('/messages', ['scope' => 'directs', 'segment' => 'any', 'subject' => 'Third', 'body' => 'Third message this week.'])->assertSessionHasErrors('body');

    // Members with no enrollees cannot message, and nobody can message everyone.
    $this->actingAs($b->user)->post('/messages', ['scope' => 'team', 'segment' => 'any', 'subject' => 'Hi', 'body' => 'Hello team!'])->assertSessionHasErrors('body');
    $this->actingAs($leader->user)->post('/messages', ['scope' => 'all', 'segment' => 'any', 'subject' => 'Hi', 'body' => 'Hello everyone!'])->assertSessionHasErrors('scope');
});

it('holds a message with an income claim for staff, who can approve, reject or remove', function () {
    [$leader, $a] = sponsorLine(2);
    $this->actingAs($leader->user)->post('/messages', ['scope' => 'directs', 'segment' => 'any', 'subject' => 'Big news', 'body' => 'You could make $3,000 a month and quit your job!']);
    $msg = Broadcast::query()->sole();
    expect($msg->status)->toBe(Broadcast::PENDING)->and($msg->flags)->not->toBeEmpty();
    Notification::assertNotSentTo($a->user, BroadcastReceived::class);

    $this->actingAs(staff('finance'))->get('/admin/comms')->assertForbidden();
    $c = staff('compliance');
    $this->actingAs($c)->get('/admin/comms')->assertInertia(fn ($p) => $p->component('admin/comms')->has('pendingBroadcasts', 1));
    $this->actingAs($c)->post("/admin/comms/broadcasts/{$msg->id}/decide", ['action' => 'reject', 'reason' => 'Income claim, please reword'])->assertRedirect();
    expect($msg->fresh()->status)->toBe(Broadcast::REJECTED);
    Notification::assertNotSentTo($a->user, BroadcastReceived::class);

    $this->actingAs($leader->user)->post('/messages', ['scope' => 'directs', 'segment' => 'any', 'subject' => 'Book news', 'body' => 'The new book is out. Have a look!']);
    $ok = Broadcast::query()->latest('id')->first();
    $this->actingAs($c)->post("/admin/comms/broadcasts/{$ok->id}/decide", ['action' => 'remove', 'reason' => 'Sent to the wrong group'])->assertRedirect();
    $this->actingAs($a->user)->get('/messages')->assertInertia(fn ($p) => $p->has('inbox', 0));
    expect(DB::table('audit_logs')->whereIn('action', ['comms.broadcast_rejected', 'comms.broadcast_removed'])->count())->toBe(2);
});

it('sends company announcements now or on schedule, in each member\'s language', function () {
    $en = activeMember();
    $es = activeMember();
    $es->user->forceFill(['locale' => 'es'])->save();
    $c = staff('compliance');

    $this->actingAs($c)->post('/admin/comms/announcements', ['segment' => 'any', 'subject' => ['en' => 'New book', 'es' => 'Nuevo libro'], 'body' => ['en' => 'Out now.', 'es' => 'Ya disponible.']])->assertRedirect();
    Notification::assertSentTo($es->user, BroadcastReceived::class, fn ($n) => $n->subject === 'Nuevo libro' && $n->from === 'Charm Network Global');
    Notification::assertSentTo($en->user, BroadcastReceived::class, fn ($n) => $n->subject === 'New book');

    $this->actingAs($c)->post('/admin/comms/announcements', ['segment' => 'active', 'subject' => ['en' => 'Later'], 'body' => ['en' => 'Scheduled one.'], 'send_at' => now()->addHour()->toIso8601String()]);
    $later = Broadcast::query()->latest('id')->first();
    expect($later->status)->toBe(Broadcast::SCHEDULED);
    $this->artisan('cng:comms-tick');
    expect($later->fresh()->status)->toBe(Broadcast::SCHEDULED);
    $this->travel(61)->minutes();
    $this->artisan('cng:comms-tick');
    expect($later->fresh()->status)->toBe(Broadcast::SENT)->and($later->fresh()->recipients)->toBe(2);
});

it('runs a leader event: first one reviewed, RSVP, link only after sign-up, calendar file, reminders, check-in, replay', function () {
    [$leader, $a] = sponsorLine(2);
    $outsider = activeMember();

    $this->actingAs($leader->user)->post('/events', onlineEvent())->assertRedirect();
    $event = Event::query()->sole();
    expect($event->status)->toBe(Event::PENDING);
    $this->actingAs($leader->user)->get('/events')->assertInertia(fn ($p) => $p->has('upcoming', 0)->has('hosting', 1)->where('hosting.0.status', Event::PENDING));
    $this->actingAs($a->user)->get("/events/{$event->id}")->assertRedirect('/events');
    $this->actingAs(staff('support'))->post("/admin/comms/events/{$event->id}/decide", ['action' => 'approve', 'reason' => 'Fine, product focused'])->assertRedirect();

    $this->actingAs($a->user)->get("/events/{$event->id}")->assertOk()->assertInertia(fn ($p) => $p->where('event.meetingUrl', null)->where('going', false)->where('event.checkinCode', null));
    $this->actingAs($outsider->user)->get("/events/{$event->id}")->assertRedirect('/events');
    $this->actingAs($a->user)->get("/events/{$event->id}/calendar.ics")->assertOk()->assertHeader('content-type', 'text/calendar; charset=utf-8')
        ->assertDontSee('zoom.us');

    $this->actingAs($a->user)->post("/events/{$event->id}/rsvp", ['going' => true])->assertSessionHasNoErrors();
    $this->actingAs($a->user)->get("/events/{$event->id}")->assertInertia(fn ($p) => $p->where('event.meetingUrl', 'https://zoom.us/j/123456')->where('going', true));
    expect($this->actingAs($a->user)->get("/events/{$event->id}/calendar.ics")->getContent())->toContain('BEGIN:VEVENT')->toContain('zoom.us');

    // Reminders: a day before, then an hour before, once each.
    $this->travel(26)->hours();
    $this->artisan('cng:comms-tick');
    $this->artisan('cng:comms-tick');
    Notification::assertSentToTimes($a->user, EventReminder::class, 1);
    $this->travel(21 * 60 + 30)->minutes();
    $this->artisan('cng:comms-tick');
    Notification::assertSentToTimes($a->user, EventReminder::class, 2);

    // Check-in with the host's code during the event.
    $this->travel(40)->minutes();
    $this->actingAs($a->user)->post("/events/{$event->id}/check-in", ['code' => 'WRONG1'])->assertSessionHasErrors('event');
    $this->actingAs($a->user)->post("/events/{$event->id}/check-in", ['code' => strtolower($event->checkin_code)])->assertSessionHasNoErrors();
    $this->actingAs($leader->user)->get("/events/{$event->id}")->assertInertia(fn ($p) => $p->where('isHost', true)->where('attendees.0.attended', true)->missing('attendees.0.email'));

    $this->actingAs($leader->user)->put("/events/{$event->id}/replay", ['replay_url' => 'https://youtu.be/abc'])->assertSessionHasNoErrors();
    Notification::assertSentTo($a->user, EventUpdate::class);
    $this->actingAs($a->user)->put("/events/{$event->id}/replay", ['replay_url' => 'https://x.test'])->assertForbidden();
});

it('enforces capacity, cancellation notices and the in-person setting', function () {
    [$leader, $a, $b] = sponsorLine(3);
    $c = staff('compliance');
    $this->actingAs($c)->post('/admin/comms/events', onlineEvent(['capacity' => 1, 'title' => 'Launch call']))->assertRedirect();
    $event = Event::query()->sole();
    expect($event->status)->toBe(Event::PUBLISHED); // CNG events go live straight away

    $this->actingAs($a->user)->post("/events/{$event->id}/rsvp", ['going' => true])->assertSessionHasNoErrors();
    $this->actingAs($b->user)->post("/events/{$event->id}/rsvp", ['going' => true])->assertSessionHasErrors('event');

    $this->actingAs($c)->post("/admin/comms/events/{$event->id}/decide", ['action' => 'cancel', 'reason' => 'Speaker is unwell'])->assertRedirect();
    Notification::assertSentTo($a->user, EventUpdate::class);
    Notification::assertNotSentTo($b->user, EventUpdate::class);

    app(CommsSettings::class)->save(['min_directs' => 1, 'weekly_limit' => 2, 'leader_in_person' => false], 'CNG decision', owner());
    $this->actingAs($leader->user)->post('/events', onlineEvent(['kind' => 'in_person', 'address' => '12 Main St, Miami FL']))->assertSessionHasErrors('event');
    $this->actingAs($leader->user)->post('/events', onlineEvent(['starts_at' => now()->subHour()->toIso8601String()]))->assertSessionHasErrors('event');
    $this->actingAs($leader->user)->post('/events', onlineEvent(['meeting_url' => 'http://insecure.test']))->assertSessionHasErrors('event');
});

it('sends a leader\'s later events straight to the team, unless the wording is flagged', function () {
    [$leader] = sponsorLine(2);
    $events = app(Events::class);
    $first = $events->create($leader, null, onlineEvent());
    $events->approve($first, 'ok, fine', owner());

    expect($events->create($leader, null, onlineEvent(['title' => 'Second night']))->status)->toBe(Event::PUBLISHED)
        ->and($events->create($leader, null, onlineEvent(['description' => 'Learn how to earn six figures from home.']))->status)->toBe(Event::PENDING)
        ->and($events->create($leader, null, onlineEvent(['description' => 'Learn how I replaced my income in six months.']))->status)->toBe(Event::PENDING)
        ->and($events->create($leader, null, onlineEvent(['description' => 'Te cuento cómo dejé mi trabajo gracias a esto.']))->status)->toBe(Event::PENDING);
});

it('creates one event when the form is sent twice in a row (test observation)', function () {
    [$leader] = sponsorLine(2);
    $form = onlineEvent(); // a double click sends exactly the same form twice
    $this->actingAs($leader->user)->post('/events', $form)->assertRedirect();
    $this->actingAs($leader->user)->post('/events', $form)->assertRedirect();

    expect(Event::query()->count())->toBe(1);
});

it('opens a cancelled event for its host and sign-ups, and sends others back with a message instead of an error (test observation)', function () {
    [$leader, $member, $other] = sponsorLine(3);
    $form = onlineEvent();
    $this->actingAs($leader->user)->post('/events', $form);
    $event = Event::query()->firstOrFail();
    $event->forceFill(['status' => Event::PUBLISHED])->save();
    $this->actingAs($member->user)->post("/events/{$event->id}/rsvp", ['going' => true]);
    $this->actingAs($leader->user)->post("/events/{$event->id}/cancel", ['reason' => 'Speaker unwell'])->assertRedirect('/events');

    $this->actingAs($leader->user)->get("/events/{$event->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('event.status', 'cancelled'));
    $this->actingAs($member->user)->get("/events/{$event->id}")->assertOk();
    $this->actingAs(makeMember()->user)->get("/events/{$event->id}")->assertRedirect('/events')->assertSessionHas('status');
});

it('uses who-may-broadcast and in-person rules confirmed by CNG')->todo();
