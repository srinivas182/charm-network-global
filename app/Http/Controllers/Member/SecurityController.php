<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Alerts\AlertPreferences;
use App\Domain\Alerts\WebPushReady;
use App\Domain\Marketing\Consent;
use App\Domain\Marketing\Consents;
use App\Domain\Members\MembershipCancellation;
use App\Domain\Privacy\PrivacyRequest;
use App\Domain\Privacy\PrivacyRequests;
use App\Domain\Security\DeviceName;
use App\Domain\Security\SessionTracker;
use App\Domain\Security\TwoFactorService;
use App\Http\Auth\SignInFlow;
use App\Http\Auth\StepUpCode;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * D13 · Security & privacy: where you are signed in, recent security events, marketing
 * choices (texts and email), and requests for a copy of your data or its deletion.
 * Also open to staff (Settings → Security), who have no member record.
 */
final class SecurityController
{
    use CurrentMember;

    private const EVENTS = [
        'security.signed_in' => 'Signed in',
        'security.sessions_ended' => 'Signed out other devices',
        'security.recovery_code_used' => 'Used a recovery code',
        'security.recovery_codes_created' => 'Created new recovery codes',
        'security.admin_idle_signout' => 'Signed out after inactivity',
        'payouts.account_linked' => 'Changed payout account',
        'consent.granted' => 'Turned on marketing',
        'consent.revoked' => 'Turned off marketing',
        'alerts.texts_on' => 'Turned on account texts',
        'alerts.texts_off' => 'Turned off account texts',
        'privacy.requested' => 'Asked for a data request',
        'privacy.export_downloaded' => 'Downloaded your data',
    ];

    public function show(Request $request, SessionTracker $sessions, Consents $consents, AlertPreferences $alerts): Response
    {
        $user = $this->user($request);

        return Inertia::render('security', [
            'isMember' => $user->member !== null,
            'cancelMembership' => $user->member === null ? null : app(MembershipCancellation::class)->offer($user->member),
            'sessions' => $sessions->list($user, SessionTracker::key($request->session())),
            'events' => AuditLog::query()->where('actor_id', $user->id)->whereIn('action', array_keys(self::EVENTS))->latest('id')->limit(15)->get()
                ->map(fn (AuditLog $e): array => [
                    'id' => $e->id,
                    'what' => self::EVENTS[$e->action] ?? $e->action,
                    'device' => $e->user_agent === null ? null : DeviceName::from($e->user_agent),
                    'ip' => $e->ip,
                    'newDevice' => (bool) ($e->meta['new_device'] ?? false),
                    'at' => $e->created_at->toIso8601String(),
                ])->all(),
            'consents' => $consents->summary($user),
            'wording' => Consents::WORDING,
            'hasPhone' => $user->phone_e164 !== null,
            'alerts' => $user->member === null ? null : [
                'types' => $alerts->for($user),
                'texts' => $alerts->textsAllowed($user),
                'phoneVerified' => $user->phone_verified_at !== null,
                'textsWording' => AlertPreferences::TEXTS_WORDING,
                'push' => WebPushReady::check(),
                'vapidKey' => WebPushReady::check() ? (string) config('webpush.vapid.public_key') : null,
            ],
            'requests' => PrivacyRequest::query()->where('user_id', $user->id)->latest('id')->limit(10)->get()->map(fn (PrivacyRequest $r): array => [
                'id' => $r->id,
                'reference' => $r->reference,
                'type' => $r->type,
                'status' => $r->status,
                'dueOn' => $r->deadline()->toDateString(),
                'response' => $r->response,
                'downloadable' => $r->downloadable(),
                'expiresAt' => $r->file_expires_at?->toIso8601String(),
                'at' => $r->created_at?->toIso8601String(),
            ])->all(),
            'stepUpEndpoint' => $user->member !== null ? '/account/confirm-code' : '/admin/confirm-code',
            'recoveryCodes' => [
                'left' => count($user->two_factor_recovery_codes ?? []),
                'new' => $request->session()->get('new_recovery_codes'),
            ],
        ]);
    }

