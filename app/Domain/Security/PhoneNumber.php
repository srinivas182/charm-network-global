<?php

declare(strict_types=1);

namespace App\Domain\Security;

/**
 * Minimal E.164 normalisation. US/Canada numbers may be entered without +1;
 * everything else must include the country code (e.g. +44 for the UK).
 */
final class PhoneNumber
{
    public static function normalise(string $input): ?string
    {
        $hasPlus = str_starts_with(trim($input), '+');
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if (! $hasPlus) {
            if (strlen($digits) === 10) {
                $digits = '1'.$digits;
            } elseif (! (strlen($digits) === 11 && $digits[0] === '1')) {
                return null;
            }
        }

        return preg_match('/^[1-9]\d{7,14}$/', $digits) === 1 ? '+'.$digits : null;
    }

    /** "+1 •••• ••• 2210" — for showing where a code was sent. */
    public static function mask(string $e164): string
    {
        return substr($e164, 0, 2).' •••• ••• '.substr($e164, -4);
    }
}
