<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use InvalidArgumentException;

/**
 * Cleans what the builder sends into a known shape: only known templates, colours, sections and
 * fields; plain text with length limits; video and social links reduced to safe, known addresses.
 */
final class SiteContent
{
    /**
     * @param  array<mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalise(array $input): array
    {
        $template = self::pick($input['template'] ?? null, SiteLibrary::TEMPLATES, 'modern');
        $theme = is_array($input['theme'] ?? null) ? $input['theme'] : [];
        $sections = [];
        $seen = [];

        foreach (is_array($input['sections'] ?? null) ? $input['sections'] : [] as $raw) {
            if (! is_array($raw) || ! is_string($raw['type'] ?? null) || ! isset(SiteLibrary::SECTIONS[$raw['type']]) || isset($seen[$raw['type']])) {
                continue;
            }
            $type = $raw['type'];
            $seen[$type] = true;
            $data = is_array($raw['data'] ?? null) ? $raw['data'] : [];
            /** @var array<string, mixed> $clean */
            $clean = [];

            foreach (SiteLibrary::SECTIONS[$type] as $field => $max) {
                $clean[$field] = self::text($data[$field] ?? '', $max);
            }

            if ($type === 'hero') {
                $clean['cta'] = self::pick($clean['cta'] ?? null, SiteLibrary::CTAS, 'books');
            }
            if ($type === 'faq') {
                $items = is_array($data['items'] ?? null) ? $data['items'] : [];
                $clean['items'] = array_values(array_unique(array_filter($items, fn ($k): bool => is_string($k) && isset(SiteLibrary::FAQ[$k]))));
            }
            if ($type === 'video') {
                $url = (string) ($clean['url'] ?? '');
                $clean['url'] = $url === '' ? '' : (self::videoEmbed($url) ?? throw new InvalidArgumentException('Use a YouTube or Vimeo link for the video.'));
            }
            if ($type === 'social') {
                foreach (['instagram', 'facebook', 'tiktok', 'youtube'] as $network) {
                    $clean[$network] = self::social($network, (string) ($clean[$network] ?? ''));
                }
                $digits = preg_replace('/\D/', '', (string) ($clean['whatsapp'] ?? '')) ?? '';
                $clean['whatsapp'] = strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : '';
            }

            if ($type === 'banner') {
                $id = $data['banner'] ?? '';
                $clean['banner'] = is_scalar($id) && SiteBanner::query()->whereKey((int) $id)->exists() ? (string) (int) $id : '';
            }

            $section = ['id' => $type, 'type' => $type, 'enabled' => (bool) ($raw['enabled'] ?? true), 'data' => $clean];
            if (isset(SiteLibrary::LAYOUTS[$type])) {
                $section['layout'] = self::pick($raw['layout'] ?? null, SiteLibrary::LAYOUTS[$type], 'auto');
            }
            $sections[] = $section;
        }

        if (! isset($seen['hero'])) {
            throw new InvalidArgumentException('Your website needs its top section (the photo and headline).');
        }

        return self::complete([
            'template' => $template,
            'theme' => ['accent' => self::pick($theme['accent'] ?? null, SiteLibrary::ACCENTS, 'crimson'), 'font' => self::pick($theme['font'] ?? null, SiteLibrary::FONTS, 'sans')],
            'language' => self::pick($input['language'] ?? null, SiteLibrary::LANGUAGES, 'en'),
            'description' => self::text($input['description'] ?? '', 160),
            'sections' => $sections,
        ]);
    }

    /**
     * Sprint 25g · Adds section types a site does not have yet (e.g. "banner" for sites made before
     * it existed), switched off at the end, so the builder always offers every section.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public static function complete(array $content): array
    {
        $have = array_column(is_array($content['sections'] ?? null) ? $content['sections'] : [], 'type');
        foreach (array_keys(SiteLibrary::SECTIONS) as $type) {
            if (! in_array($type, $have, true)) {
                $data = $type === 'banner' ? ['banner' => ''] : array_map(fn (): string => '', SiteLibrary::SECTIONS[$type]);
                if ($type === 'faq') {
                    $data['items'] = [];
                }
                $section = ['id' => $type, 'type' => $type, 'enabled' => false, 'data' => $data];
                if (isset(SiteLibrary::LAYOUTS[$type])) {
                    $section['layout'] = 'auto';
                }
                $content['sections'][] = $section;
            }
        }

        return $content;
    }

    /**
     * Every piece of text a visitor will read, labelled for the claim checker.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, string>
     */
    public static function texts(array $content): array
    {
        $out = ['description' => (string) ($content['description'] ?? '')];
        foreach ($content['sections'] ?? [] as $section) {
            // Banners are CNG's own approved wording (checked when staff save them).
            if (! ($section['enabled'] ?? false) || in_array($section['type'], ['social', 'video', 'banner'], true)) {
                continue;
            }
            foreach ($section['data'] as $field => $value) {
                if (is_string($value) && $value !== '' && $field !== 'cta') {
                    $out[$section['type'].'.'.$field] = $value;
                }
            }
        }

        return $out;
    }

    /** "https://youtu.be/abc" or a Vimeo link → a privacy-friendly embed address, or null. */
    public static function videoEmbed(string $url): ?string
    {
        if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m) === 1) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{6,12})~', $url, $m) === 1) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }

        return null;
    }

    private static function social(string $network, string $value): string
    {
        $handle = trim($value);
        if ($handle === '') {
            return '';
        }
        $hosts = ['instagram' => 'instagram.com', 'facebook' => 'facebook.com', 'tiktok' => 'tiktok.com', 'youtube' => 'youtube.com'];
        if (preg_match('~^https?://(?:www\.|m\.)?'.preg_quote($hosts[$network], '~').'/([A-Za-z0-9_.@/-]{1,80})$~', $handle, $m) === 1) {
            $handle = $m[1];
        }
        $handle = ltrim($handle, '@/');
        if (preg_match('~^[A-Za-z0-9_.-]{1,60}$~', $handle) !== 1) {
            throw new InvalidArgumentException("That {$network} name doesn't look right. Use just your name, like @yourname.");
        }

        return 'https://www.'.$hosts[$network].'/'.(in_array($network, ['tiktok', 'youtube'], true) ? '@' : '').$handle;
    }

    private static function text(mixed $value, int $max): string
    {
        $text = is_scalar($value) ? (string) $value : '';
        $text = preg_replace('/[^\P{C}\n]/u', '', $text) ?? ''; // no control characters except new lines
        $text = preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $text)) ?? '';

        return mb_substr(trim($text), 0, $max);
    }

    /** @param  list<string>  $allowed */
    private static function pick(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }
}
