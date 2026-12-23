<?php

use App\Domain\Alerts\AlertPreferences;
use App\Domain\Alerts\AlertType;
use App\Domain\Alerts\CycleAlerts;
use App\Domain\Growth\LinkVisits;
use App\Domain\Growth\OnboardingChecklist;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Marketing\Consent;
use App\Domain\Marketing\Consents;
use App\Models\User;
use App\Notifications\AlertNotification;
use App\Notifications\AutoshipUpcoming;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\CommissionEarned;
use App\Notifications\CycleEnding;
use App\Support\Clock\PlatformClock;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

/** Agreed to account texts at join, as the join flow records it. */
function agreeToTexts(User $user): void
{
    DB::table('agreement_acceptances')->insert(['user_id' => $user->id, 'document' => 'sms_consent', 'version' => '1', 'accepted_at' => now()]);
}

describe('alerts', function () {
    it('tells each upline what they earned, once per order, in the bell (email is the member\'s choice)', function () {
        [$top, $l1] = sponsorLine(2);
        Notification::fake(); // ignore the alerts from setting the line up
        activeMember($l1, user: ['name' => 'Ana Buyer']);

        Notification::assertSentToTimes($l1->user, CommissionEarned::class, 1);
        Notification::assertSentTo($l1->user, CommissionEarned::class, function (CommissionEarned $n, array $channels) {
            return $n->cents === 13333 && $n->buyer === 'Ana Buyer' && $n->what === 'Books order' && $channels === ['database'];
        });
        Notification::assertSentTo($top->user, CommissionEarned::class, fn (CommissionEarned $n) => $n->cents === 1333);
    });

    it('lets a member choose channels, but always emails charges and failed payments', function () {
        $member = activeMember();
        $prefs = app(AlertPreferences::class);

        $this->actingAs($member->user)->post('/alerts/preference', ['type' => AlertType::TEAM_JOINED, 'channel' => 'email', 'on' => false])->assertSessionHasNoErrors();
        expect($prefs->channels($member->user, AlertType::TEAM_JOINED))->toBe(['database']);
        $this->post('/alerts/preference', ['type' => AlertType::COMMISSION_EARNED, 'channel' => 'email', 'on' => true])->assertSessionHasNoErrors();
        expect($prefs->channels($member->user, AlertType::COMMISSION_EARNED))->toBe(['database', 'mail']);

        $this->post('/alerts/preference', ['type' => AlertType::PAYMENT_DECLINED, 'channel' => 'email', 'on' => false])->assertSessionHasErrors('alerts');
        expect($prefs->channels($member->user, AlertType::PAYMENT_DECLINED))->toContain('mail');

        $this->post('/alerts/preference', ['type' => AlertType::TEAM_JOINED, 'channel' => 'sms', 'on' => true])->assertSessionHasErrors('alerts');
    });

    it('texts only members who agreed to account texts, and STOP turns every text off', function () {
        $member = activeMember();
        $user = $member->user;
        $prefs = app(AlertPreferences::class);
        expect($prefs->textsAllowed($user))->toBeFalse();

        agreeToTexts($user);
        expect($prefs->textsAllowed($user))->toBeTrue()
            ->and($prefs->channels($user, AlertType::PAYMENT_DECLINED))->toContain(SmsChannel::class);

        $prefs->set($user, AlertType::TEAM_JOINED, 'sms', true);
        app(Consents::class)->inboundText((string) $user->phone_e164, 'STOP');

        expect($prefs->textsAllowed($user->fresh()))->toBeFalse()
            ->and($prefs->channels($user->fresh(), AlertType::TEAM_JOINED))->not->toContain(SmsChannel::class)
            ->and(Consent::query()->where(['user_id' => $user->id, 'channel' => 'sms_alerts', 'granted' => false])->exists())->toBeTrue();
    });

    it('turns account texts on and off from D13, with a consent record and an audit entry', function () {
        $member = activeMember();

        $this->actingAs($member->user)->post('/alerts/texts', ['on' => true])->assertSessionHasNoErrors();
        expect(app(AlertPreferences::class)->textsAllowed($member->user))->toBeTrue()
            ->and(Consent::query()->where(['user_id' => $member->user_id, 'channel' => 'sms_alerts'])->latest('id')->value('wording'))->toBe(AlertPreferences::TEXTS_WORDING);

        $this->post('/alerts/texts', ['on' => false])->assertSessionHasNoErrors();
        expect(app(AlertPreferences::class)->textsAllowed($member->user))->toBeFalse()
            ->and(DB::table('audit_logs')->where('action', 'alerts.texts_off')->exists())->toBeTrue();
    });

    it('sends a text through the Twilio Messaging Service when one is saved, and skips it when not', function () {
        Notification::swap(new ChannelManager(app()));
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201)]);
        $member = activeMember();
        agreeToTexts($member->user);
        app(AlertPreferences::class)->set($member->user, AlertType::AUTOSHIP_UPCOMING, 'sms', true);

        $member->user->notify(new AutoshipUpcoming('Jan 5, 2027', 'Visa ending 1111'));
        Http::assertNothingSent();

        app(IntegrationVault::class)->save(Provider::Twilio, Mode::Sandbox, ['account_sid' => 'AC123', 'auth_token' => 'secret-token', 'verify_service_sid' => 'VA1', 'messaging_service_sid' => 'MG1'], owner());
        $member->user->notify(new AutoshipUpcoming('Jan 5, 2027', 'Visa ending 1111'));

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/Accounts/AC123/Messages.json')
            && $r['MessagingServiceSid'] === 'MG1' && $r['To'] === $member->user->phone_e164 && str_contains($r['Body'], 'Auto-ship renews on Jan 5, 2027'));
        expect($member->user->notifications()->where('type', AutoshipUpcoming::class)->count())->toBe(2);
    });

    it('warns three days before a cycle resets with no Books and no auto-ship, once', function () {
        $member = activeMember(autoship: false);
        $covered = activeMember();
        $cycle = $member->openCycle();
        $cycle->forceFill(['books_order_id' => null])->save();
        $covered->openCycle()->forceFill(['books_order_id' => null])->save();
        Notification::fake();

        $today = $cycle->ends_on->subDays(3);
        expect(app(CycleAlerts::class)->send($today))->toBe(1);
        Notification::assertSentTo($member->user, CycleEnding::class, fn (CycleEnding $n) => $n->daysLeft === 3);
        Notification::assertNotSentTo($covered->user, CycleEnding::class);
        expect(app(CycleAlerts::class)->send($today->addDay()))->toBe(0);
    });

    it('shows alerts under the bell and marks them read when opened', function () {
        $member = activeMember();
        Notification::swap(new ChannelManager(app()));
        $member->user->notify(new CycleEnding(3, 'Jan 9, 2027'));

        $this->actingAs($member->user)->get('/dashboard')->assertInertia(fn ($page) => $page->where('unreadAlerts', 1));
        $this->get('/notifications')->assertInertia(fn ($page) => $page->component('notifications')->where('items.0.title', '3 days left to buy Books this cycle'));
        expect($member->user->unreadNotifications()->count())->toBe(0);
    });

    it('turns every existing member notice into an alert', function () {
        foreach (glob(app_path('Notifications/*.php')) as $file) {
            $class = 'App\\Notifications\\'.basename($file, '.php');
            // ResumeJoinLink and SiteLeadAutoReply go to visitors, not members. ConfirmNewEmail and ContactChanged
            // (Sprint 24d) are security emails that must reach an address, like NewDeviceSignIn. RetailReceipt
            // (Sprint 25c) goes to a retail customer, not a member.
            if (in_array(basename($file, '.php'), ['AlertNotification', 'NewDeviceSignIn', 'ResumeJoinLink', 'SiteLeadAutoReply', 'MarketOpened', 'ConfirmNewEmail', 'ContactChanged', 'RetailReceipt'], true)) {
                continue;
            }
            expect(is_subclass_of($class, AlertNotification::class))->toBeTrue($class);
        }
    });
});

