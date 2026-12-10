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
