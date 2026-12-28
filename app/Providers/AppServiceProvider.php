<?php

namespace App\Providers;

use App\Domain\Admin\Capability;
use App\Domain\Commerce\FeeWallet;
use App\Domain\Commissions\LedgerFeeWallet;
use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Mail\EmailSettings;
use App\Domain\Members\SponsorResolver;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentGateways;
use App\Domain\Printing\FakePrint;
use App\Domain\Printing\LuluClient;
use App\Domain\Printing\PrintService;
use App\Domain\Security\LogSmsVerifier;
use App\Domain\Security\SmsVerifier;
use App\Domain\Security\TestCodeSmsVerifier;
use App\Domain\Security\TwilioCredentials;
use App\Domain\Security\TwilioVerifySmsVerifier;
use App\Domain\Settings\TimeZoneSetting;
use App\Domain\Tax\AvalaraTax;
use App\Domain\Tax\TaxService;
use App\Domain\Tax\ZeroTax;
use App\Http\Auth\DeviceRecognizer;
use App\Models\User;
use App\Support\Clock\PlatformClock;
use App\Support\TestMode;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The platform time zone is set by the Owner on A10 (falls back to config before install).
        $this->app->scoped(PlatformClock::class, fn ($app): PlatformClock => new PlatformClock($app->make(TimeZoneSetting::class)->current()));

        // Provider keys entered on A15. Resolved per request/job, so a key change applies at once.
        $this->app->scoped(IntegrationVault::class);

        // Each outside service uses CNG's saved keys. Until they are saved, a stand-in is used outside
        // production and in pre-launch test mode (TestMode); otherwise production refuses to fake.
        // New card payments use the gateway CNG chooses on A15 (NMI or Stripe).
        $this->app->bind(PaymentGateway::class, fn ($app): PaymentGateway => $app->make(PaymentGateways::class)->active());
        $this->app->bind(TaxService::class, fn ($app): TaxService => $this->provider($app, Provider::Avalara, AvalaraTax::class, ZeroTax::class));
        $this->app->bind(PrintService::class, fn ($app): PrintService => $this->provider($app, Provider::Lulu, LuluClient::class, FakePrint::class));

        // Annual-fee installments come from available commissions first (D12).
        $this->app->bind(FeeWallet::class, LedgerFeeWallet::class);

        $this->app->singleton(SponsorResolver::class, fn (): SponsorResolver => new SponsorResolver((int) config('cng.root_member_id')));

        $this->app->singleton(LogSmsVerifier::class);

        $this->app->scoped(SmsVerifier::class, function ($app): SmsVerifier {
            // Pre-launch test mode: the code is always 123456 (the go-live check fails while it is on).
            if (config('cng.test_sign_in')) {
                return new TestCodeSmsVerifier;
            }

            // Keys saved on A15 win; the server settings stay as the bootstrap so the Owner can always sign in.
            $saved = $app->make(IntegrationVault::class)->config(Provider::Twilio);

            if ($saved !== null) {
                [$user, $secret] = TwilioCredentials::for($saved);

                return new TwilioVerifySmsVerifier($app->make(Http::class), $user, $secret, $saved->get('verify_service_sid'));
            }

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

    /**
     * @template T of object
     *
     * @param  class-string<T>  $real
     * @param  class-string<T>  $standIn
     * @return T
     */
    private function provider(Application $app, Provider $provider, string $real, string $standIn): object
    {
        if ($app->make(IntegrationVault::class)->config($provider) !== null) {
            return $app->make($real);
        }

        if (! TestMode::standInsAllowed()) {
            throw IntegrationNotConfigured::for($provider);
        }

        return $app->make($standIn);
    }

    public function boot(): void
    {
        // Passwords: at least 10 characters with letters and numbers; in production also refused if
        // they appear in known data breaches (checked anonymously by hash prefix with Have I Been Pwned).
        Password::defaults(fn () => app()->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : Password::min(10)->letters()->numbers());

        // Email uses the provider saved on A15 when there is one.
        $this->app->resolving('mail.manager', fn ($manager, $app) => $app->make(EmailSettings::class)->apply());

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

        // Payment attempts have their own limit, separate from page views in the same flow.
        RateLimiter::for('confirm-code', fn (Request $request): Limit => Limit::perMinute(6)->by('confirm-code|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('integrations', fn (Request $request): Limit => Limit::perMinute(30)->by('integrations|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // Each named limiter counts on its own, so one busy screen never uses up another's allowance.
        $by = fn (string $name, Request $request): string => $name.'|'.($request->user()?->getAuthIdentifier() ?? $request->ip());
        RateLimiter::for('waitlist', fn (Request $request): Limit => Limit::perMinute(5)->by($by('waitlist', $request)));
        RateLimiter::for('assistant', fn (Request $request): Limit => Limit::perMinute(30)->by($by('assistant', $request)));
        RateLimiter::for('sponsor-lookup', fn (Request $request): Limit => Limit::perMinute(15)->by($by('sponsor-lookup', $request)));
        RateLimiter::for('help-ask', fn (Request $request): Limit => Limit::perMinute(20)->by($by('help-ask', $request)));
        RateLimiter::for('help-search', fn (Request $request): Limit => Limit::perMinute(60)->by($by('help-search', $request)));
        RateLimiter::for('help-handoff', fn (Request $request): Limit => Limit::perMinute(5)->by($by('help-handoff', $request)));
        RateLimiter::for('admin-api', fn (Request $request): Limit => Limit::perMinute(10)->by($by('admin-api', $request)));
        RateLimiter::for('checkout', fn (Request $request): Limit => Limit::perMinute(10)->by('checkout|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        foreach (Capability::cases() as $capability) {
            Gate::define($capability->value, fn (User $user): bool => $user->hasCapability($capability));
        }
    }
}
