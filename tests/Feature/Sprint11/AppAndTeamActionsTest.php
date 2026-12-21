<?php

use App\Domain\Alerts\AlertPreferences;
use App\Domain\Alerts\AlertType;
use App\Domain\Commerce\Subscription;
use App\Domain\Members\Member;
use App\Domain\Team\TeamActions;
use App\Domain\Team\TeamNotes;
use App\Notifications\CycleEnding;
use App\Notifications\TeamNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Minishlink\WebPush\VAPID;
use NotificationChannels\WebPush\WebPushChannel;

beforeEach(function () {
    installPlatform();
    Notification::fake();
    $keys = VAPID::createVapidKeys(); // fresh test keys each run; real keys live only in server settings
    config(['webpush.vapid.public_key' => $keys['publicKey'], 'webpush.vapid.private_key' => $keys['privateKey']]);
});

function subscribeDevice(Member $member, string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123')
{
    return test()->actingAs($member->user)->postJson('/push/subscriptions', [
        'endpoint' => $endpoint,
        'keys' => ['p256dh' => rtrim(strtr(base64_encode("\x04".random_bytes(64)), '+/', '-_'), '='), 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')],
        'contentEncoding' => 'aes128gcm',
    ]);
}

describe('installable app and phone notifications', function () {
    it('ships a manifest, icons, an offline page and a service worker that never caches member pages', function () {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);

        expect($manifest['display'])->toBe('standalone')->and($manifest['start_url'])->toStartWith('/dashboard')
            ->and(collect($manifest['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512')
            ->and(collect($manifest['icons'])->pluck('purpose')->all())->toContain('maskable');

        foreach ($manifest['icons'] as $icon) {
            expect(is_file(public_path(ltrim($icon['src'], '/'))))->toBeTrue($icon['src']);
        }

        $sw = (string) file_get_contents(public_path('sw.js'));
        expect($sw)->toContain("addEventListener('push'")->toContain("addEventListener('notificationclick'")->toContain('/offline.html')
            ->and(is_file(public_path('offline.html')))->toBeTrue();

        $this->get('/login')->assertSee('rel="manifest"', false)->assertSee('apple-touch-icon', false);
    });

    it('saves this device for phone notifications and sends alerts there as well', function () {
        $member = activeMember();

        subscribeDevice($member)->assertOk();
        expect($member->user->pushSubscriptions()->count())->toBe(1)
            ->and(app(AlertPreferences::class)->channels($member->user, AlertType::CYCLE_ENDING))->toContain(WebPushChannel::class);

        $message = (new CycleEnding(3, 'Jan 9, 2027'))->toWebPush($member->user)->toArray();
        expect($message['title'])->toBe('3 days left to buy Books this cycle')->and($message['data']['url'])->toEndWith('/books');

        $this->deleteJson('/push/subscriptions', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123'])->assertOk();
        expect(app(AlertPreferences::class)->channels($member->user->fresh(), AlertType::CYCLE_ENDING))->not->toContain(WebPushChannel::class);
    });

    it('only accepts real browser push services, and only when the keys are set', function () {
        $member = activeMember();

        subscribeDevice($member, 'https://attacker.example.com/collect')->assertJsonValidationErrors('endpoint');
        subscribeDevice($member, 'http://fcm.googleapis.com/fcm/send/x')->assertJsonValidationErrors('endpoint');
        subscribeDevice($member, 'https://web.push.apple.com/QGuQyavXutnMH')->assertOk();

        config(['webpush.vapid.public_key' => null]);
        subscribeDevice($member)->assertNotFound();
    });

    it('lets a member mute phone notifications per alert', function () {
        $member = activeMember();
        subscribeDevice($member);

        $this->post('/alerts/preference', ['type' => AlertType::COMMISSION_EARNED, 'channel' => 'push', 'on' => false])->assertSessionHasNoErrors();
        expect(app(AlertPreferences::class)->channels($member->user, AlertType::COMMISSION_EARNED))->toBe(['database']);
    });
});

describe('team follow-ups', function () {
    it('lists declined auto-ships, members about to go dormant, dormant members and new joins — never contact details', function () {
        [$me] = sponsorLine(1);
        $declined = activeMember($me, user: ['name' => 'Dee Clined']);
        $declined->subscription->forceFill(['status' => Subscription::PAST_DUE, 'next_retry_on' => now()->addDays(2)])->save();
        $ending = activeMember($me, autoship: false, user: ['name' => 'Eve Ending']);
        $ending->openCycle()->forceFill(['books_order_id' => null, 'ends_on' => now()->addDays(3)->toDateString()])->save();
        $sleeping = activeMember($me, user: ['name' => 'Dom Dormant']);
        $sleeping->forceFill(['status' => Member::STATUS_DORMANT, 'restart_deadline' => now()->addDays(20)->toDateString()])->save();

        $groups = app(TeamActions::class)->for($me);

        expect(collect($groups['autoship_failed'])->pluck('name')->all())->toBe(['Dee Clined'])
            ->and(collect($groups['near_dormant'])->pluck('name')->all())->toBe(['Eve Ending'])
            ->and($groups['near_dormant'][0]['detail'])->toContain('resets in 3 days')
            ->and(collect($groups['dormant'])->pluck('name')->all())->toBe(['Dom Dormant'])
            ->and(collect($groups['new_joins'])->pluck('name')->all())->toContain('Dee Clined', 'Eve Ending')
            ->and(app(TeamActions::class)->count($me))->toBe(3);

        $this->actingAs($me->user)->get('/team/follow-ups')->assertOk()
            ->assertInertia(fn ($page) => $page->component('team-follow-ups')->has('groups.autoship_failed', 1))
            ->assertDontSee($declined->user->email)->assertDontSee((string) $declined->user->phone_e164);
        $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('followUps', 3));
    });

    it('sends a one-tap note through the platform as an alert, with limits', function () {
        [$me] = sponsorLine(1);
        $downline = activeMember($me, user: ['name' => 'Ana Lopez']);

        $this->actingAs($me->user)->post("/team/{$downline->id}/note", ['reason' => 'autoship_failed', 'extra' => 'Call me if you need a hand.'])->assertSessionHasNoErrors();

        Notification::assertSentTo($downline->user, TeamNote::class, fn (TeamNote $n) => str_starts_with($n->text, 'Hi Ana,') && str_contains($n->text, 'Call me if you need a hand.'));
        expect(DB::table('team_notes')->where(['sender_member_id' => $me->id, 'recipient_member_id' => $downline->id])->count())->toBe(1);

        $this->post("/team/{$downline->id}/note", ['reason' => 'welcome'])->assertSessionHasErrors('note'); // once a day per person
        expect(app(TeamActions::class)->for($me)['new_joins'][0]['notedAt'])->not->toBeNull();
    });

    it('refuses notes outside your team and notes about money', function () {
        [$me] = sponsorLine(1);
        $stranger = activeMember();
        $downline = activeMember($me);

        $this->actingAs($me->user)->post("/team/{$stranger->id}/note", ['reason' => 'welcome'])->assertSessionHasErrors('note');
        $this->post("/team/{$downline->id}/note", ['reason' => 'welcome', 'extra' => 'You could make $5,000 a month!'])->assertSessionHasErrors('note');
        $this->post("/team/{$downline->id}/note", ['reason' => 'welcome', 'extra' => 'Financial freedom awaits'])->assertSessionHasErrors('note');
        Notification::assertNotSentTo($stranger->user, TeamNote::class);
    });

    it('caps notes per day', function () {
        config(['cng-team-notes.daily_limit' => 2]);
        [$me] = sponsorLine(1);
        $a = activeMember($me);
        $b = activeMember($me);
        $c = activeMember($me);
        $notes = app(TeamNotes::class);

        $notes->send($me, $a, 'welcome');
        $notes->send($me, $b, 'welcome');
        expect(fn () => $notes->send($me, $c, 'welcome'))->toThrow(InvalidArgumentException::class, 'limit');
    });
});
