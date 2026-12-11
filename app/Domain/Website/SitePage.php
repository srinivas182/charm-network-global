<?php

declare(strict_types=1);

namespace App\Domain\Website;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A page of the corporate website (A26). Content is kept per language:
 * {en: {title, seo_title, seo_description, blocks: [...]}, es: {...}|null}.
 * Staff edit the draft; publishing copies it to "published", which is all visitors ever see.
 *
 * @property int $id
 * @property string $slug
 * @property string $kind home | page | legal
 * @property array<string, mixed> $draft
 * @property array<string, mixed>|null $published
 * @property Carbon|null $published_at
 * @property string $nav none | header | footer
 * @property int $nav_order
 * @property bool $needs_review
 * @property int|null $updated_by
 * @property Carbon $updated_at
 */
final class SitePage extends Model
{
    public const HOME = 'home';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'published' => 'array',
            'published_at' => 'datetime',
            'needs_review' => 'boolean',
        ];
    }

    public function isPublished(): bool
    {
        return $this->published !== null;
    }

    /** System pages (home and legal) can be edited and hidden but not deleted. */
    public function isSystem(): bool
    {
        return $this->kind === 'home' || $this->kind === 'legal';
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->published === null || $this->published !== $this->draft;
    }

    public function url(): string
    {
        return $this->kind === 'home' ? url('/') : url('/'.$this->slug);
    }

    /** The English title of the draft, for admin lists. */
    public function title(): string
    {
        $en = $this->draft['en'] ?? [];

        return is_array($en) ? (string) ($en['title'] ?? $this->slug) : $this->slug;
    }
}
