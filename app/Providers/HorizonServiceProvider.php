<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Only Super Admin users may open the queue dashboard (/horizon) outside local.
     * Uses the same 'access-admin' gate as the Super Admin back office.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn ($user = null): bool => $user !== null && Gate::forUser($user)->allows('access-admin'));
    }
}
