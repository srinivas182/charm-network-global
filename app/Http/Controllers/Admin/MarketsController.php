<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Markets\CountryCatalog;
use App\Domain\Markets\ExchangeRates;
use App\Domain\Markets\Market;
use App\Domain\Markets\Markets;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** A25 · Countries: which markets are open, and how each one ships, taxes and pays out. */
final class MarketsController
{
    public function __construct(private readonly Markets $markets) {}

    public function index(Request $request): Response
    {
        $markets = Market::query()->get()->keyBy('country');
        $members = DB::table('members')->whereNotNull('country')->groupBy('country')->pluck(DB::raw('COUNT(*)'), 'country')->all();
        $waiting = DB::table('market_waitlist')->groupBy('country')->pluck(DB::raw('COUNT(*)'), 'country')->all();
        $rates = DB::table('exchange_rates')->get()->keyBy('currency');
        $default = app(CompPlanRepository::class)->current()->shippingFor(false)->cents;

        $rows = [];
        foreach (array_merge(CountryCatalog::codes(), CountryCatalog::SANCTIONED) as $code) {
            $info = CountryCatalog::get($code);
            /** @var Market|null $m */
            $m = $markets->get($code);
            $currency = $info['currency'] ?? '';
            $rate = $rates->get($currency);
            $rows[] = [
                'code' => $code,
                'name' => CountryCatalog::name($code),
                'currency' => $currency,
                'sanctioned' => CountryCatalog::isSanctioned($code),
                'caution' => CountryCatalog::CAUTIONS[$code] ?? null,
                'status' => $m->status ?? Market::CLOSED,
                'configured' => $m !== null,
                'shippingCents' => $m?->shipping_cents,
                'taxMode' => $m->tax_mode ?? Market::DUTIES_NOTICE,
                'payoutProviders' => $m->payout_providers ?? [],
                'checklist' => $m->checklist ?? [],
                'checklistDone' => $m?->checklistComplete() ?? false,
                'terms' => $m->terms ?? ['en' => '', 'es' => ''],
                'termsVersion' => $m?->terms_version,
                'notes' => $m?->notes,
                'openedAt' => $m?->opened_at?->toIso8601String(),
                'members' => (int) ($members[$code] ?? 0),
                'waiting' => (int) ($waiting[$code] ?? 0),
                'rate' => $rate === null ? null : ['micro' => (int) $rate->micro_per_usd, 'at' => (string) $rate->fetched_at],
            ];
        }
        usort($rows, fn (array $a, array $b): int => [$b['status'] === Market::OPEN, $b['members'] + $b['waiting'], $a['name']] <=> [$a['status'] === Market::OPEN, $a['members'] + $a['waiting'], $b['name']]);

        return Inertia::render('admin/markets', [
            'countries' => $rows,
            'checklist' => Market::CHECKLIST,
            'defaultShippingCents' => $default,
            'fxOn' => app(IntegrationVault::class)->config(Provider::Fx) !== null,
            'staleDays' => ExchangeRates::STALE_DAYS,
        ]);
    }

    public function update(Request $request, string $country): RedirectResponse
    {
        try {
            $this->markets->save($country, $request->only(['shipping_cents', 'tax_mode', 'payout_providers', 'checklist', 'terms', 'notes']), $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['market' => $e->getMessage()]);
        }

        return back()->with('status', CountryCatalog::name($country).' saved.');
    }

    public function open(Request $request, string $country): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        try {
            $told = $this->markets->open($country, (string) $data['reason'], $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['market' => $e->getMessage()]);
        }

        return back()->with('status', CountryCatalog::name($country).' is open.'.($told > 0 ? " {$told} people on the waiting list were emailed." : ''));
    }

    public function close(Request $request, string $country): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        try {
            $this->markets->close($country, (string) $data['reason'], $this->user($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['market' => $e->getMessage()]);
        }

        return back()->with('status', CountryCatalog::name($country).' is closed to new members. Members already there keep ordering.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
