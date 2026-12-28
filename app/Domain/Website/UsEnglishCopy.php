<?php

declare(strict_types=1);

namespace App\Domain\Website;

use App\Domain\Academy\Course;
use App\Domain\Academy\Lesson;
use App\Domain\Help\HelpArticle;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Brings CNG's own stored copy (website pages, blog posts, Academy, help articles) to US English.
 *
 * Starter content was written to the database at install, so later wording fixes in code never
 * reached it. Two passes, CNG-authored content only (never members' own text):
 *  1. A stored sentence that still matches an earlier default word for word becomes today's
 *     default (spelling and Oxford commas). Edited sentences never match, so edits are kept.
 *  2. Remaining British spellings become US spellings, word by word, in visible text only:
 *     HTML tags, attributes and links are left alone, and case is kept ("Colour" → "Color").
 */
final class UsEnglishCopy
{
    /** @var array<string, string> */
    private array $sentences;

    /** @var array<string, string> */
    private array $words;

    private string $pattern;

    public function __construct(?string $dataDir = null)
    {
        $dir = $dataDir ?? database_path('data/us-english');
        $this->sentences = $this->load($dir.'/sentences-2026-12.json');
        $this->words = $this->load($dir.'/words.json');
        $keys = array_map(static fn (string $w): string => preg_quote($w, '/'), array_keys($this->words));
        usort($keys, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $this->pattern = '/\b('.implode('|', $keys).')\b/iu';
    }

    /**
     * Runs both passes over every CNG content table.
     *
     * @return array{rows: int, strings: int}
     */
    public function apply(?AuditLogger $audit = null): array
    {
        $rows = 0;
        $strings = 0;
        $tables = [
            [SitePage::class, ['draft', 'published']],
            [BlogPost::class, ['draft', 'published']],
            [Course::class, ['title', 'summary']],
            [Lesson::class, ['title', 'body', 'quiz']],
            [HelpArticle::class, ['title', 'body', 'keywords']],
        ];

        foreach ($tables as [$model, $columns]) {
            /** @var class-string<Model> $model */
            $model::query()->orderBy('id')->each(function (Model $row) use ($columns, &$rows, &$strings): void {
                $changed = 0;
                foreach ($columns as $column) {
                    $value = $row->getAttribute($column);
                    if (! is_array($value)) {
                        continue;
                    }
                    $fixed = $this->walk($value, $changed);
                    if ($fixed !== $value) {
                        $row->setAttribute($column, $fixed);
                    }
                }
                if ($changed > 0) {
                    $row->timestamps = false; // a wording fix is not a staff edit
                    $row->save();
                    $rows++;
                    $strings += $changed;
                }
            });
        }

        if ($rows > 0) {
            $audit?->record('content.us_english', 'content', 'US English for stored website, Academy and help copy (28 Dec 2026 review)', ['rows' => $rows, 'strings' => $strings]);
        }

        return ['rows' => $rows, 'strings' => $strings];
    }

    /** One string through both passes. */
    public function fix(string $text): string
    {
        if (isset($this->sentences[$text])) {
            return $this->sentences[$text];
        }
        if (! str_contains($text, ' ') || preg_match('#^https?://#', $text) === 1) {
            return $text; // slugs, keys, links and single tokens are not prose
        }

        // Split into HTML tags and text; only the text parts are changed.
        $parts = preg_split('/(<[^>]*>)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        foreach ($parts as $i => $part) {
            if ($part === '' || str_starts_with($part, '<')) {
                continue;
            }
            $parts[$i] = (string) preg_replace_callback($this->pattern, fn (array $m): string => $this->keepCase($m[1], $this->words[mb_strtolower($m[1])] ?? $m[1]), $part);
        }

        return implode('', $parts);
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private function walk(array $value, int &$changed): array
    {
        foreach ($value as $key => $item) {
            if ($key === 'es') {
                continue; // Spanish copy is left as written
            }
            if (is_array($item)) {
                $value[$key] = $this->walk($item, $changed);
            } elseif (is_string($item)) {
                $fixed = $this->fix($item);
                if ($fixed !== $item) {
                    $value[$key] = $fixed;
                    $changed++;
                }
            }
        }

        return $value;
    }

    private function keepCase(string $original, string $replacement): string
    {
        if (mb_strtoupper($original) === $original) {
            return mb_strtoupper($replacement);
        }
        if (mb_substr($original, 0, 1) !== mb_strtolower(mb_substr($original, 0, 1))) {
            return mb_strtoupper(mb_substr($replacement, 0, 1)).mb_substr($replacement, 1);
        }

        return $replacement;
    }

    /** @return array<string, string> */
    private function load(string $path): array
    {
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? array_filter($data, 'is_string') : [];
    }
}
