<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Locale\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The member's language: their saved choice, else the language cookie (guests, join flow), else English. */
final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $locale = $user instanceof User ? $user->preferredLocale() : Locales::normalise(is_string($c = $request->cookie(Locales::COOKIE)) ? $c : null);
        app()->setLocale($locale);

        return $next($request);
    }
}
