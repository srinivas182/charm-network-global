<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Security\SessionTracker;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Keeps the session list current and signs out sessions ended from another device. */
final class TrackSession
{
    public function __construct(private readonly SessionTracker $tracker) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $request->hasSession()) {
            $key = SessionTracker::key($request->session());

            if ($this->tracker->isRevoked($key)) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('status', 'You were signed out from another device.');
            }

            $session = $request->session();

            if (time() - (int) $session->get('session-tracked-at', 0) >= SessionTracker::TOUCH_SECONDS
                && $this->tracker->touch($user, $key, $request->ip(), $request->userAgent())) {
                $session->put('session-tracked-at', time());
            }
        }

        return $next($request);
    }
}
