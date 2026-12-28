<?php

declare(strict_types=1);

namespace App\Support\Validation;

/**
 * A person's name: letters in any language, with the spaces, hyphens, apostrophes and full stops
 * that real names use (Mary-Jane O'Brien Jr., José Núñez). No digits or other symbols.
 */
final class PersonName
{
    public const PATTERN = "/^\\p{L}[\\p{L}\\p{M}' .\\-’]*$/u";

    /** @return list<string> */
    public static function rules(int $max = 120): array
    {
        return ['required', 'string', 'min:2', 'max:'.$max, 'regex:'.self::PATTERN];
    }

    public static function message(): string
    {
        return __('Use letters only in the name. Spaces, hyphens, apostrophes, and full stops are fine.');
    }
}
