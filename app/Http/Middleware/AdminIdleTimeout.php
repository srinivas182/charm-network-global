<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs staff out of the Super Admin after a period without activity (config cng.admin_idle_minutes). */
final class AdminIdleTimeout
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $limit = (int) config('cng.admin_idle_minutes', 30) * 60;
        $last = (int) $request->session()->get('admin-last-activity', time());

        if ($limit > 0 && time() - $last > $limit) {
            $user = $request->user();
            $this->audit->record('security.admin_idle_signout', $user instanceof User ? $user : null, actor: $user);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'For security you were signed out after '.config('cng.admin_idle_minutes').' minutes without activity.');
        }

        $request->session()->put('admin-last-activity', time());

        return $next($request);
    }
}
