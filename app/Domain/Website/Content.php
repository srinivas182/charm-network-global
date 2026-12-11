<?php

declare(strict_types=1);

namespace App\Domain\Website;

use InvalidArgumentException;

/**
 * Cleans the language versions of a page or a post. English is required; Spanish is optional
 * (visitors reading in Spanish see English wherever no Spanish version has been written).
 */
final class Content
{
    public const LOCALES = ['en', 'es'];

    public function __construct(private readonly Blocks $blocks, private readonly RichText $rich) {}

    /**
     * @param  mixed  $content
     * @return array{en: array<string, mixed>, es: array<string, mixed>|null}
     */
    public function page($content): array
    {
        return $this->each($content, fn (array $c): array => [
            'title' => Blocks::text($c['title'] ?? '', 120),
            'seo_title' => Blocks::text($c['seo_title'] ?? '', 70),
            'seo_description' => Blocks::text($c['seo_description'] ?? '', 170),
            'blocks' => $this->blocks->clean($c['blocks'] ?? []),
        ]);
    }

    /**
     * @param  mixed  $content
     * @return array{en: array<string, mixed>, es: array<string, mixed>|null}
     */
    public function post($content): array
    {
        return $this->each($content, fn (array $c): array => [
            'title' => Blocks::text($c['title'] ?? '', 140),
            'excerpt' => Blocks::text($c['excerpt'] ?? '', 300),
            'body' => is_string($c['body'] ?? null) ? mb_substr($this->rich->clean($c['body']), 0, 120_000) : '',
            'seo_title' => Blocks::text($c['seo_title'] ?? '', 70),
            'seo_description' => Blocks::text($c['seo_description'] ?? '', 170),
        ]);
    }

    /**
     * The version a visitor reads: their language when written, otherwise English.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public static function forLocale(array $content, string $locale): array
    {
        $chosen = $content[$locale] ?? null;
        $en = is_array($content['en'] ?? null) ? $content['en'] : [];

        return is_array($chosen) && trim((string) ($chosen['title'] ?? '')) !== '' ? $chosen : $en;
    }

    /**
     * @param  callable(array<mixed>): array<string, mixed>  $clean
     * @return array{en: array<string, mixed>, es: array<string, mixed>|null}
     */
    private function each(mixed $content, callable $clean): array
    {
        if (! is_array($content) || ! is_array($content['en'] ?? null)) {
            throw new InvalidArgumentException('The English version is required.');
        }

        $en = $clean($content['en']);
        if ($en['title'] === '') {
            throw new InvalidArgumentException('Give the page a title.');
        }

        $es = is_array($content['es'] ?? null) ? $clean($content['es']) : null;
        if ($es !== null && $es['title'] === '') {
            $es = null; // an untitled Spanish version is treated as not written yet
        }

        return ['en' => $en, 'es' => $es];
    }
}
