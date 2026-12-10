<?php

declare(strict_types=1);

namespace App\Support\Locale;

/** Languages the platform speaks. Legal documents stay in English until CNG supplies certified translations. */
final class Locales
{
    public const COOKIE = 'cng_locale';

    public const SUPPORTED = ['en' => 'English', 'es' => 'Español'];

    public static function normalise(?string $locale): string
    {
        $locale = strtolower(substr((string) $locale, 0, 2));

        return array_key_exists($locale, self::SUPPORTED) ? $locale : 'en';
    }

    /**
     * UI strings for the browser: empty for English (the source language).
     *
     * @return array<string, string>
     */
    public static function translations(string $locale): array
    {
        if ($locale === 'en') {
            return [];
        }

        $path = lang_path($locale.'.json');
        /** @var array<string, string> $strings */
        $strings = is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];

        return $strings;
    }
}
