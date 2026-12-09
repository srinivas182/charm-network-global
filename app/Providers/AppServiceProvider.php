<?php

namespace App\Providers;

use App\Domain\Admin\Capability;
use App\Domain\Members\SponsorResolver;
use App\Domain\Security\LogSmsVerifier;
use App\Domain\Security\SmsVerifier;
use App\Domain\Security\TwilioVerifySmsVerifier;
use App\Http\Auth\DeviceRecognizer;
use App\Models\User;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PlatformClock::class, fn (): PlatformClock => new PlatformClock((string) config('cng.timezone')));

        $this->app->singleton(SponsorResolver::class, fn (): SponsorResolver => new SponsorResolver((int) config('cng.root_member_id')));

        $this->app->singleton(LogSmsVerifier::class);

        $this->app->singleton(SmsVerifier::class, function ($app): SmsVerifier {
            if (config('services.twilio.driver') === 'twilio') {
                return new TwilioVerifySmsVerifier(
                    $app->make(Http::class),
                    (string) config('services.twilio.account_sid'),
                    (string) config('services.twilio.auth_token'),
                    (string) config('services.twilio.verify_service_sid'),
                );
            }

            if ($app->isProduction()) {
                throw new RuntimeException('Production must use Twilio Verify (TWILIO_DRIVER=twilio).');
            }

            return $app->make(LogSmsVerifier::class);
        });
    }

    public function boot(): void
    {
        // Dates are immutable everywhere, so a business date can never be changed by accident.
        Date::use(CarbonImmutable::class);

        // Fail loudly in development on lazy loading, silently discarded attributes and missing attributes.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Destructive commands (migrate:fresh, db:wipe ...) are blocked in production.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Super Admin area: any enabled staff user. Each screen also checks its own capability.
        Gate::define('access-admin', fn (User $user): bool => $user->isStaff());

        // A password reset forgets every trusted browser, so the next sign-in needs an SMS code.
        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            if ($event->user instanceof User) {
                app(DeviceRecognizer::class)->revokeTrust($event->user);
            }
        });

        foreach (Capability::cases() as $capability) {
            Gate::define($capability->value, fn (User $user): bool => $user->hasCapability($capability));
        }
    }
}
