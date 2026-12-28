<?php

declare(strict_types=1);

namespace App\Domain\Members;

use App\Domain\Website\SitePage;

/**
 * Rules for friendly sponsor links (charmnetworkglobal.com/jane).
 * A member chooses their link name once; it can never be reused by anyone else.
 */
final class UsernamePolicy
{
    /** Names that clash with pages or could mislead visitors. */
    private const RESERVED = [
        'admin', 'administrator', 'api', 'app', 'auth', 'billing', 'books', 'cart', 'charm', 'checkout', 'cng',
        'commissions', 'contact', 'dashboard', 'email', 'forgot-password', 'health', 'help', 'horizon', 'join',
        'kyc-tax', 'annual-fee', 'login', 'logout', 'official', 'owner', 'password', 'privacy', 'register',
        'reset-password', 'retail-log', 'root', 'security', 'settings', 'shop', 'staff', 'support', 'system',
        'team', 'terms', 'two-factor', 'up', 'verify-email', 'wallet', 'william', 'billyisaac', 'paymenture',
        'website', 'site', 'site-photo', 'academy', 'certificates', 'celebrations', 'messages', 'events', 'share', 'income-disclosure', 'notifications', 'storage', 'developers', 'help', 'api',
    ];

    public const PATTERN = '/^[a-z](?:[a-z0-9]|-(?=[a-z0-9])){2,29}$/';

    public static function normalise(string $username): string
    {
        return strtolower(trim($username));
    }

    /** Null when acceptable, otherwise the reason it is not. */
    public static function problem(string $username): ?string
    {
        $username = self::normalise($username);

        if (preg_match(self::PATTERN, $username) !== 1) {
            return 'Use 3–30 lowercase letters, numbers, or single hyphens, starting with a letter.';
        }

        if (in_array($username, self::RESERVED, true)) {
            return 'That name is reserved. Please choose another.';
        }

        if (Member::query()->where('username', $username)->exists()) {
            return 'That name is already taken.';
        }

        if (SitePage::query()->where('slug', $username)->exists()) {
            return 'That name is used by a page of the website. Please choose another.';
        }

        return null;
    }
}
