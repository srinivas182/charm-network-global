<?php

declare(strict_types=1);

namespace App\Domain\Markets;

use App\Domain\Integrations\ConnectionTester;
use App\Domain\Integrations\IntegrationConfig;
use App\Domain\Integrations\TestResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;

/** Open Exchange Rates (openexchangerates.org), on CNG's own App ID. Read once a day by the scheduler. */
final class FxClient implements ConnectionTester
{
    private const URL = 'https://openexchangerates.org/api/latest.json';

    public function __construct(private readonly Http $http) {}

    /**
     * @param  list<string>  $currencies
     * @return array<string, int> currency => units per USD × 1,000,000
     */
    public function latest(IntegrationConfig $config, array $currencies): array
    {
        try {
            $response = $this->http->timeout(15)->get(self::URL, ['app_id' => $config->get('app_id'), 'symbols' => implode(',', $currencies)]);
        } catch (ConnectionException) {
            return [];
        }
        if (! $response->successful()) {
            return [];
        }

        return self::parse($response->body(), $currencies);
    }

    /**
     * Reads the rates straight from the JSON text, so they never pass through a float.
     *
     * @param  list<string>  $currencies
     * @return array<string, int>
     */
    public static function parse(string $body, array $currencies): array
    {
        $out = [];
        if (preg_match('/"rates"\s*:\s*\{([^}]*)\}/', $body, $block) !== 1) {
            return [];
        }
        preg_match_all('/"([A-Z]{3})"\s*:\s*([0-9]+)(?:\.([0-9]+))?/', $block[1], $m, PREG_SET_ORDER);
        foreach ($m as $rate) {
            if (in_array($rate[1], $currencies, true)) {
                $micro = (int) $rate[2] * 1_000_000 + (int) substr(str_pad($rate[3] ?? '', 6, '0'), 0, 6);
                if ($micro > 0) {
                    $out[$rate[1]] = $micro;
                }
            }
        }

        return $out;
    }

    public function test(IntegrationConfig $config): TestResult
    {
        $rates = $this->latest($config, ['MXN', 'CAD']);

        return $rates === [] ? TestResult::failed('Open Exchange Rates did not return rates. Check the App ID.') : TestResult::ok('Connected. 1 USD = '.intdiv($rates['MXN'] ?? 0, 10_000) / 100 .' MXN today.');
    }
}
