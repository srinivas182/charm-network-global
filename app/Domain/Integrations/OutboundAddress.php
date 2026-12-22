<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

use Illuminate\Validation\ValidationException;

/**
 * Addresses typed into Connections are where the server sends requests (with CNG's keys).
 * Only public https addresses are accepted, and a provider's API address must be on that
 * provider's own domain, so the setting cannot point the server at internal systems.
 */
final class OutboundAddress
{
    /** API hosts must end with one of these (when a provider has a known domain). */
    public const API_DOMAINS = [
        'payquicker' => ['payquicker.io'],
        'paymenture' => ['tygapay.com', 'tygabank.com', 'paymenture.com'],
    ];

    public static function assertAllowed(Provider $provider, string $field, string $url): void
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            self::fail($field, 'Enter a full address starting with https://.');
        }

        if (self::isPrivate($host)) {
            self::fail($field, 'This address points to a private or local network. Use the provider\'s public address.');
        }

        $domains = self::API_DOMAINS[$provider->value] ?? [];

        if ($field === 'api_base_url' && $domains !== [] && ! self::endsWithAny($host, $domains)) {
            self::fail($field, 'The address must be on '.implode(' or ', $domains).'.');
        }
    }

    public static function isPrivate(string $host): bool
    {
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return true;
        }

        $ip = trim($host, '[]');

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false; // a name: allowed (it is resolved by the provider's public DNS)
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /** @param list<string> $domains */
    private static function endsWithAny(string $host, array $domains): bool
    {
        foreach ($domains as $d) {
            if ($host === $d || str_ends_with($host, '.'.$d)) {
                return true;
            }
        }

        return false;
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages(["values.{$field}" => $message]);
    }
}
