<?php

declare(strict_types=1);

namespace App\Domain\Website;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The building blocks of a website page and what each may contain. Everything staff save goes
 * through clean(): unknown blocks and fields are dropped, text is trimmed to its limit, rich text
 * is sanitised, links must be site paths or https, and pictures must come from the media library.
 */
final class Blocks
{
    public const MAX_BLOCKS = 40;

    /** Icons offered for feature items (names of icons the site renders). */
    public const ICONS = ['book', 'shirt', 'users', 'shield', 'globe', 'heart', 'star', 'truck', 'graduation', 'sparkles', 'phone', 'calendar'];

    /**
     * Field specs: [kind, limit|options|item spec].
     * kinds: text, html, image, url, choice, list (of item specs), images.
     *
     * @var array<string, array{label: string, fields: array<string, array<int, mixed>>}>
     */
    public const TYPES = [
        'hero' => ['label' => 'Hero banner', 'fields' => [
            'eyebrow' => ['text', 60], 'heading' => ['text', 140], 'text' => ['text', 400], 'image' => ['image'],
            'primary_label' => ['text', 40], 'primary_url' => ['url'], 'secondary_label' => ['text', 40], 'secondary_url' => ['url'],
            'style' => ['choice', ['dark', 'light', 'crimson']],
        ]],
        'rich_text' => ['label' => 'Text', 'fields' => [
            'heading' => ['text', 140], 'html' => ['html', 40_000], 'width' => ['choice', ['narrow', 'wide']],
        ]],
        'image_text' => ['label' => 'Picture and text', 'fields' => [
            'eyebrow' => ['text', 60], 'heading' => ['text', 140], 'html' => ['html', 8_000], 'image' => ['image'],
            'side' => ['choice', ['right', 'left']], 'button_label' => ['text', 40], 'button_url' => ['url'],
        ]],
        'features' => ['label' => 'Features', 'fields' => [
            'heading' => ['text', 140], 'intro' => ['text', 400],
            'items' => ['list', 8, ['icon' => ['choice', self::ICONS], 'title' => ['text', 80], 'text' => ['text', 300]]],
        ]],
        'steps' => ['label' => 'Steps', 'fields' => [
            'heading' => ['text', 140], 'intro' => ['text', 400],
            'items' => ['list', 6, ['title' => ['text', 80], 'text' => ['text', 300]]],
        ]],
        'stats' => ['label' => 'Numbers', 'fields' => [
            'heading' => ['text', 140],
            'items' => ['list', 4, ['value' => ['text', 20], 'label' => ['text', 80]]],
        ]],
        'testimonials' => ['label' => 'Testimonials', 'fields' => [
            'heading' => ['text', 140],
            'items' => ['list', 6, ['quote' => ['text', 500], 'name' => ['text', 80], 'role' => ['text', 80]]],
        ]],
        'faq' => ['label' => 'Questions and answers', 'fields' => [
            'heading' => ['text', 140],
            'items' => ['list', 20, ['question' => ['text', 200], 'answer' => ['text', 1200]]],
        ]],
        'cta' => ['label' => 'Call to action', 'fields' => [
            'heading' => ['text', 140], 'text' => ['text', 300], 'button_label' => ['text', 40], 'button_url' => ['url'],
            'style' => ['choice', ['crimson', 'dark', 'light']],
        ]],
        'gallery' => ['label' => 'Photo gallery', 'fields' => [
            'heading' => ['text', 140],
            'items' => ['list', 12, ['image' => ['image'], 'caption' => ['text', 120]]],
        ]],
        'video' => ['label' => 'Video', 'fields' => [
            'heading' => ['text', 140], 'url' => ['url'], 'caption' => ['text', 200],
        ]],
        'books' => ['label' => 'Books Package and membership prices', 'fields' => [
            'heading' => ['text', 140], 'intro' => ['text', 400],
        ]],
        'legal' => ['label' => 'Legal document', 'fields' => [
            'updated' => ['text', 40], 'html' => ['html', 120_000],
        ]],
    ];

    public function __construct(private readonly RichText $rich) {}

