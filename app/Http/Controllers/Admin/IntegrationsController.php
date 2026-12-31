<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Commerce\Fulfilment;
use App\Domain\Commerce\Order;
use App\Domain\Integrations\IntegrationCatalog;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Mode;
use App\Domain\Integrations\Provider;
use App\Domain\Marketing\MailchimpClient;
use App\Domain\Operations\GoLiveCheck;
use App\Domain\Payments\PaymentGateways;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Printing\LuluClient;
use App\Domain\Shopify\ShopifyClient;
use App\Domain\Shopify\ShopifyCustomers;
use App\Http\Auth\StepUpCode;
use App\Jobs\CommitOrderTax;
use App\Jobs\SendOrderToPrinter;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Idempotency\WebhookEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * A15 · Integrations: set up each provider with its guide, test it, go live, and watch
 * recent events. Saved secrets are never sent to the browser.
 */
final class IntegrationsController
{
    public function __construct(private readonly IntegrationVault $vault, private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        $providers = array_map(fn (Provider $p): array => $this->vault->summary($p) + [
            'fieldDefs' => array_map(fn ($f): array => $f->toArray(), IntegrationCatalog::fields($p)),
            'guide' => IntegrationCatalog::guide($p),
            'webhooks' => array_map(fn (array $w): array => $w + ['url' => $this->webhookUrl($w)], IntegrationCatalog::webhooks($p)),
        ], Provider::cases());

        $gateways = app(PaymentGateways::class);

        return Inertia::render('admin/integrations', [
            'providers' => $providers,
            'choices' => [
                'cardGateway' => $gateways->chosen(),
                'payoutProvider' => app(PayoutProviders::class)->chosen(),
            ],
            'shopifyScript' => IntegrationCatalog::shopifyScript(),
            'readiness' => app(GoLiveCheck::class)->run(),
            'canManage' => Gate::allows('integrations.manage'),
            'events' => WebhookEvent::query()->latest('id')->limit(25)->get(['id', 'provider', 'type', 'status', 'attempts', 'last_error', 'created_at'])
                ->map(fn (WebhookEvent $e): array => [
                    'id' => $e->id,
                    'provider' => $e->provider,
                    'type' => $e->type,
                    'status' => $e->status,
                    'attempts' => $e->attempts,
                    'error' => $e->last_error,
                    'at' => $e->created_at?->toIso8601String(),
                ])->all(),
            'problems' => [
                'printProblems' => Fulfilment::query()->where('status', Fulfilment::PROBLEM)->count(),
                'taxFailed' => Order::query()->where('tax_status', 'failed')->count(),
                'failedJobs' => DB::table('failed_jobs')->count(),
                'failedEvents' => WebhookEvent::query()->where('status', WebhookEvent::STATUS_FAILED)->count(),
            ],
        ]);
    }

    public function save(Request $request, string $provider, string $mode, StepUpCode $stepUp): RedirectResponse
    {
        [$provider, $mode] = $this->resolve($provider, $mode);
        $user = $this->user($request);

        $rules = ['code' => ['nullable', 'string', 'max:12']];
        $messages = [];
        foreach (IntegrationCatalog::fields($provider) as $field) {
            $rules["values.{$field->key}"] = ['nullable', 'string', 'max:500', ...($field->pattern !== null ? ['regex:'.$field->pattern] : [])];
            if ($field->pattern !== null) {
                $messages["values.{$field->key}.regex"] = $field->patternHint;
            }
        }
        $data = $request->validate($rules, $messages);

        // Changing the live keys that are in use needs a fresh SMS code.
        if ($mode === Mode::Live && $this->vault->mode($provider) === Mode::Live) {
            $stepUp->verify($user, $data['code'] ?? null);
        }

        $changed = $this->vault->save($provider, $mode, (array) ($data['values'] ?? []), $user);

        if ($provider === Provider::Email && $changed !== []) {
            Artisan::call('queue:restart'); // workers pick up the new email settings
        }

        return back()->with('status', $changed === [] ? 'Nothing changed.' : 'Saved. Now select Test connection.');
    }

    public function test(Request $request, string $provider, string $mode): RedirectResponse
    {
        [$provider, $mode] = $this->resolve($provider, $mode);
        $result = $this->vault->test($provider, $mode, $this->user($request));

        return back()->with('status', ($result->passed ? 'Connected: ' : 'Not connected: ').$result->message);
    }