    /** Sprint 24d · A new member cancels within 3 business days: full refund of the join order, account closed. */
    public function cancelMembership(Request $request, StepUpCode $stepUp, MembershipCancellation $cancellation): RedirectResponse
    {
        $user = $this->user($request);
        $member = $user->member ?? abort(404);
        $data = $request->validate(['code' => ['required', 'string', 'max:12'], 'confirm' => ['accepted']]);
        $stepUp->verify($user, (string) $data['code']);

        try {
            $refund = $cancellation->cancel($member);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['cancel' => $e->getMessage()]);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', __('Your membership is cancelled and :amount is being refunded to your card. Your bank decides how soon it shows on your statement.', ['amount' => $refund->format()]));
    }

    /**
     * New one-time recovery codes for signing in without the phone (test observation: members had none).
     * Needs the current password; replaces any old codes; shown once.
     */
    public function recoveryCodes(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']], ['password.current_password' => __('That password is not right.')]);
        $user = $this->user($request);
        $codes = TwoFactorService::newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes['hashed']])->save();
        $audit->record('security.recovery_codes_created', $user, null, ['count' => count($codes['plain'])], $user);
        $request->session()->flash('new_recovery_codes', $codes['plain']);

        return back()->with('status', __('New recovery codes created. Save them now: they are shown only once.'));
    }

    public function endSessions(Request $request, SessionTracker $sessions): RedirectResponse
    {
        $data = $request->validate(['session' => ['nullable', 'integer'], 'everywhere' => ['nullable', 'boolean']]);

        // Tester round 24 Dec: "sign out of all devices" can include this one too.
        if ((bool) ($data['everywhere'] ?? false)) {
            $sessions->revoke($this->user($request), SessionTracker::key($request->session()), includingThis: true);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            Cookie::queue(Cookie::make(SignInFlow::SIGNED_OUT_COOKIE, '1', 60 * 24, httpOnly: true, sameSite: 'lax'));

            return redirect()->route('login')->with('status', __('You are signed out everywhere, including this device.'));
        }

        $count = $sessions->revoke($this->user($request), SessionTracker::key($request->session()), isset($data['session']) ? (int) $data['session'] : null);

        return back()->with('status', $count === 0 ? 'No other sessions to sign out.' : "Signed out {$count} other session(s).");
    }

    public function consent(Request $request, Consents $consents): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(Consent::CHANNELS)],
            'granted' => ['required', 'boolean'],
        ]);
        $user = $this->user($request);

        try {
            $consents->set($user, (string) $data['channel'], (bool) $data['granted'], 'settings', ['ip' => $request->ip(), 'user_agent' => $request->userAgent(), 'actor' => $user]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['channel' => $e->getMessage()]);
        }

        return back()->with('status', $data['granted'] ? 'Saved. Thank you for staying in touch.' : 'Saved. You will not get these messages any more.');
    }

    public function privacy(Request $request, PrivacyRequests $requests, StepUpCode $stepUp): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in([PrivacyRequest::EXPORT, PrivacyRequest::DELETE])],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $this->user($request);
        $stepUp->verify($user, (string) $data['code']);

        try {
            $req = $requests->open($user, (string) $data['type'], 'sms_code');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['type' => $e->getMessage()]);
        }

        return back()->with('status', $req->type === PrivacyRequest::EXPORT
            ? 'Your data is ready to download below.'
            : "Deletion request {$req->reference} received. We will reply by {$req->deadline()->toFormattedDateString()}.");
    }

    public function download(Request $request, PrivacyRequest $privacyRequest, PrivacyRequests $requests): HttpResponse
    {
        $user = $this->user($request);
        abort_unless($privacyRequest->user_id === $user->id, 404);

        try {
            $json = $requests->download($privacyRequest, $user);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['type' => $e->getMessage()]);
        }

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="cng-my-data-'.$privacyRequest->reference.'.json"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
