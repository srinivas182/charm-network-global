<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Api\ApiKey;
use App\Domain\Api\ApiKeys;
use App\Domain\Api\ApiScope;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * API v1: a bearer key with the scope the route needs, 120 requests a minute per key, and every
 * call logged per key (A24). Usage: ->middleware('api.key:members.read').
 */
final class AuthenticateApiKey
{
    public const PER_MINUTE = 120;

    public function __construct(private readonly ApiKeys $keys) {}

    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        $request->headers->set('Accept', 'application/json');
        $key = $this->keys->find((string) $request->bearerToken());

        if ($key === null) {
            return self::error(401, 'unauthenticated', 'Send a valid, unexpired API key as "Authorization: Bearer cng_…".');
        }

        $limit = 'api-key:'.$key->id;
        if (RateLimiter::tooManyAttempts($limit, self::PER_MINUTE)) {
            $this->log($key, $request, 429, 0);

            return self::error(429, 'rate_limited', 'Too many requests. Try again in '.RateLimiter::availableIn($limit).' seconds.')
                ->header('Retry-After', (string) RateLimiter::availableIn($limit));
        }
        RateLimiter::hit($limit, 60);

        $needed = $scope === null ? null : ApiScope::tryFrom($scope);
        if ($needed !== null && ! $key->allows($needed)) {
            $this->log($key, $request, 403, 0);

            return self::error(403, 'forbidden', 'This key does not have the "'.$needed->value.'" permission.');
        }

        $request->attributes->set('api_key', $key);
        $response = $next($request);

        $key->forceFill(['last_used_at' => now()])->saveQuietly();
        $data = json_decode((string) $response->getContent(), true);
        $this->log($key, $request, $response->getStatusCode(), is_array($data) && is_array($data['data'] ?? null) && array_is_list($data['data']) ? count($data['data']) : 1);
        $response->headers->set('X-RateLimit-Limit', (string) self::PER_MINUTE);
        $response->headers->set('X-RateLimit-Remaining', (string) RateLimiter::remaining($limit, self::PER_MINUTE));

        return $response;
    }

    public static function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }

    private function log(ApiKey $key, Request $request, int $status, int $results): void
    {
        DB::table('api_requests')->insert([
            'api_key_id' => $key->id, 'method' => $request->method(), 'path' => mb_substr('/'.$request->path().($request->getQueryString() ? '?'.$request->getQueryString() : ''), 0, 200),
            'status' => $status, 'results' => $results, 'ip' => $request->ip(), 'created_at' => now(),
        ]);
    }
}
