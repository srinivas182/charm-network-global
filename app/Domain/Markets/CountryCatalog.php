<?php

declare(strict_types=1);

namespace App\Domain\Markets;

/**
 * Countries CNG could open, with their currency and address rules. Opening a country is a
 * business and legal decision made on A25; this list only describes the countries.
 *
 * Fields: name, Spanish name, currency, currency decimals, postal code required, state/province required.
 */
final class CountryCatalog
{
    /**
     * Countries under comprehensive US sanctions (OFAC). They can never be opened, and are not offered
     * anywhere. Also no sales to the sanctioned regions of Ukraine (Crimea, Donetsk, Luhansk): see the
     * sanctions note on A25.
     */
    public const SANCTIONED = ['CU', 'IR', 'KP', 'SY'];

    private const SANCTIONED_NAMES = ['CU' => ['Cuba', 'Cuba'], 'IR' => ['Iran', 'Irán'], 'KP' => ['North Korea', 'Corea del Norte'], 'SY' => ['Syria', 'Siria']];

    /** @var array<string, array{0: string, 1: string, 2: string, 3: int, 4: bool, 5: bool}> */
    private const COUNTRIES = [
        'US' => ['United States', 'Estados Unidos', 'USD', 2, true, true],
        'CA' => ['Canada', 'Canadá', 'CAD', 2, true, true],
        'MX' => ['Mexico', 'México', 'MXN', 2, true, true],
        'PR' => ['Puerto Rico', 'Puerto Rico', 'USD', 2, true, false],
        'GU' => ['Guam', 'Guam', 'USD', 2, true, false],
        'VI' => ['U.S. Virgin Islands', 'Islas Vírgenes de EE. UU.', 'USD', 2, true, false],
        'BS' => ['Bahamas', 'Bahamas', 'BSD', 2, false, false],
        'BB' => ['Barbados', 'Barbados', 'BBD', 2, false, false],
        'JM' => ['Jamaica', 'Jamaica', 'JMD', 2, false, false],
        'TT' => ['Trinidad and Tobago', 'Trinidad y Tobago', 'TTD', 2, false, false],
        'DO' => ['Dominican Republic', 'República Dominicana', 'DOP', 2, false, false],
        'GT' => ['Guatemala', 'Guatemala', 'GTQ', 2, false, false],
        'SV' => ['El Salvador', 'El Salvador', 'USD', 2, false, false],
        'HN' => ['Honduras', 'Honduras', 'HNL', 2, false, false],
        'CR' => ['Costa Rica', 'Costa Rica', 'CRC', 2, false, false],
        'PA' => ['Panama', 'Panamá', 'USD', 2, false, false],
        'CO' => ['Colombia', 'Colombia', 'COP', 2, false, true],
        'PE' => ['Peru', 'Perú', 'PEN', 2, false, false],
        'EC' => ['Ecuador', 'Ecuador', 'USD', 2, false, false],
        'CL' => ['Chile', 'Chile', 'CLP', 0, false, false],
        'AR' => ['Argentina', 'Argentina', 'ARS', 2, true, true],
        'BR' => ['Brazil', 'Brasil', 'BRL', 2, true, true],
        'GB' => ['United Kingdom', 'Reino Unido', 'GBP', 2, true, false],
        'IE' => ['Ireland', 'Irlanda', 'EUR', 2, false, false],
        'FR' => ['France', 'Francia', 'EUR', 2, true, false],
        'DE' => ['Germany', 'Alemania', 'EUR', 2, true, false],
        'ES' => ['Spain', 'España', 'EUR', 2, true, false],
        'IT' => ['Italy', 'Italia', 'EUR', 2, true, false],
        'PT' => ['Portugal', 'Portugal', 'EUR', 2, true, false],
        'NL' => ['Netherlands', 'Países Bajos', 'EUR', 2, true, false],
        'BE' => ['Belgium', 'Bélgica', 'EUR', 2, true, false],
        'SE' => ['Sweden', 'Suecia', 'SEK', 2, true, false],
        'NO' => ['Norway', 'Noruega', 'NOK', 2, true, false],
        'DK' => ['Denmark', 'Dinamarca', 'DKK', 2, true, false],
        'PL' => ['Poland', 'Polonia', 'PLN', 2, true, false],
        'CH' => ['Switzerland', 'Suiza', 'CHF', 2, true, false],
        'AU' => ['Australia', 'Australia', 'AUD', 2, true, true],
        'NZ' => ['New Zealand', 'Nueva Zelanda', 'NZD', 2, true, false],
        'ZA' => ['South Africa', 'Sudáfrica', 'ZAR', 2, true, false],
        'NG' => ['Nigeria', 'Nigeria', 'NGN', 2, false, true],
        'GH' => ['Ghana', 'Ghana', 'GHS', 2, false, false],
        'KE' => ['Kenya', 'Kenia', 'KES', 2, true, false],
        'UG' => ['Uganda', 'Uganda', 'UGX', 0, false, false],
        'IN' => ['India', 'India', 'INR', 2, true, true],
        'PH' => ['Philippines', 'Filipinas', 'PHP', 2, true, false],
        'SG' => ['Singapore', 'Singapur', 'SGD', 2, true, false],
        'MY' => ['Malaysia', 'Malasia', 'MYR', 2, true, true],
        'AE' => ['United Arab Emirates', 'Emiratos Árabes Unidos', 'AED', 2, false, false],
        'JP' => ['Japan', 'Japón', 'JPY', 0, true, true],
        'KR' => ['South Korea', 'Corea del Sur', 'KRW', 0, true, false],
    ];

    /** Notes staff should read before opening (shown on A25). */
    public const CAUTIONS = [
        'CN' => 'Direct selling needs a government licence and multi-level pay is prohibited.',
        'KR' => 'Multi-level direct sellers must register with a mutual-aid association first.',
        'IN' => 'The Consumer Protection (Direct Selling) Rules 2021 apply: registration, a local office and a cooling-off period.',
        'GB' => 'UK GDPR, the Consumer Contracts Regulations (14-day cancellation) and VAT on imports apply.',
        'BR' => 'Imports are heavily taxed and slow through customs; check the Remessa Conforme programme.',
    ];

    /** @return array{code: string, name: string, nameEs: string, currency: string, decimals: int, postalRequired: bool, regionRequired: bool}|null */
    public static function get(string $code): ?array
    {
        $c = self::COUNTRIES[strtoupper($code)] ?? null;

        return $c === null ? null : ['code' => strtoupper($code), 'name' => $c[0], 'nameEs' => $c[1], 'currency' => $c[2], 'decimals' => $c[3], 'postalRequired' => $c[4], 'regionRequired' => $c[5]];
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::COUNTRIES);
    }

    public static function name(string $code, string $locale = 'en'): string
    {
        $c = self::get($code);
        if ($c === null) {
            $s = self::SANCTIONED_NAMES[strtoupper($code)] ?? null;

            return $s === null ? strtoupper($code) : $s[$locale === 'es' ? 1 : 0];
        }

        return $locale === 'es' ? $c['nameEs'] : $c['name'];
    }

    public static function isSanctioned(string $code): bool
    {
        return in_array(strtoupper($code), self::SANCTIONED, true);
    }
}
