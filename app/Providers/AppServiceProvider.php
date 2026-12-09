<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PlatformClock::class, fn (): PlatformClock => new PlatformClock((string) config('cng.timezone')));
    }

    public function boot(): void
    {
        // Dates are immutable everywhere, so a business date can never be changed by accident.
        Date::use(CarbonImmutable::class);

        // Fail loudly in development on lazy loading, silently discarded attributes and missing attributes.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Destructive commands (migrate:fresh, db:wipe ...) are blocked in production.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Temporary Super Admin gate until roles arrive in Sprint 1 (see config/cng.php).
        Gate::define('access-admin', fn (User $user): bool => in_array(
            strtolower($user->email),
            array_map('strtolower', (array) config('cng.bootstrap_admins')),
            true,
        ));
    }
}
