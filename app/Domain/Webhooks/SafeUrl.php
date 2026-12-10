<?php

declare(strict_types=1);

namespace App\Domain\Webhooks;

use InvalidArgumentException;

/** Webhook addresses must be public https addresses: never the platform's own network. */
final class SafeUrl
{
    public static function assert(string $url): void
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || strlen($url) > 500 || isset($parts['user'])) {
            throw new InvalidArgumentException('Use a full https:// address.');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal') || str_ends_with($host, '.local')) {
            throw new InvalidArgumentException('That address points to a private network.');
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false && ! self::isPublic($host)) {
            throw new InvalidArgumentException('That address points to a private network.');
        }
    }

    /** Checked again just before each send, after DNS, so a name cannot be re-pointed inside. */
    public static function resolvesPublic(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::isPublic($host);
        }
        $ips = gethostbynamel($host);

        return $ips !== false && $ips !== [] && array_reduce($ips, fn (bool $ok, string $ip): bool => $ok && self::isPublic($ip), true);
    }

    private static function isPublic(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
