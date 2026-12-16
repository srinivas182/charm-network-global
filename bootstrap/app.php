<?php

use App\Domain\Integrations\IntegrationNotConfigured;
use App\Http\Middleware\AdminIdleTimeout;
use App\Http\Middleware\AuthenticateApiKey;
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
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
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

        $middleware->alias(['member' => EnsureMember::class, 'admin.idle' => AdminIdleTimeout::class, 'api.key' => AuthenticateApiKey::class]);

        // Signed-in users visiting guest-only pages (login, join) go to their home screen.
        $middleware->redirectUsersTo(fn () => route('dashboard'));

        // The sponsor cookie is read on the server only and holds a public member ID.
        $middleware->encryptCookies(except: ['cng_sponsor', 'cng_signed_out']);

        // Provider webhooks prove themselves with an HMAC signature instead of a CSRF token.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        // Provider webhooks are signed over the exact values sent: never trim or change them.
        $middleware->trimStrings(except: [fn ($request) => $request->is('webhooks/*')]);
        $middleware->convertEmptyStringsToNull(except: [fn ($request) => $request->is('webhooks/*')]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        Integration::handles($exceptions);
        // The API always answers in JSON, in its own error format.
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
        // A service whose keys are not saved yet (A15): say so plainly instead of a server error.
        // JSON callers (e.g. the checkout total) get a validation-style error; pages go back with it.
        $exceptions->render(function (IntegrationNotConfigured $e, $request) {
            report($e);
            $message = __('Checkout is not available yet: :reason', ['reason' => $e->getMessage()]);

            return $request->expectsJson() && ! $request->is('api/*')
                ? response()->json(['message' => $message, 'errors' => ['service' => [$message]]], 422)
                : ($request->is('api/*') ? null : back()->withErrors(['service' => $message]));
        });
        $exceptions->render(function (NotFoundHttpException $e, $request) {
            return $request->is('api/*') ? response()->json(['error' => ['code' => 'not_found', 'message' => 'No such endpoint or record.']], 404) : null;
        });
    })->create();
