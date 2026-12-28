<?php

declare(strict_types=1);

namespace App\Http\Rules;

use App\Domain\Commerce\Address;
use App\Domain\Markets\CountryCatalog;
use App\Domain\Markets\Markets;
use App\Domain\Members\Member;
use Closure;

/**
 * Address validation with the country rules from Sprint 22: the country must be open (or the
 * member's own country, so nobody is cut off when a country closes), and postal code and
 * state/province are required only where that country uses them.
 */
final class ShipTo
{
    /** Postal code patterns and the hint shown when one does not match. */
    public const POSTAL = [
        'US' => ['/^\d{5}(-\d{4})?$/', 'Enter a 5-digit ZIP code, for example 35209 or 35209-1234.'],
        'PR' => ['/^\d{5}(-\d{4})?$/', 'Enter a 5-digit ZIP code, for example 00901.'],
        'CA' => ['/^[A-Za-z]\d[A-Za-z][ -]?\d[A-Za-z]\d$/', 'Enter a postal code like K1A 0B1.'],
        'MX' => ['/^\d{5}$/', 'Enter a 5-digit postal code.'],
    ];

    /** @var array<string, list<string>> */
    public const REGIONS = [
        'US' => ['AL', 'AK', 'AZ', 'AR', 'CA', 'CO', 'CT', 'DE', 'DC', 'FL', 'GA', 'HI', 'ID', 'IL', 'IN', 'IA', 'KS', 'KY', 'LA', 'ME', 'MD', 'MA', 'MI', 'MN', 'MS',
            'MO', 'MT', 'NE', 'NV', 'NH', 'NJ', 'NM', 'NY', 'NC', 'ND', 'OH', 'OK', 'OR', 'PA', 'RI', 'SC', 'SD', 'TN', 'TX', 'UT', 'VT', 'VA', 'WA', 'WV', 'WI', 'WY',
            'AS', 'GU', 'MP', 'PR', 'VI', 'AA', 'AE', 'AP'],
        'CA' => ['AB', 'BC', 'MB', 'NB', 'NL', 'NS', 'NT', 'NU', 'ON', 'PE', 'QC', 'SK', 'YT'],
    ];

    /** @return array<string, list<mixed>> */
    public static function rules(mixed $country, ?Member $member, string $prefix = 'ship_to.'): array
    {
        $rules = Address::rules($prefix);
        $info = is_string($country) ? CountryCatalog::get($country) : null;
        if ($info !== null && ! $info['postalRequired']) {
            $rules[$prefix.'postal_code'] = ['nullable', 'string', 'max:20'];
        }
        if ($info !== null && ! $info['regionRequired']) {
            $rules[$prefix.'region'] = ['nullable', 'string', 'max:40'];
        }
        // Formats where we know them (test observations: "----" or a South African province on a US address).
        $code = is_string($country) ? strtoupper($country) : '';
        [$pattern, $hint] = self::POSTAL[$code] ?? ['/^[A-Za-z0-9][A-Za-z0-9 \-]{0,11}$/', 'Enter a valid postal code: letters, numbers, spaces, and hyphens only.'];
        $rules[$prefix.'postal_code'][] = function (string $attribute, mixed $value, Closure $fail) use ($pattern, $hint): void {
            if (is_string($value) && trim($value) !== '' && preg_match($pattern, trim($value)) !== 1) {
                $fail(__($hint));
            }
        };
        if (isset(self::REGIONS[$code])) {
            $regions = self::REGIONS[$code];
            $rules[$prefix.'region'][] = function (string $attribute, mixed $value, Closure $fail) use ($regions, $code): void {
                if (is_string($value) && $value !== '' && ! in_array(strtoupper(trim($value)), $regions, true)) {
                    $fail($code === 'US' ? __('Use the two-letter state code, for example AL, CA, or NY.') : __('Use the two-letter province code, for example ON or BC.'));
                }
            };
        }
        $rules[$prefix.'country'][] = function (string $attribute, mixed $value, Closure $fail) use ($member): void {
            try {
                app(Markets::class)->assertShippable(is_string($value) ? $value : '', $member);
            } catch (\InvalidArgumentException $e) {
                $fail(__($e->getMessage()));
            }
        };

        return $rules;
    }
}
