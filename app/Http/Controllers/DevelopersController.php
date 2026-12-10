<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Api\ApiScope;
use App\Domain\Api\ApiSpec;
use App\Domain\Webhooks\WebhookEvent;
use App\Domain\Webhooks\Webhooks;
use App\Http\Middleware\AuthenticateApiKey;
use Inertia\Inertia;
use Inertia\Response;

/** Public developer documentation for API v1 and webhooks (built from the same spec as openapi.json). */
final class DevelopersController
{
    public function __invoke(): Response
    {
        return Inertia::render('developers', [
            'base' => url('/api/v1'),
            'specUrl' => route('api.v1.spec'),
            'version' => Webhooks::VERSION,
            'perMinute' => AuthenticateApiKey::PER_MINUTE,
            'endpoints' => ApiSpec::endpoints(),
            'schemas' => ApiSpec::schemas(),
            'scopes' => collect(ApiScope::cases())->mapWithKeys(fn (ApiScope $s): array => [$s->value => $s->label()])->all(),
            'events' => collect(WebhookEvent::cases())->mapWithKeys(fn (WebhookEvent $e): array => [$e->value => $e->label()])->all(),
        ]);
    }
}
