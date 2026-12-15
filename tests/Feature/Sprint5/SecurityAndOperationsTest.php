<?php

use App\Domain\Operations\GoLiveCheck;
use App\Domain\Operations\QueueHeartbeat;
use App\Domain\Security\SessionTracker;
use App\Domain\Security\UserSession;
use App\Http\Middleware\TrackSession;
use App\Support\Audit\AuditLogger;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

it('lists where a member is signed in and signs other sessions out', function () {
    $member = activeMember();
    $user = $member->user;
    $other = Str::random(40);
    app(SessionTracker::class)->touch($user, $other, '10.1.1.1', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Safari/604.1');

    $this->actingAs($user)->get('/security')->assertOk()->assertInertia(fn (Assert $p) => $p->component('security')
        ->has('sessions', 2)
        ->where('sessions.0.current', true)
        ->where('sessions.1.device', 'Safari on iPhone'));

    $this->post('/security/sessions')->assertSessionHasNoErrors();

    expect(UserSession::query()->where('session_hash', SessionTracker::hash($other))->value('revoked_at'))->not->toBeNull()
        ->and(app(SessionTracker::class)->isRevoked($other))->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'security.sessions_ended')->exists())->toBeTrue();

    // The other browser's next request signs it out.
    $request = Request::create('/dashboard');
    $session = app('session')->driver();
    $session->put('session-tracking-key', $other);
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);
    $response = app(TrackSession::class)->handle($request, fn () => response('should not reach'));
    expect($response->isRedirect(route('login')))->toBeTrue();
});

it('keeps tracking the same session after its ID changes at sign-in, so signing it out from elsewhere works (test observation)', function () {
    $user = activeMember()->user;
    $request = Request::create('/dashboard');
    $session = app('session')->driver();
    $session->start();
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);
    app(TrackSession::class)->handle($request, fn () => response('ok'));

    $session->migrate(true); // what sign-in and two-step checks do
    $key = SessionTracker::key($session);
    expect(UserSession::query()->where('session_hash', SessionTracker::hash($key))->exists())->toBeTrue();

    app(SessionTracker::class)->revoke($user, 'another-browser');
    $response = app(TrackSession::class)->handle($request, fn () => response('should not reach'));
    expect($response->isRedirect(route('login')))->toBeTrue();
});

it('signs staff out of the Super Admin after the idle limit, and records it', function () {
    config(['cng.admin_idle_minutes' => 30]);
    $this->actingAs(owner())->withSession(['admin-last-activity' => time() - 31 * 60])->get('/admin')->assertRedirect(route('login'));
    $this->assertGuest();
    expect(DB::table('audit_logs')->where('action', 'security.admin_idle_signout')->exists())->toBeTrue();

    $this->actingAs(owner())->withSession(['admin-last-activity' => time() - 60])->get('/admin')->assertOk();
});

it('searches and exports the audit log for those allowed, and logs the export', function () {
    $owner = owner();
    app(AuditLogger::class)->record('override.granted', 'platform', 'Hospital stay', ['member' => 42], $owner);
    app(AuditLogger::class)->record('payments.gateway_chosen', 'platform', 'Testing', [], $owner);

    $this->actingAs(staff('support'))->get('/admin/audit-log')->assertForbidden();
    $this->actingAs(staff('compliance'))->get('/admin/audit-log?group=override')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('admin/audit-log')
        ->has('entries.data', 1)
        ->where('entries.data.0.reason', 'Hospital stay')
        ->where('groups', fn ($g) => collect($g)->contains('payments')));

    $csv = $this->get('/admin/audit-log/export?q=Hospital')->assertOk()->streamedContent();
    expect($csv)->toContain('override.granted')->not->toContain('gateway_chosen')
        ->and(DB::table('audit_logs')->where('action', 'audit.exported')->exists())->toBeTrue();
});

it('reports go-live readiness: not ready in a test environment, ready items ticked', function () {
    Cache::put('heartbeat.scheduler', now()->toIso8601String());
    $checks = collect(app(GoLiveCheck::class)->run())->keyBy('label');

    expect(app(GoLiveCheck::class)->ready())->toBeFalse()
        ->and($checks['Production mode']['ok'])->toBeFalse()
        ->and($checks['Scheduler running']['ok'])->toBeTrue()
        ->and($checks['Comp plan in force']['ok'])->toBeTrue()
        ->and($checks['Zendesk live']['required'])->toBeFalse();

    $this->artisan('cng:go-live-check')->expectsOutputToContain('Not ready')->assertExitCode(1);
    $this->actingAs(owner())->get('/admin/integrations')->assertInertia(fn (Assert $p) => $p->has('readiness'));
});

it('proves the queue and scheduler are alive with heartbeats', function () {
    (new QueueHeartbeat)->handle();
    expect(Cache::get('heartbeat.queue'))->not->toBeNull();

    $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->description ?? $e->command);
    expect($events->filter()->implode(' '))->toContain('cng:daily')->toContain('cng:support-sync')->toContain('heartbeat');
});