    /**
     * @param  mixed  $blocks
     * @return list<array{id: string, type: string, data: array<string, mixed>}>
     */
    public function clean($blocks): array
    {
        if (! is_array($blocks)) {
            return [];
        }
        if (count($blocks) > self::MAX_BLOCKS) {
            throw new InvalidArgumentException('A page can have at most '.self::MAX_BLOCKS.' blocks.');
        }

        $clean = [];
        foreach (array_values($blocks) as $block) {
            if (! is_array($block) || ! is_string($block['type'] ?? null) || ! isset(self::TYPES[$block['type']])) {
                continue;
            }
            $id = is_string($block['id'] ?? null) && preg_match('/^[A-Za-z0-9-]{6,40}$/', $block['id']) === 1 ? $block['id'] : (string) Str::uuid();
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            $clean[] = ['id' => $id, 'type' => $block['type'], 'data' => $this->fields(self::TYPES[$block['type']]['fields'], $data)];
        }

        return $clean;
    }

    /**
     * @param  array<string, array<int, mixed>>  $spec
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $spec, array $data): array
    {
        $out = [];
        foreach ($spec as $name => $field) {
            $out[$name] = $this->value($field, $data[$name] ?? null);
        }

        return $out;
    }

    /**
     * @param  array<int, mixed>  $field
     */
    private function value(array $field, mixed $value): mixed
    {
        return match ($field[0]) {
            'text' => self::text($value, (int) $field[1]),
            'html' => is_string($value) ? mb_substr($this->rich->clean($value), 0, (int) $field[1]) : '',
            'image' => self::image($value),
            'url' => self::url($value),
            'choice' => is_string($value) && in_array($value, (array) $field[1], true) ? $value : ((array) $field[1])[0],
            'list' => $this->items($value, (int) $field[1], (array) $field[2]),
            default => null,
        };
    }

    /**
     * @param  array<string, array<int, mixed>>  $itemSpec
     * @return list<array<string, mixed>>
     */
    private function items(mixed $value, int $max, array $itemSpec): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];
        foreach (array_slice(array_values($value), 0, $max) as $item) {
            if (is_array($item)) {
                $items[] = $this->fields($itemSpec, $item);
            }
        }

        return $items;
    }

    public static function text(mixed $value, int $limit): string
    {
        if (! is_string($value) && ! is_int($value)) {
            return '';
        }

        return mb_substr(trim(strip_tags((string) $value)), 0, $limit);
    }

    /** Only pictures from the media library are allowed. */
    public static function image(mixed $value): string
    {
        return is_string($value) && preg_match('#^/storage/site-media/[A-Za-z0-9]{24}\.(jpg|png)$#', $value) === 1 ? $value : '';
    }

    /** A path on this site (/join, /about, #faq) or an https address. Nothing else (no javascript:). */
    public static function url(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 500) {
            return '';
        }
        if (preg_match('@^/(?!/)[A-Za-z0-9\-._~/?#=&%+]*$@', $value) === 1 || preg_match('~^#[A-Za-z0-9\-_]+$~', $value) === 1) {
            return $value;
        }
        if (preg_match('~^(https://|mailto:|tel:)~i', $value) === 1 && filter_var(preg_replace('~^(mailto|tel):~i', 'https://x/', $value), FILTER_VALIDATE_URL) !== false) {
            return $value;
        }

        return '';
    }

    /**
     * All visible words of a list of cleaned blocks, keyed by place (for the income-claim check).
     *
     * @return array<string, string>
     */
    public static function texts(mixed $blocks): array
    {
        $texts = [];
        foreach (is_array($blocks) ? array_values($blocks) : [] as $i => $block) {
            if (! is_array($block) || ! is_string($block['type'] ?? null) || ! isset(self::TYPES[$block['type']]) || ! is_array($block['data'] ?? null)) {
                continue;
            }
            $label = self::TYPES[$block['type']]['label'].' (block '.($i + 1).')';
            $data = $block['data'];
            array_walk_recursive($data, function (mixed $v, int|string $k) use (&$texts, $label): void {
                if (is_string($v) && $v !== '' && ! in_array($k, ['image', 'url', 'primary_url', 'secondary_url', 'button_url', 'style', 'side', 'width', 'icon'], true)) {
                    $texts[$label] = trim(($texts[$label] ?? '').' '.RichText::plain($v));
                }
            });
        }

        return $texts;
    }
}
