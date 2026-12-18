<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Mail\EmailSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new email verification notification.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user() ?? abort(401);

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        // Say so honestly when no email can be sent yet (test observation: it said "sent").
        if (! app(EmailSettings::class)->canSend()) {
            return back()->with('status', __('Could not send the email: email is not connected on the platform yet. Staff connect it in Super Admin → Integrations → Email.'));
        }

        $user->sendEmailVerificationNotification();

        return back()->with('status', 'verification-link-sent');
    }
}
