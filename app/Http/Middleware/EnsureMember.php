<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Member back-office pages need a member record; staff-only users go to the Super Admin area. */
final class EnsureMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->member === null) {
            return $user->isStaff() ? redirect()->route('admin.overview') : abort(403, 'This account is not a member account.');
        }

        return $next($request);
    }
}
