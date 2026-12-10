<?php

declare(strict_types=1);

namespace App\Domain\Help;

use Illuminate\Support\Str;

/** Text helpers shared by intent matching and article search: lower case, no accents, words. */
final class HelpText
{
    private const STOP = [
        'a', 'an', 'the', 'is', 'are', 'am', 'i', 'my', 'me', 'do', 'does', 'to', 'of', 'in', 'on', 'for', 'and', 'or', 'it', 'this', 'that', 'what', 'how', 'can', 'be', 'with', 'yet', 'please', 'you', 'your',
        'el', 'la', 'los', 'las', 'un', 'una', 'de', 'del', 'en', 'y', 'o', 'que', 'mi', 'mis', 'es', 'por', 'para', 'con', 'se', 'lo', 'como', 'yo', 'tu', 'su', 'al',
    ];

    public static function normal(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9$\- ]+/', ' ', Str::lower(Str::ascii($text)))));
    }

    /** @return list<string> */
    public static function words(string $text): array
    {
        $words = array_filter(explode(' ', self::normal($text)), fn (string $w): bool => $w !== '' && ! in_array($w, self::STOP, true));

        return array_values(array_unique($words));
    }
}
