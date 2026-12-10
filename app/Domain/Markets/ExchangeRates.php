<?php

declare(strict_types=1);

namespace App\Domain\Markets;

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Exchange rates, used only to SHOW an approximate local amount next to US dollars ("about MX$1,234").
 * Nothing is charged, earned or paid from them. Rates are whole numbers (units per USD × 1,000,000),
 * so no floating point is involved (CLAUDE.md rule 1). A rate older than 3 days is not shown.
 */
final class ExchangeRates
{
    public const STALE_DAYS = 3;

    public function __construct(private readonly IntegrationVault $vault, private readonly FxClient $client) {}

    /** @return array{currency: string, decimals: int, microPerUsd: int, asOf: string}|null */
    public function forCountry(?string $country): ?array
    {
        $info = $country === null ? null : CountryCatalog::get($country);
        if ($info === null || $info['currency'] === 'USD') {
            return null;
        }
        $row = DB::table('exchange_rates')->where('currency', $info['currency'])->first();
        if ($row === null || CarbonImmutable::parse((string) $row->fetched_at)->lessThan(now()->subDays(self::STALE_DAYS))) {
            return null;
        }

        return ['currency' => $info['currency'], 'decimals' => $info['decimals'], 'microPerUsd' => (int) $row->micro_per_usd, 'asOf' => CarbonImmutable::parse((string) $row->fetched_at)->toIso8601String()];
    }

    /** US cents → local minor units (rounded down), for display only. */
    public static function localMinor(int $usdCents, int $microPerUsd, int $decimals): int
    {
        return intdiv($usdCents * $microPerUsd * (10 ** $decimals), 100 * 1_000_000);
    }

    /** Fetches today's rates for the currencies of open countries. Returns how many were stored. */
    public function refresh(): int
    {
        $config = $this->vault->config(Provider::Fx);
        if ($config === null) {
            return 0;
        }
        $wanted = [];
        foreach (Market::query()->pluck('country') as $code) {
            $currency = CountryCatalog::get((string) $code)['currency'] ?? 'USD';
            if ($currency !== 'USD') {
                $wanted[$currency] = true;
            }
        }
        if ($wanted === []) {
            return 0;
        }

        $rates = $this->client->latest($config, array_keys($wanted));
        foreach ($rates as $currency => $micro) {
            DB::table('exchange_rates')->updateOrInsert(['currency' => $currency], ['micro_per_usd' => $micro, 'fetched_at' => now()]);
        }

        return count($rates);
    }
}