describe('getting started and sharing', function () {
    it('walks a new member through what to do next', function () {
        $member = activeMember(autoship: false);
        $steps = collect(app(OnboardingChecklist::class)->for($member))->keyBy('key');

        expect($steps['phone']['done'])->toBeTrue()
            ->and($steps['books']['done'])->toBeTrue()
            ->and($steps['autoship']['done'])->toBeFalse()
            ->and($steps['share']['done'])->toBeFalse()
            ->and($steps['tax']['done'])->toBeFalse()
            ->and($steps['payout']['done'])->toBeFalse();

        $this->get('/'.$member->linkSlug());
        expect(collect(app(OnboardingChecklist::class)->for($member))->firstWhere('key', 'share')['done'])->toBeTrue();

        $this->actingAs($member->user)->get('/dashboard')->assertInertia(fn ($page) => $page->has('checklist')->where('checklist.0.key', 'phone'));
    });

    it('counts each new visitor to a personal link once, keeping no visitor data', function () {
        $member = makeMember(username: 'jane');

        $this->get('/jane')->assertOk();
        $this->get('/jane')->assertOk(); // same browser: the sponsor cookie is remembered
        $this->withUnencryptedCookie('cng_sponsor', (string) $member->id)->get('/jane');
        $this->withUnencryptedCookie('cng_sponsor', '')->get('/jane');

        $today = app(PlatformClock::class)->today()->toDateString();
        expect(DB::table('link_visits')->where(['member_id' => $member->id, 'day' => $today])->value('visits'))->toBeGreaterThanOrEqual(2)
            ->and(app(LinkVisits::class)->totals($member->id)['visits'])->toBeGreaterThanOrEqual(2)
            ->and(array_keys((array) DB::table('link_visits')->first()))->toBe(['member_id', 'day', 'visits']);
    });

    it('gives a share page with the link, the shop link and messages that make no income claims', function () {
        $member = activeMember(user: ['name' => 'Jane Smith']);
        makeMember($member);

        $this->actingAs($member->user)->get('/share')->assertOk()->assertInertia(fn ($page) => $page->component('share')
            ->where('link', url('/'.$member->linkSlug()))
            ->where('messages.0.text', fn ($t) => str_contains($t, 'Jane') && str_contains($t, url('/'.$member->linkSlug())))
            ->where('totals.joins', 1)
            ->has('weekly', 8));

        foreach (config('cng-share.messages') as $m) {
            expect($m['text'])->toContain('{link}')->not->toMatch('/\$|income|earn|money|rich|financial freedom/i');
        }
    });

    it('keeps the share page and alerts to members', function () {
        $this->actingAs(staff())->get('/share')->assertRedirect();
        $this->get('/notifications')->assertRedirect();
    });
});
