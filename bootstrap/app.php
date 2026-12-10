<?php

use App\Http\Middleware\AdminIdleTimeout;
use App\Http\Middleware\EnsureAccountEnabled;
use App\Http\Middleware\EnsureMember;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrackSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            SetLocale::class,
            EnsureAccountEnabled::class,
            TrackSession::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias(['member' => EnsureMember::class, 'admin.idle' => AdminIdleTimeout::class]);

        // Signed-in users visiting guest-only pages (login, join) go to their home screen.
        $middleware->redirectUsersTo(fn () => route('dashboard'));

        // The sponsor cookie is read on the server only and holds a public member ID.
        $middleware->encryptCookies(except: ['cng_sponsor']);

        // Provider webhooks prove themselves with an HMAC signature instead of a CSRF token.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        // Provider webhooks are signed over the exact values sent: never trim or change them.
        $middleware->trimStrings(except: [fn ($request) => $request->is('webhooks/*')]);
        $middleware->convertEmptyStringsToNull(except: [fn ($request) => $request->is('webhooks/*')]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        Integration::handles($exceptions);
    })->create();
