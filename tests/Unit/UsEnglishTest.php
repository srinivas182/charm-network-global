<?php

/*
 * 28 Dec 2026: William's rule is US English on every page. This test reads the text members, visitors
 * and staff see (string literals with a space, single capitalized labels, and JSX text) in the front end,
 * the back end and the config copy, and fails on any British spelling from database/data/us-english/words.json.
 * Identifiers, keys, comments and the API's own values are not prose and are skipped.
 */

/** Words the dictionary maps that are also correct US English in normal text. */
const US_ENGLISH_ALLOWED = ['disc', 'discs', 'dialogue', 'dialogues'];

/** Machine values the API returns, documented as they are sent. */
const US_ENGLISH_API_VALUES = ['app/Domain/Api/ApiSpec.php'];

function usEnglishProse(string $source): array
{
    $out = [];
    foreach (preg_split('/\R/', $source) ?: [] as $n => $line) {
        $t = ltrim($line);
        if ($t === '' || str_starts_with($t, '*') || str_starts_with($t, '//') || str_starts_with($t, '/*') || str_starts_with($t, 'import ') || str_starts_with($t, 'use ')) {
            continue;
        }
        preg_match_all('/([\'"`])((?:\\\\.|(?!\1).)*?)\1/', $line, $m);
        foreach ($m[2] as $s) {
            if (str_contains($s, ' ') || preg_match('/^[A-Z][a-z]+[.!:]?$/', $s) === 1) {
                $out[] = [$n + 1, $s];
            }
        }
        preg_match_all('/>([^<>{}]*[A-Za-z][^<>{}]*)</', $line, $j);
        foreach ($j[1] as $s) {
            $out[] = [$n + 1, $s];
        }
    }

    return $out;
}

it('uses US English in every reader-facing text', function () {
    $words = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/database/data/us-english/words.json'), true);
    $words = array_diff_key($words, array_flip(US_ENGLISH_ALLOWED));
    $root = dirname(__DIR__, 2);
    $files = [];
    foreach (['resources/js', 'resources/views', 'app', 'config'] as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if (preg_match('/\.(tsx?|php)$/', $path) === 1 && ! str_contains($path, '__tests__') && ! in_array($path, US_ENGLISH_API_VALUES, true)) {
                $files[] = $path;
            }
        }
    }

    $problems = [];
    foreach ($files as $path) {
        foreach (usEnglishProse((string) file_get_contents("{$root}/{$path}")) as [$line, $text]) {
            if (preg_match('/->|::|\$\w|https?:\/\/|^[\w.\-\/]+$/', $text) === 1) {
                continue;
            }
            $prose = preg_replace('/:\w+/', ' ', $text); // ":instalments" is a placeholder, not a word
            preg_match_all('/[A-Za-z]+/', (string) $prose, $found);
            foreach ($found[0] as $word) {
                $us = $words[strtolower($word)] ?? null;
                if ($us !== null) {
                    $problems[] = "{$path}:{$line}  \"{$word}\" → \"{$us}\"";
                }
            }
        }
    }

    expect($problems)->toBe([], "British spellings in reader-facing text:\n".implode("\n", array_unique($problems)));
});