    public function switchMode(Request $request, string $provider, StepUpCode $stepUp): RedirectResponse
    {
        [$provider] = $this->resolve($provider, Mode::Sandbox->value);
        $data = $request->validate([
            'mode' => ['required', Rule::enum(Mode::class)],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $this->user($request);
        $stepUp->verify($user, $data['code']);

        try {
            $data['mode'] === Mode::Live->value
                ? $this->vault->goLive($provider, $user, $data['reason'])
                : $this->vault->useSandbox($provider, $user, $data['reason']);
        } catch (LogicException $e) {
            throw ValidationException::withMessages(['mode' => $e->getMessage()]);
        }

        return back()->with('status', $provider->label().' now uses the '.$data['mode'].' keys.');
    }

    public function registerWebhooks(Request $request, string $provider): RedirectResponse
    {
        [$provider] = $this->resolve($provider, Mode::Sandbox->value);

        $missing = [];
        $reasons = [];

        try {
            if ($provider === Provider::Shopify) {
                $result = app(ShopifyClient::class)->registerWebhooks(route('webhooks.shopify'));
                $missing = $result['missing'];
                $reasons = $result['reasons'];
                // 29i: with the connection confirmed, set up members' store accounts and codes now, not at the next hourly run.
                app(ShopifyCustomers::class)->queueDue();
            } elseif ($provider === Provider::Lulu) {
                app(LuluClient::class)->registerWebhook(route('webhooks.lulu'));
            } else {
                throw new RuntimeException('This provider does not use webhooks.');
            }
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['webhooks' => $e->getMessage()]);
        }

        $this->audit->record('integration.webhooks_registered', $provider->value, null, ['missing' => $missing, 'reasons' => $reasons], $this->user($request));

        // Sprint 29g · fill in packages for recent orders synced before tracking was switched on (queued).
        if ($provider === Provider::Shopify && $missing === []) {
            Artisan::queue('cng:shopify-reconcile', ['--days' => 60]);
        }

        if ($missing !== []) {
            $said = $reasons === [] ? '' : ' Shopify said: “'.array_values($reasons)[0].'”.';

            return back()->with('status', 'Order updates registered. Package tracking is not on yet.'.$said.' Select Test connection to see which access scopes the store has granted. If read_fulfillments is missing, add it to the app in dev.shopify.com (step 2), release, approve the update in Shopify admin (Settings → Apps → CNG Platform), then select Register webhooks again.');
        }

        return back()->with('status', 'Webhooks registered. '.$provider->label().' will now send updates.'.($provider === Provider::Shopify ? ' Packages for the last 60 days are being filled in.' : ''));
    }

    /** Chooses which gateway takes new card payments, or which provider sends payouts. */
    public function choose(Request $request, StepUpCode $stepUp): RedirectResponse
    {
        $data = $request->validate([
            'what' => ['required', Rule::in(['card_gateway', 'payout_provider'])],
            'value' => ['required', 'string', 'max:20'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $this->user($request);
        $stepUp->verify($user, $data['code']);

        try {
            $data['what'] === 'card_gateway'
                ? app(PaymentGateways::class)->choose((string) $data['value'], (string) $data['reason'], $user)
                : app(PayoutProviders::class)->choose((string) $data['value'], (string) $data['reason'], $user);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['value' => $e->getMessage()]);
        }

        return back()->with('status', $data['what'] === 'card_gateway' ? 'New card payments now use '.strtoupper((string) $data['value']).'. Saved cards keep renewing with their own gateway.' : 'Payouts now go through '.ucfirst((string) $data['value']).'.');
    }

    /** Re-runs work that failed once the cause is fixed. Retrying never creates duplicates. */
    public function retry(Request $request): RedirectResponse
    {
        $prints = Fulfilment::query()->where('status', Fulfilment::PROBLEM)->whereNull('lulu_job_id')->pluck('order_id');
        $prints->each(fn (int $id) => SendOrderToPrinter::dispatch($id));

        $taxes = Order::query()->where('tax_status', 'failed')->pluck('id');
        $taxes->each(fn (int $id) => CommitOrderTax::dispatch($id));

        Artisan::call('queue:retry', ['id' => ['all']]);

        $this->audit->record('integration.retry_failed', 'integrations', null, ['prints' => $prints->count(), 'tax' => $taxes->count()], $this->user($request));

        return back()->with('status', "Retrying {$prints->count()} print job(s), {$taxes->count()} tax record(s) and any failed background jobs.");
    }

    /** @return array{0: Provider, 1: Mode} */
    private function resolve(string $provider, string $mode): array
    {
        $p = Provider::tryFrom($provider);
        $m = Mode::tryFrom($mode);
        abort_if($p === null || $m === null, 404);

        return [$p, $m];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** @param array{route: string, params?: array<string, string>} $webhook */
    private function webhookUrl(array $webhook): ?string
    {
        if ($webhook['route'] === 'webhooks.mailchimp') {
            $token = app(MailchimpClient::class)->webhookToken();

            return $token === null ? null : route('webhooks.mailchimp', ['token' => $token]);
        }

        return route($webhook['route'], $webhook['params'] ?? []);
    }
}
