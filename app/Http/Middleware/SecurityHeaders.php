<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers on every web response.
 *
 * CSP allows only our own origin plus the Vite dev server locally and Google
 * Fonts for the Inter font. Payment card fields (NMI Collect.js) and Sentry are
 * added when those integrations land.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // A fresh nonce per response: Vite adds it to the script tags it writes, so the policy
        // can refuse every other inline script (the main protection against injected scripts).
        Vite::useCspNonce();

        /** @var Response $response */
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(self)');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->contentSecurityPolicy());
        }

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        $dev = Vite::isRunningHot() ? ' '.$this->viteOrigin() : '';
        $devWs = $dev === '' ? '' : ' '.str_replace('http', 'ws', trim($dev));

        return implode('; ', [
            "default-src 'self'",
            // secure.nmi.com: NMI Collect.js secure card fields (card numbers never touch CNG's servers).
            // js.stripe.com: Stripe Elements, used when CNG chooses Stripe for card payments.
            "script-src 'self' 'nonce-".Vite::cspNonce()."' https://secure.nmi.com https://js.stripe.com{$dev}",
            'frame-src https://secure.nmi.com https://js.stripe.com https://hooks.stripe.com',
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net{$dev}",
            "font-src 'self' https://fonts.bunny.net data:",
            "img-src 'self' data: blob:",
            "connect-src 'self' https://secure.nmi.com https://api.stripe.com{$dev}{$devWs}",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]);
    }

    private function viteOrigin(): string
    {
        $path = public_path('hot');
        $hot = is_file($path) ? file_get_contents($path) : false;

        return is_string($hot) ? rtrim(trim($hot), '/') : '';
    }
}
