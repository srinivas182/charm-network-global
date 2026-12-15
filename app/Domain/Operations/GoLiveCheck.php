<?php

declare(strict_types=1);

namespace App\Domain\Operations;

use App\Domain\Admin\StaffRole;
use App\Domain\Alerts\WebPushReady;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Payments\PaymentGateways;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Shopify\ShopifyOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Go-live readiness: everything that must be true before real members and real money.
 * Shown on A15 and run by `php artisan cng:go-live-check` in the cut-over runbook.
 */
final class GoLiveCheck
{
    public function __construct(
        private readonly IntegrationVault $vault,
        private readonly PaymentGateways $gateways,
        private readonly PayoutProviders $payouts,
    ) {}

    /** @return list<array{group: string, label: string, ok: bool, required: bool, detail: string}> */
    public function run(): array
    {
        $checks = [];
        $add = function (string $group, string $label, bool $ok, string $detail, bool $required = true) use (&$checks): void {
            $checks[] = compact('group', 'label', 'ok', 'required', 'detail');
        };

        // Server
        $add('Server', 'Production mode', app()->isProduction(), 'APP_ENV is "'.app()->environment().'". Set APP_ENV=production.');
        $add('Server', 'Debug pages off', ! config('app.debug'), 'APP_DEBUG must be false so errors never show code or settings.');
        $add('Server', 'Session cookies secure and encrypted', (bool) config('session.secure') && (bool) config('session.encrypt') && (bool) config('session.http_only'), 'Set SESSION_SECURE_COOKIE=true and SESSION_ENCRYPT=true so sign-in cookies only travel over https and cannot be read.');
        $add('Server', 'Secure address (https)', str_starts_with((string) config('app.url'), 'https://'), 'APP_URL is '.config('app.url').'.');
        $add('Server', 'Sessions and cache in Redis', config('session.driver') === 'redis' && config('cache.default') === 'redis', 'Session "'.config('session.driver').'", cache "'.config('cache.default').'". Redis lets several servers share them.');
        $add('Server', 'Queue in Redis', config('queue.default') === 'redis', 'Queue "'.config('queue.default').'". Payments, tax, printing and email run on the queue.');
        $add('Server', 'Queue worker running', $this->recent('heartbeat.queue', 5), $this->ago('heartbeat.queue', 'Start Horizon (php artisan horizon) under Supervisor.'));
        $add('Server', 'Scheduler running', $this->recent('heartbeat.scheduler', 5), $this->ago('heartbeat.scheduler', 'Add the cron line: * * * * * php artisan schedule:run.'));
        $add('Server', 'Test stand-ins off', ! config('cng.test_mode'), 'Pre-launch test mode is on: services without keys use test stand-ins ($0 tax, no printing, test cards, test payouts). Set CNG_TEST_MODE=false on the server.');
        $add('Server', 'Real sign-in codes by SMS', ! config('cng.test_sign_in'), 'Test mode is on: every code is 123456. Add the Twilio secrets and run Deploy with provision ticked.');
        $add('Server', 'Phone notification keys', WebPushReady::check(), 'Run php artisan webpush:vapid once and keep VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY in the server settings. Never change them after launch.', false);
        $add('Server', 'Error reporting', (string) config('sentry.dsn') !== '', 'Set SENTRY_LARAVEL_DSN so errors reach the team.', false);

        // People
        $owners = User::query()->whereHas('staffRole', fn ($q) => $q->where('slug', StaffRole::OWNER))->get();
        $add('People', 'Owner can sign in', $owners->contains(fn (User $u): bool => $u->phone_verified_at !== null && $u->disabled_at === null), 'At least one Owner with a verified mobile for sign-in codes.');
        $add('People', 'Comp plan in force', $this->planOk(), 'A comp plan version must be in force today.');

        // Money in and out
        $card = $this->gateways->chosen();
        $add('Providers', 'Card payments live ('.strtoupper($card).')', $this->live($card === 'stripe' ? Provider::Stripe : Provider::Nmi), 'Save and test the live keys, then Go live.');
        $payout = $this->payouts->chosen();
        $payoutProvider = $payout === 'payquicker' ? Provider::PayQuicker : Provider::Paymenture;
        $payoutReady = $this->live($payoutProvider) && $this->payouts->real($payout)->isReady();
        $add('Providers', 'Payouts live ('.ucfirst($payout).')', $payoutReady, 'Needs live keys and the provider\'s API connection (waiting for their API documentation).');

        foreach ([Provider::Avalara, Provider::Lulu, Provider::Shopify, Provider::Twilio, Provider::Email] as $p) {
            $add('Providers', $p->label().' live', $this->live($p), 'Save and test the live keys, then Go live.');
        }

        $add('Providers', 'Zendesk live', $this->live(Provider::Zendesk), 'Optional: without it, tickets stay on the platform.', false);
        $add('Providers', 'Mailchimp live', $this->live(Provider::Mailchimp), 'Optional: without it, no marketing emails are synced.', false);
        $add('Providers', 'AI help assistant live', $this->live(Provider::Ai), 'Optional: without it, the help assistant answers from member records and help articles only.', false);
        $add('Providers', 'Shopify orders arriving', ShopifyOrder::query()->where('created_at', '>', now()->subDays(7))->exists(), 'No Shopify order in the last 7 days. Place a test order after registering the webhooks.', false);

        return $checks;
    }

    public function ready(): bool
    {
        foreach ($this->run() as $check) {
            if ($check['required'] && ! $check['ok']) {
                return false;
            }
        }

        return true;
    }

    private function live(Provider $provider): bool
    {
        return $this->vault->mode($provider) === Mode::Live && $this->vault->configFor($provider, Mode::Live) !== null;
    }

    private function recent(string $key, int $minutes): bool
    {
        $at = Cache::get($key);

        return is_string($at) && CarbonImmutable::parse($at)->isAfter(now()->subMinutes($minutes));
    }

    private function ago(string $key, string $fix): string
    {
        $at = Cache::get($key);

        return is_string($at) ? 'Last seen '.CarbonImmutable::parse($at)->diffForHumans().'. '.$fix : 'Never seen. '.$fix;
    }

    private function planOk(): bool
    {
        try {
            app(CompPlanRepository::class)->current();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
