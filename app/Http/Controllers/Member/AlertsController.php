<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Alerts\AlertPreferences;
use App\Domain\Alerts\AlertType;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** The alerts bell (in-app notifications) and the member's choice of how each alert reaches them. */
final class AlertsController
{
    use CurrentMember;

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $items = $user->notifications()->latest()->limit(50)->get()->map(fn (DatabaseNotification $n): array => [
            'id' => $n->id,
            'type' => (string) data_get($n->data, 'type', ''),
            'title' => (string) data_get($n->data, 'title', ''),
            'body' => (string) data_get($n->data, 'body', ''),
            'url' => (string) data_get($n->data, 'url', '/dashboard'),
            'read' => $n->read_at !== null,
            'at' => $n->created_at?->toIso8601String(),
        ])->all();
        $user->unreadNotifications()->update(['read_at' => now()]);

        return Inertia::render('notifications', ['items' => $items]);
    }

    public function preference(Request $request, AlertPreferences $prefs): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(AlertType::ALL))],
            'channel' => ['required', Rule::in(['email', 'sms', 'push'])],
            'on' => ['required', 'boolean'],
        ]);

        try {
            $prefs->set($this->user($request), (string) $data['type'], (string) $data['channel'], (bool) $data['on']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['alerts' => $e->getMessage()]);
        }

        return back()->with('status', __('Alert choice saved.'));
    }

    public function texts(Request $request, AlertPreferences $prefs, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $user = $this->user($request);

        if ($data['on'] && ($user->phone_e164 === null || $user->phone_verified_at === null)) {
            throw ValidationException::withMessages(['alerts' => __('Verify your mobile number first (Settings → Profile).')]);
        }

        $data['on'] ? $prefs->allowTexts($user, true, $request->ip()) : $prefs->stopTexts($user, 'settings', $request->ip());
        $audit->record($data['on'] ? 'alerts.texts_on' : 'alerts.texts_off', $user, 'Member changed account texts on D13', ['channel' => AlertPreferences::SMS_ALERTS], $user);

        return back()->with('status', $data['on'] ? __('Account texts are on. Choose which alerts to text you below.') : __('Account texts are off.'));
    }
}
